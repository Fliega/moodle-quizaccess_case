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

use dml_write_exception;
use stdClass;

/**
 * When the pages and exhibits of an attempt were opened and closed.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /**
     * Everything known about an attempt.
     *
     * @param int $attemptid
     * @return stdClass[] By slot
     */
    public static function of_attempt(int $attemptid): array {
        global $DB;
        $fields = 'slot, timeshown, timestarted, timeclosed';
        return $DB->get_records('quizaccess_case_progress', ['attemptid' => $attemptid], '', $fields);
    }

    /**
     * Notes a time, unless there is one already. The first time counts: opening a page again does not give new time.
     *
     * @param int $attemptid
     * @param int $slot
     * @param string $field timeshown, timestarted or timeclosed
     * @param int $time
     */
    public static function note(int $attemptid, int $slot, string $field, int $time): void {
        global $DB;
        $key = ['attemptid' => $attemptid, 'slot' => $slot];
        if (!$DB->record_exists('quizaccess_case_progress', $key)) {
            try {
                $DB->insert_record('quizaccess_case_progress', $key + [$field => $time]);
                return;
            } catch (dml_write_exception $exception) {
                // The same page was opened twice at the same moment. The other request has made the row.
                if (!$DB->record_exists('quizaccess_case_progress', $key)) {
                    throw $exception;
                }
            }
        }
        $where = "attemptid = :attemptid AND slot = :slot AND $field = 0";
        $DB->set_field_select('quizaccess_case_progress', $field, $time, $where, $key);
    }

    /**
     * When an exhibit was shown first in a quiz attempt. The question type counts the waiting time of late tabs from here.
     *
     * @param int $usageid
     * @param int $slot
     * @return int|null Null outside of quizzes that use this rule
     */
    public static function first_shown(int $usageid, int $slot): ?int {
        global $DB;
        $attempt = $DB->get_record('quiz_attempts', ['uniqueid' => $usageid], 'id, quiz');
        if (!$attempt || !config::enabled()) {
            return null;
        }
        if ((string) $DB->get_field('quizaccess_case_settings', 'enabled', ['quizid' => $attempt->quiz]) === '0') {
            return null;
        }
        $time = $DB->get_field('quizaccess_case_progress', 'timeshown', ['attemptid' => $attempt->id, 'slot' => $slot]);
        // Nobody can shorten the waiting time by asking for a tab of an exhibit that was never opened.
        return (int) $time ?: \core\di::get(\core\clock::class)->time();
    }
}
