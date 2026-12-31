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

/**
 * Web services.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'quizaccess_case_save_page' => [
        'classname' => 'quizaccess_case\external\save_page',
        'description' => 'Saves the rules of a quiz page.',
        'type' => 'write',
        'capabilities' => 'mod/quiz:manage',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'quizaccess_case_save_evidence' => [
        'classname' => 'quizaccess_case\external\save_evidence',
        'description' => 'Saves or removes the passages that justify the answer to a question.',
        'type' => 'write',
        'capabilities' => 'mod/quiz:manage',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
