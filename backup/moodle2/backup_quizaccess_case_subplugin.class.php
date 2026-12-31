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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/backup_mod_quiz_access_subplugin.class.php');

/**
 * Backs up settings, page rules and evidence, and with user data the times of attempts.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_quizaccess_case_subplugin extends backup_mod_quiz_access_subplugin {
    /**
     * Data of the quiz.
     *
     * @return backup_subplugin_element
     */
    protected function define_quiz_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $subplugin->add_child($wrapper);
        $tables = [
            'settings' => ['enabled', 'split', 'telemetry', 'evidence', 'watermark'],
            'pagerules' => ['slotid', 'timelimit', 'lockonleave', 'keepexhibit'],
            'evidence' => ['slotid', 'exhibitslotid', 'ranges', 'usermodified', 'timemodified'],
        ];
        foreach ($tables as $table => $fields) {
            $element = new backup_nested_element("quizaccess_case_$table", null, $fields);
            $wrapper->add_child($element);
            $element->set_source_table("quizaccess_case_$table", ['quizid' => backup::VAR_ACTIVITYID]);
            if ($table === 'evidence') {
                $element->annotate_ids('user', 'usermodified');
            }
        }
        return $subplugin;
    }

    /**
     * Data of an attempt.
     *
     * @return backup_subplugin_element
     */
    protected function define_attempt_subplugin_structure() {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $subplugin->add_child($wrapper);
        $tables = [
            'progress' => ['slot', 'timeshown', 'timestarted', 'timeclosed'],
            'dwell' => ['slot', 'tabkey', 'seconds', 'visits', 'firstanswer'],
        ];
        foreach ($tables as $table => $fields) {
            $element = new backup_nested_element("quizaccess_case_$table", null, $fields);
            $wrapper->add_child($element);
            $element->set_source_table("quizaccess_case_$table", ['attemptid' => backup::VAR_PARENTID]);
        }
        return $subplugin;
    }
}
