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

namespace quizaccess_case\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_quiz\quiz_settings;
use moodle_exception;
use quizaccess_case\local\config;
use quizaccess_case\local\page_rules;

/**
 * Saves the rules of a quiz page.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_page extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module of the quiz'),
            'page' => new external_value(PARAM_INT, 'Number of the page, from 1'),
            'timelimit' => new external_value(PARAM_INT, 'Seconds, 0 for none'),
            'lockonleave' => new external_value(PARAM_BOOL, 'Whether the page closes when it is left'),
            'keepexhibit' => new external_value(PARAM_BOOL, 'Whether the exhibit of an earlier page stays'),
        ]);
    }

    /**
     * Saves the rules.
     *
     * @param int $cmid
     * @param int $page
     * @param int $timelimit
     * @param bool $lockonleave
     * @param bool $keepexhibit
     * @return array
     */
    public static function execute(int $cmid, int $page, int $timelimit, bool $lockonleave, bool $keepexhibit): array {
        global $DB;
        $data = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'page' => $page,
            'timelimit' => $timelimit,
            'lockonleave' => $lockonleave,
            'keepexhibit' => $keepexhibit,
        ]);
        $context = context_module::instance($data['cmid']);
        self::validate_context($context);
        require_capability('mod/quiz:manage', $context);
        $quizid = (int) quiz_settings::create_for_cmid($data['cmid'])->get_quizid();
        $slotids = $DB->get_records_select_menu('quiz_slots', 'quizid = :quizid AND page = :page', [
            'quizid' => $quizid,
            'page' => $data['page'],
        ], 'slot', 'slot, id');
        if (!$slotids || $data['timelimit'] < 0 || $data['timelimit'] > config::MAX_LIMIT) {
            throw new moodle_exception('error_page', 'quizaccess_case');
        }
        $old = (object) ['timelimit' => 0, 'lockonleave' => 0];
        foreach (array_intersect_key(page_rules::of_quiz($quizid), $slotids) as $rule) {
            $old = $rule;
        }
        $shorter = $data['timelimit'] && (!$old->timelimit || $data['timelimit'] < $old->timelimit);
        // Learners who have the page on their screen would lose their answers. More time or no lock is always possible.
        if (($shorter || ($data['lockonleave'] && !$old->lockonleave)) && page_rules::running($quizid)) {
            throw new moodle_exception('error_running', 'quizaccess_case');
        }
        page_rules::save($quizid, array_values($slotids), $data['timelimit'], $data['lockonleave'], $data['keepexhibit']);
        return ['saved' => true];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['saved' => new external_value(PARAM_BOOL, 'Whether the rules were saved')]);
    }
}
