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
 * Rules of the pages of a quiz.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\quiz_settings;
use quizaccess_case\output\pages;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/quiz:manage', $context);

$PAGE->set_url('/mod/quiz/accessrule/case/pages.php', ['id' => $cm->id]);
$PAGE->set_title(get_string('pages', 'quizaccess_case') . ': ' . format_string($cm->name));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->disable();

$page = new pages(quiz_settings::create_for_cmid($cm->id));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pages', 'quizaccess_case'));
echo html_writer::tag('p', get_string('pages_intro', 'quizaccess_case'));
if (has_capability('moodle/question:add', $context)) {
    $url = new moodle_url('/mod/quiz/accessrule/case/import.php', ['id' => $cm->id]);
    echo html_writer::tag('p', html_writer::link($url, get_string('qti', 'quizaccess_case')));
}
echo $OUTPUT->render_from_template('quizaccess_case/pages', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
