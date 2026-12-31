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

use mod_quiz\event\attempt_deleted;
use mod_quiz\event\attempt_submitted;
use mod_quiz\quiz_attempt;
use qtype_exhibit\local\annotations;
use quizaccess_case\event\exhibit_tab_viewed;

/**
 * Takes over the reading times that the browser has saved with the answers.
 *
 * The numbers come from the browser of the learner. They can be wrong or made up and are never used for a grade or a decision.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class telemetry {
    /**
     * An attempt was handed in.
     *
     * @param attempt_submitted $event
     */
    public static function attempt_submitted(attempt_submitted $event): void {
        global $CFG;
        if (!config::enabled() || !workspace::has_exhibit((int) $event->other['quizid'])) {
            return;
        }
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $attempt = quiz_attempt::create($event->objectid);
        if (($attempt->get_quiz()->caseenabled ?? 1) && config::telemetry($attempt->get_quiz())) {
            self::collect($attempt);
        }
    }

    /**
     * An attempt was deleted.
     *
     * @param attempt_deleted $event
     */
    public static function attempt_deleted(attempt_deleted $event): void {
        global $DB;
        $DB->delete_records('quizaccess_case_progress', ['attemptid' => $event->objectid]);
        $DB->delete_records('quizaccess_case_dwell', ['attemptid' => $event->objectid]);
    }

    /**
     * Stores the times of an attempt in a form that reports can add up. An attempt that was opened again replaces its old times.
     *
     * @param quiz_attempt $attempt
     */
    public static function collect(quiz_attempt $attempt): void {
        global $DB;
        $attemptid = (int) $attempt->get_attemptid();
        $rows = [];
        $first = [];
        $active = [];
        foreach (workspace::exhibits($attempt, $attempt->get_slots()) as $slot) {
            $qa = $attempt->get_question_attempt($slot);
            $times = annotations::dwell((string) $qa->get_last_qt_var('dwell'));
            foreach (array_intersect_key($times['tabs'], $qa->get_question()->tabs) as $key => $seconds) {
                $visits = max(1, $times['visits'][$key] ?? 1);
                $rows[] = [$slot, $key, $seconds, $visits, null];
            }
            foreach ($times['active'] as $question => $seconds) {
                // Two exhibits on one page measure the same questions.
                $active[$question] = max($active[$question] ?? 0, $seconds);
            }
            foreach ($times['first'] as $question => $seconds) {
                $first[$question] = min($first[$question] ?? $seconds, $seconds);
            }
        }
        foreach (array_intersect(array_keys($active + $first), $attempt->get_slots()) as $slot) {
            $rows[] = [$slot, null, $active[$slot] ?? 0, 0, $first[$slot] ?? null];
        }
        $DB->delete_records('quizaccess_case_dwell', ['attemptid' => $attemptid]);
        $DB->insert_records('quizaccess_case_dwell', array_map(static fn(array $row): array => [
            'attemptid' => $attemptid,
            'slot' => $row[0],
            'tabkey' => $row[1],
            'seconds' => $row[2],
            'visits' => $row[3],
            'firstanswer' => $row[4],
        ], $rows));
        foreach ($rows as [$slot, $key, $seconds, $visits]) {
            if ($key !== null) {
                exhibit_tab_viewed::fire($attempt, $slot, $key, $seconds, $visits);
            }
        }
    }
}
