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
 * Imports the passages and questions of a QTI package.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use mod_quiz\quiz_settings;
use quizaccess_case\form\import_form;
use quizaccess_case\local\qti_stimulus_importer;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/quiz:manage', $context);
require_capability('moodle/question:add', $context);

$PAGE->set_url('/mod/quiz/accessrule/case/import.php', ['id' => $cm->id]);
$PAGE->set_title(get_string('qti', 'quizaccess_case') . ': ' . format_string($cm->name));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->disable();
$back = new moodle_url('/mod/quiz/accessrule/case/pages.php', ['id' => $cm->id]);

$form = new import_form(null, ['cmid' => $cm->id, 'locked' => quiz_has_attempts($cm->instance)]);
if ($form->is_cancelled()) {
    redirect($back);
}
$error = '';
if ($data = $form->get_data()) {
    $path = make_request_directory() . '/package.zip';
    $form->save_file('package', $path, true);
    try {
        $importer = new qti_stimulus_importer($path);
        $result = $importer->import(quiz_settings::create_for_cmid($cm->id), !empty($data->add));
        $message = get_string($result->added ? 'qti_added' : 'qti_done', 'quizaccess_case', $result);
        $problems = $importer->problems();
        if ($problems) {
            $message .= html_writer::alist(array_map('s', $problems));
        }
        redirect($back, $message, null, $problems ? notification::NOTIFY_WARNING : notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $exception) {
        if ($exception->module !== 'quizaccess_case') {
            throw $exception;
        }
        $error = $exception->getMessage();
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('qti', 'quizaccess_case'));
if ($error !== '') {
    echo $OUTPUT->notification($error, 'error');
}
echo html_writer::tag('p', get_string('qti_intro', 'quizaccess_case'));
$form->display();
echo $OUTPUT->footer();
