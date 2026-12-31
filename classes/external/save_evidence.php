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
use quizaccess_case\local\evidence;

/**
 * Saves the passages that justify the answer to a question.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_evidence extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module of the quiz'),
            'slot' => new external_value(PARAM_INT, 'Slot of the question'),
            'exhibit' => new external_value(PARAM_INT, 'Slot of the exhibit'),
            'ranges' => new external_value(PARAM_RAW, 'Passages as JSON, an empty list to remove them'),
        ]);
    }

    /**
     * Saves the passages.
     *
     * @param int $cmid
     * @param int $slot
     * @param int $exhibit
     * @param string $ranges
     * @return array
     */
    public static function execute(int $cmid, int $slot, int $exhibit, string $ranges): array {
        ['cmid' => $cmid, 'slot' => $slot, 'exhibit' => $exhibit, 'ranges' => $ranges] = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'slot' => $slot, 'exhibit' => $exhibit, 'ranges' => $ranges]
        );
        $context = context_module::instance($cmid);
        self::validate_context($context);
        require_capability('mod/quiz:manage', $context);
        $clean = evidence::clean($ranges);
        evidence::save((int) quiz_settings::create_for_cmid($cmid)->get_quizid(), $slot, $exhibit, $clean);
        return ['count' => count($clean)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['count' => new external_value(PARAM_INT, 'Number of stored passages')]);
    }
}
