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

use core\output\notification;
use html_writer;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use moodle_page;

/**
 * Prepares the pages of an attempt and its review: opens the page, and tells the script what to put where.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class workspace {
    /** @var array|null What the footer needs: attempt, page number, exhibits, configuration. */
    private static ?array $current = null;

    /**
     * Whether a quiz contains an exhibit.
     *
     * @param int $quizid
     * @return bool
     */
    public static function has_exhibit(int $quizid): bool {
        global $DB;
        $random = $DB->record_exists_sql(
            "SELECT 1
               FROM {quiz_slots} s
               JOIN {question_set_references} r ON r.component = 'mod_quiz' AND r.questionarea = 'slot' AND r.itemid = s.id
              WHERE s.quizid = :quizid",
            ['quizid' => $quizid]
        );
        // Which question a random slot draws is known only in the attempt.
        return ($random && $DB->record_exists('question', ['qtype' => 'exhibit'])) || $DB->record_exists_sql(
            "SELECT 1
               FROM {quiz_slots} s
               JOIN {question_references} r ON r.component = 'mod_quiz' AND r.questionarea = 'slot' AND r.itemid = s.id
               JOIN {question_versions} v ON v.questionbankentryid = r.questionbankentryid
               JOIN {question} q ON q.id = v.questionid
              WHERE s.quizid = :quizid AND q.qtype = 'exhibit'",
            ['quizid' => $quizid]
        );
    }

    /**
     * Called by the quiz for each page of an attempt, before anything is printed.
     *
     * @param moodle_page $page
     * @param quiz_settings $quizobj
     */
    public static function setup(moodle_page $page, quiz_settings $quizobj): void {
        $review = $page->pagetype === 'mod-quiz-review';
        if (!$review && $page->pagetype !== 'mod-quiz-attempt') {
            return;
        }
        $attempt = self::attempt($quizobj);
        if (!$attempt) {
            return;
        }
        // Newer versions of Moodle can make attempts before the quiz opens, and show them without starting them.
        if (!$review && $attempt->get_state() === guard::NOT_STARTED) {
            redirect($attempt->view_url());
        }
        if ($review === ($attempt->get_state() === quiz_attempt::IN_PROGRESS)) {
            return;
        }
        $number = $attempt->force_page_number_into_range(optional_param('page', 0, PARAM_INT));
        $left = null;
        if (!$review) {
            // The quiz is about to turn away somebody who jumps ahead. Nothing may start then, least of all the clock of a tab.
            if (!self::may_open($attempt) || !$attempt->check_page_access($number)) {
                return;
            }
            $left = self::open($attempt, $number);
        }
        $all = $review && self::shows_all($attempt);
        $slots = $attempt->get_slots($all ? 'all' : $number);
        $exhibits = self::exhibits($attempt, $slots);
        $kept = $all || $exhibits ? null : self::kept($attempt, $number);
        if (!$review) {
            foreach (array_filter(array_merge($exhibits, [$kept])) as $slot) {
                progress::note((int) $attempt->get_attemptid(), $slot, 'timeshown', self::now());
            }
        }
        if (!$exhibits && !$kept && $left === null) {
            return;
        }
        page_values::replace($attempt, (int) end($slots));
        $page->add_body_class('quizaccess_case');
        if (!$review && config::telemetry($attempt->get_quiz())) {
            $page->add_body_class('quizaccess_case-track');
        }
        $rule = page_rules::of_attempt($attempt)[$number] ?? null;
        self::$current = [
            'attempt' => $attempt,
            'kept' => $kept,
            'review' => $review,
            'config' => [
                'review' => $review,
                'usage' => (int) $attempt->get_uniqueid(),
                'cmid' => (int) $attempt->get_cmid(),
                'attempt' => (int) $attempt->get_attemptid(),
                'split' => (int) ($attempt->get_quiz()->casesplit ?? 50),
                'exhibits' => array_map(static fn(int $slot): array => [
                    'slot' => $slot,
                    'name' => format_string($attempt->get_question_name($slot), true, [
                        'context' => $attempt->get_context(),
                        'escape' => false,
                    ]),
                ], $kept ? [$kept] : $exhibits),
                'kept' => (bool) $kept,
                'left' => $left,
                'lock' => !$review && $rule && $rule->lockonleave,
                'evidence' => $review ? evidence::for_review($attempt, $slots, $kept ? [$kept] : $exhibits) : null,
            ],
        ];
        $page->requires->js_call_amd('quizaccess_case/workspace', 'init');
    }

    /**
     * The attempt of this page. The pages of the quiz have loaded it already, and loading it is expensive.
     *
     * @param quiz_settings $quizobj
     * @return quiz_attempt|null
     */
    private static function attempt(quiz_settings $quizobj): ?quiz_attempt {
        $id = optional_param('attempt', 0, PARAM_INT);
        $attempt = $GLOBALS['attemptobj'] ?? null;
        if (!$attempt instanceof quiz_attempt || (int) $attempt->get_attemptid() !== $id) {
            $attempt = $id ? quiz_attempt::create($id) : null;
        }
        return $attempt && (int) $attempt->get_quizid() === (int) $quizobj->get_quizid() ? $attempt : null;
    }

    /**
     * Whether the page is going to be shown. The clock may not start in front of a password or a closed quiz.
     *
     * @param quiz_attempt $attempt
     * @return bool
     */
    private static function may_open(quiz_attempt $attempt): bool {
        $manager = $attempt->get_access_manager(time());
        return ($attempt->is_preview_user() || !$manager->prevent_access()) &&
            !$manager->is_preflight_check_required($attempt->get_attemptid());
    }

    /**
     * Opens the page or leaves it.
     *
     * @param quiz_attempt $attempt
     * @param int $number
     * @return int|null Seconds left, null for no limit
     */
    private static function open(quiz_attempt $attempt, int $number): ?int {
        [$other, $left] = guard::enter($attempt, $number, self::now());
        if ($other !== null) {
            redirect(
                $other < 0 ? $attempt->summary_url() : $attempt->attempt_url(null, $other),
                get_string('pageclosed', 'quizaccess_case', $number + 1),
                null,
                notification::NOTIFY_WARNING
            );
        }
        return $left;
    }

    /**
     * Whether the review shows all pages at once.
     *
     * @param quiz_attempt $attempt
     * @return bool
     */
    private static function shows_all(quiz_attempt $attempt): bool {
        // The same decision as in review.php.
        $default = $attempt->get_default_show_all('review') && !optional_param('page', 0, PARAM_INT);
        return (bool) optional_param('showall', $default, PARAM_BOOL);
    }

    /**
     * Exhibits among some slots.
     *
     * @param quiz_attempt $attempt
     * @param int[] $slots
     * @return int[]
     */
    public static function exhibits(quiz_attempt $attempt, array $slots): array {
        return array_values(array_map('intval', array_filter(
            $slots,
            static fn($slot): bool => $attempt->get_question_type_name($slot) === 'exhibit'
        )));
    }

    /**
     * The exhibit of an earlier page that stays on this one.
     *
     * @param quiz_attempt $attempt
     * @param int $number
     * @return int|null
     */
    public static function kept(quiz_attempt $attempt, int $number): ?int {
        if (empty(page_rules::of_attempt($attempt)[$number]->keepexhibit)) {
            return null;
        }
        $slots = $attempt->get_slots($number);
        $first = (int) reset($slots);
        if (self::exhibits($attempt, $slots)) {
            return null;
        }
        $earlier = self::exhibits($attempt, array_filter($attempt->get_slots(), static fn($slot): bool => $slot < $first));
        return $earlier ? end($earlier) : null;
    }

    /**
     * HTML for the end of the page: the settings of the script, and an exhibit of an earlier page.
     *
     * @return string
     */
    public static function footer(): string {
        global $PAGE;
        if (!self::$current) {
            return '';
        }
        ['attempt' => $attempt, 'kept' => $kept, 'review' => $review, 'config' => $config] = self::$current;
        self::$current = null;
        $html = '';
        if ($kept) {
            $renderer = $PAGE->get_renderer('mod_quiz');
            $url = $review ? $attempt->review_url($kept) : $attempt->attempt_url($kept);
            $html = $attempt->render_question($kept, $review, $renderer, $url);
        }
        return html_writer::div($html, '', ['id' => 'qacase-data', 'hidden' => 'hidden', 'data-config' => json_encode($config)]);
    }

    /**
     * Current time.
     *
     * @return int
     */
    private static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }
}
