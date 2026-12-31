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

namespace quizaccess_case\task;

use core\task\scheduled_task;

/**
 * Deletes data of attempts and questions that no longer exist. Resetting a course deletes attempts without telling anybody.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends scheduled_task {
    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_cleanup', 'quizaccess_case');
    }

    /**
     * Deletes the rows.
     */
    public function execute() {
        global $DB;
        foreach (['progress', 'dwell'] as $table) {
            $DB->delete_records_select(
                "quizaccess_case_$table",
                "NOT EXISTS (SELECT 1 FROM {quiz_attempts} qa WHERE qa.id = {quizaccess_case_$table}.attemptid)"
            );
        }
        foreach (['pagerules' => 'slotid', 'evidence' => 'exhibitslotid'] as $table => $field) {
            $DB->delete_records_select(
                "quizaccess_case_$table",
                "NOT EXISTS (SELECT 1 FROM {quiz_slots} s WHERE s.id = {quizaccess_case_$table}.$field)"
            );
        }
        $DB->delete_records_select(
            'quizaccess_case_evidence',
            'NOT EXISTS (SELECT 1 FROM {quiz_slots} s WHERE s.id = {quizaccess_case_evidence}.slotid)'
        );
    }
}
