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
 * Reading report of a quiz: how long tabs were read, what was marked, and which attempts are unusual.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\single_select;
use mod_quiz\quiz_settings;
use quizaccess_case\output\report;
use quizaccess_case\report\case_analytics;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('id', PARAM_INT);
$slot = optional_param('slot', 0, PARAM_INT);
$cohort = optional_param('cohort', 'all', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('quizaccess/case:viewtelemetry', $context);

$quizobj = quiz_settings::create_for_cmid($cm->id);
$structure = $quizobj->get_structure();
$exhibits = [];
foreach ($structure->get_slots() as $row) {
    if ($structure->get_question_type_for_slot($row->slot) === 'exhibit') {
        $name = $structure->get_question_in_slot($row->slot)->name;
        $exhibits[(int) $row->slot] = format_string($name, true, ['context' => $context, 'escape' => false]);
    }
}
$slot = isset($exhibits[$slot]) ? $slot : (int) array_key_first($exhibits);
$cohort = in_array($cohort, ['all', 'top', 'bottom'], true) ? $cohort : 'all';

$url = new moodle_url('/mod/quiz/accessrule/case/report.php', ['id' => $cm->id, 'slot' => $slot]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('report', 'quizaccess_case') . ': ' . format_string($cm->name));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->disable();

// With separate groups a teacher sees the own groups only, and nobody when there are none.
$groupid = (int) groups_get_activity_group($cm, true);
$separate = (int) groups_get_activity_groupmode($cm) === SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $context);
$analytics = new case_analytics($quizobj, $slot, $groupid, $separate ? (int) $USER->id : 0);

if ($download !== '' && $exhibits) {
    $rows = [];
    foreach ($analytics->tabs() as $row) {
        $rows[] = ['tab', $row['name'], $row['measured'], $row['readers'], $row['median'], $row['top'], $row['bottom'], null];
    }
    foreach ($analytics->questions() as $row) {
        $rows[] = ['question', $row['name'], null, null, $row['median'], $row['top'], $row['bottom'], $row['first']];
    }
    $columns = ['kind', 'name', 'measured', 'readers', 'median', 'top', 'bottom', 'first'];
    $titles = array_map(static fn(string $name): string => get_string("column_$name", 'quizaccess_case'), $columns);
    \core\dataformat::download_data(
        clean_filename(format_string($cm->name) . '-' . get_string('report', 'quizaccess_case')),
        $download === 'json' ? 'json' : 'csv',
        $titles,
        $rows,
        static fn(array $row): array => array_map(
            // A spreadsheet would run a name that starts like a formula.
            static fn($value) => $download === 'csv' && is_string($value) && preg_match('/^[=+\-@\t\r]/', $value)
                ? "'$value" : $value,
            $row
        )
    );
    die();
}

$PAGE->requires->js_call_amd('quizaccess_case/heatmap', 'init', ['qacase-heatmap']);
$html = '';
if ($exhibits) {
    $report = new report($quizobj, $analytics, $cohort, $url);
    $html = $OUTPUT->render_from_template('quizaccess_case/report', $report->export_for_template($OUTPUT));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'quizaccess_case'));
if (!$exhibits) {
    echo $OUTPUT->notification(get_string('noexhibits', 'quizaccess_case'), 'info');
} else {
    groups_print_activity_menu($cm, $url);
    if (count($exhibits) > 1) {
        $select = new single_select($url, 'slot', $exhibits, $slot, null);
        $select->set_label(get_string('exhibit', 'quizaccess_case'));
        echo $OUTPUT->render($select);
    }
    echo $html;
    if ($analytics->count()) {
        $links = array_map(static fn(string $format): string => html_writer::link(
            new moodle_url($url, ['download' => $format]),
            get_string("download_$format", 'quizaccess_case'),
            ['class' => 'btn btn-secondary']
        ), ['csv', 'json']);
        echo html_writer::div(implode(' ', $links), 'mt-3');
    }
}
echo $OUTPUT->footer();
