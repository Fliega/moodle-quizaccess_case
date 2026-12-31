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

namespace quizaccess_case\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Asks for a QTI package.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id', $this->_customdata['cmid']);
        $mform->setType('id', PARAM_INT);
        $types = ['accepted_types' => ['.zip']];
        $mform->addElement('filepicker', 'package', get_string('qti_file', 'quizaccess_case'), null, $types);
        $mform->addRule('package', null, 'required', null, 'client');
        $label = get_string($this->_customdata['locked'] ? 'qti_locked' : 'qti_add_label', 'quizaccess_case');
        $mform->addElement('advcheckbox', 'add', get_string('qti_add', 'quizaccess_case'), $label);
        $mform->setDefault('add', !$this->_customdata['locked']);
        if ($this->_customdata['locked']) {
            $mform->hardFreeze('add');
        }
        $this->add_action_buttons(true, get_string('import'));
    }
}
