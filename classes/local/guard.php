<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace quizaccess_case\local;

use core\lock\lock_config;
use mod_quiz\quiz_attempt;
use quizaccess_case\event\page_closed;
use stdClass;

/**
 * Decides which pages of an attempt are open. The browser only shows what is decided here.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guard {
    /** @var string State of an attempt that Moodle has made in advance. Moodle 4.5 has no constant for it. */
    public const NOT_STARTED = 'notstarted';
    /** @var string[] States of an attempt that can still change */
    private const OPEN_STATES = ['notstarted', 'inprogress', 'overdue'];

    /** @var bool|null Answer for unit tests */
    private static ?bool $service = null;

    /**
     * Whether the request comes through a web service, for example from the Moodle app.
     *
     * @return bool
     */
    public static function is_service(): bool {
        return self::$service ?? (defined('WS_SERVER') && WS_SERVER);
    }

    /**
     * Lets a unit test act like a web service. Moodle has set the constant by then.
     *
     * @param bool|null $service
     */
    public static function phpunit_set_service(?bool $service): void {
        if (PHPUNIT_TEST) {
            self::$service = $service;
        }
    }

    /**
     * Whether a page is closed for good.
     *
     * @param stdClass $rule
     * @param stdClass|null $row
     * @param int $now
     * @param int $grace Seconds to allow after the end
     * @return bool
     */
    public static function closed(stdClass $rule, ?stdClass $row, int $now, int $grace = 0): bool {
        if (!$row) {
            return false;
        }
        return ($rule->lockonleave && $row->timeclosed) ||
            ($rule->timelimit && $row->timestarted && $now >= $row->timestarted + $rule->timelimit + $grace);
    }

    /**
     * Opens a page.
     *
     * The page that is asked for is judged first. Going back to a closed page must not close the page the learner is on.
     *
     * @param quiz_attempt $attempt
     * @param int $page
     * @param int $now
     * @return array Page to go to instead or null if the page is open, -1 for the summary; and the seconds left, null for no limit
     */
    public static function enter(quiz_attempt $attempt, int $page, int $now): array {
        $rules = page_rules::of_attempt($attempt);
        if (!$rules) {
            return [null, null];
        }
        // Two windows that open two locked pages at the same moment would not see each other.
        $lock = array_filter(array_column($rules, 'lockonleave'))
            ? lock_config::get_lock_factory('quizaccess_case')->get_lock('attempt' . $attempt->get_attemptid(), 5) : null;
        try {
            return self::enter_page($attempt, $rules, $page, $now);
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }

    /**
     * Opens a page of a quiz with rules.
     *
     * @param quiz_attempt $attempt
     * @param stdClass[] $rules
     * @param int $page
     * @param int $now
     * @return array See enter()
     */
    private static function enter_page(quiz_attempt $attempt, array $rules, int $page, int $now): array {
        $attemptid = (int) $attempt->get_attemptid();
        $rows = progress::of_attempt($attemptid);
        $rule = $rules[$page] ?? null;
        if ($rule && self::closed($rule, $rows[$rule->slot] ?? null, $now)) {
            return [self::next_open($attempt, $rules, $rows, $page, $now), null];
        }
        foreach ($rules as $number => $other) {
            $row = $rows[$other->slot] ?? null;
            if ($number !== $page && $other->lockonleave && $row && $row->timestarted && !$row->timeclosed) {
                progress::note($attemptid, $other->slot, 'timeclosed', $now);
                page_closed::fire($attempt, $number);
            }
        }
        if (!$rule) {
            return [null, null];
        }
        progress::note($attemptid, $rule->slot, 'timestarted', $now);
        // The stored time counts, not the one of this request.
        $started = (int) progress::of_attempt($attemptid)[$rule->slot]->timestarted;
        return [null, $rule->timelimit ? max(0, $started + $rule->timelimit - $now) : null];
    }

    /**
     * Where to go instead of a closed page: the locked page the learner is on, else the next open one, else an earlier one.
     *
     * @param quiz_attempt $attempt
     * @param stdClass[] $rules
     * @param stdClass[] $rows
     * @param int $page
     * @param int $now
     * @return int
     */
    private static function next_open(quiz_attempt $attempt, array $rules, array $rows, int $page, int $now): int {
        foreach ($rules as $number => $rule) {
            $row = $rows[$rule->slot] ?? null;
            if ($rule->lockonleave && $row && $row->timestarted && !self::closed($rule, $row, $now)) {
                return $number;
            }
        }
        $count = $attempt->get_num_pages();
        $sequential = $attempt->get_navigation_method() === QUIZ_NAVMETHOD_SEQ;
        $candidates = array_merge(
            $page + 1 < $count ? range($page + 1, $count - 1) : [],
            $page > 0 && !$sequential ? range(0, $page - 1) : []
        );
        foreach ($candidates as $number) {
            if (!isset($rules[$number]) || !self::closed($rules[$number], $rows[$rules[$number]->slot] ?? null, $now)) {
                return $number;
            }
        }
        return -1;
    }

    /**
     * Slots whose answers may not change now: on pages that are closed, or that have a rule and were never opened.
     *
     * Exhibits are left out. Marks and notes are no answers, and an exhibit can go on over several pages.
     *
     * An attempt that is overdue can only be handed in, so all its pages with a rule are closed.
     *
     * @param quiz_attempt $attempt
     * @param int $now
     * @return int[]
     */
    public static function closed_slots(quiz_attempt $attempt, int $now): array {
        $rows = progress::of_attempt((int) $attempt->get_attemptid());
        $running = $attempt->get_state() === quiz_attempt::IN_PROGRESS;
        $closed = [];
        foreach (page_rules::of_attempt($attempt) as $page => $rule) {
            if (!$rule->timelimit && !$rule->lockonleave) {
                continue;
            }
            $row = $rows[$rule->slot] ?? null;
            if ($running && $row && $row->timestarted && !self::closed($rule, $row, $now, config::grace())) {
                continue;
            }
            foreach ($attempt->get_slots($page) as $slot) {
                if ($attempt->get_question_type_name($slot) !== 'exhibit') {
                    $closed[] = (int) $slot;
                }
            }
        }
        return $closed;
    }

    /**
     * Takes the answers of closed pages out of a request before the quiz reads it.
     *
     * The quiz takes over what the field "slots" names, and everything if the field is missing. So the field is always written,
     * also when the request came without it or carried it in the address.
     *
     * @param int $attemptid
     * @param int $now
     * @return bool Whether an answer was refused
     */
    public static function filter_request(int $attemptid, int $now): bool {
        global $CFG, $DB, $USER;
        // The quiz itself turns away everybody else.
        $record = $DB->get_record('quiz_attempts', ['id' => $attemptid, 'userid' => $USER->id], 'quiz, state');
        $quizid = $record && in_array($record->state, self::OPEN_STATES, true) ? (int) $record->quiz : 0;
        if (!$quizid || !page_rules::strict((int) $quizid) || !self::applies((int) $quizid)) {
            return false;
        }
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $attempt = quiz_attempt::create($attemptid);
        $closed = self::closed_slots($attempt, $now);
        $sent = optional_param('slots', null, PARAM_SEQUENCE);
        $slots = $sent === null ? $attempt->get_slots() : array_filter(explode(',', $sent));
        $_POST['slots'] = implode(',', array_diff($slots, $closed));
        return (bool) array_intersect($slots, $closed);
    }

    /**
     * Whether the learner may read an exhibit at this moment. The question type asks before it hands out a tab or a file.
     *
     * Without this check somebody could read the exhibit of a page with a time limit before opening the page.
     *
     * @param int $usageid
     * @param int $slot
     * @param int $now
     * @return bool
     */
    public static function readable(int $usageid, int $slot, int $now): bool {
        global $CFG, $DB;
        $record = $DB->get_record('quiz_attempts', ['uniqueid' => $usageid], 'id, quiz, state');
        if (!$record || !in_array($record->state, self::OPEN_STATES, true) || !page_rules::strict((int) $record->quiz)) {
            return true;
        }
        if (!self::applies((int) $record->quiz)) {
            return true;
        }
        if ($record->state !== quiz_attempt::IN_PROGRESS) {
            return false;
        }
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $attempt = quiz_attempt::create((int) $record->id);
        $rows = progress::of_attempt((int) $record->id);
        if (empty($rows[$slot]->timeshown)) {
            return false;
        }
        $rules = page_rules::of_attempt($attempt);
        $open = static fn(int $page): bool => !isset($rules[$page]) ||
            !self::closed($rules[$page], $rows[$rules[$page]->slot] ?? null, $now);
        $own = (int) $attempt->get_question_page($slot);
        if ($open($own)) {
            return true;
        }
        // The exhibit can go on over later pages.
        foreach ($rules as $page => $rule) {
            if ($page > $own && $open($page) && workspace::kept($attempt, $page) === $slot) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the rule is switched on for a quiz.
     *
     * @param int $quizid
     * @return bool
     */
    private static function applies(int $quizid): bool {
        return config::enabled() && settings_store::enabled($quizid);
    }
}
