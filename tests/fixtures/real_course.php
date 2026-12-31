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
 * Creates a course of realistic size for trials: three quizzes with case studies, a teacher, a tutor and learners.
 *
 * For test sites only. The test plan in docs/TEST_PLAN.md uses this course.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// Moodle 5.1 and later keep the plugin below "public". The configuration is always six folders up.
require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/question/format.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quizaccess_case\local\page_rules;

[$options, $unknown] = cli_get_params(
    ['help' => false, 'learners' => 60, 'password' => ''],
    ['h' => 'help']
);
if ($unknown || $options['help'] || $options['password'] === '') {
    cli_writeln('Creates a course with three quizzes, a teacher, a tutor and learners. For test sites only.

--learners=60      Number of learners, in four groups
--password=...     Password of all new accounts (required)');
    exit($options['help'] ? 0 : 1);
}

\core\session\manager::set_user(get_admin());
mt_srand(7);
$number = $DB->count_records_select('course', $DB->sql_like('shortname', '?'), ['CASE%']) + 1;
$generator = new testing_data_generator();
$prefix = "case$number";

// The names contain what often breaks pages: signs of HTML, an apostrophe, other scripts.
$firstnames = ['Lena', 'Jonas', 'Amara', 'Mateo', 'Priya', 'Elif', 'Noah', 'Chloé', 'Kwame', '<b>Ann</b>', 'لينا', '小龍'];
$lastnames = ['Berg', 'Keller', 'Osei', 'Vargas', 'Nair', 'Demir', "O'Neil & Sons", 'Rossi', 'Mensah', 'Eriksen', 'Haddad'];

$course = create_course((object) [
    'fullname' => "Clinical reasoning & law $number",
    'shortname' => "CASE$number",
    'category' => 1,
    'numsections' => 3,
]);
// No welcome messages: the site may be able to send e-mails.
$DB->set_field('enrol', 'customint1', 0, ['courseid' => $course->id, 'enrol' => 'manual']);

$person = function (string $name, string $role) use ($course, $generator, $options, $firstnames, $lastnames): int {
    global $DB;
    static $count = 0;
    $id = $generator->create_user([
        'username' => $name,
        'firstname' => 'New',
        'lastname' => $lastnames[$count++ % count($lastnames)],
        'email' => "$name@example.com",
        'password' => $options['password'],
        'auth' => 'manual',
        'confirmed' => 1,
    ])->id;
    // Moodle removes tags from new names. Names from an old import can still have them.
    $DB->set_field('user', 'firstname', $firstnames[($count - 1) % count($firstnames)], ['id' => $id]);
    $generator->enrol_user($id, $course->id, $role);
    return (int) $id;
};
$teacher = $person("{$prefix}teacher", 'editingteacher');
$tutor = $person("{$prefix}tutor", 'teacher');
$learners = [];
for ($i = 1; $i <= $options['learners']; $i++) {
    $learners[] = $person("{$prefix}learner$i", 'student');
}
foreach (range(1, 4) as $i) {
    $group = groups_create_group((object) ['courseid' => $course->id, 'name' => "Ward $i & friends"]);
    foreach ($learners as $index => $learner) {
        if ($index % 4 === $i - 1) {
            groups_add_member($group, $learner);
        }
    }
    if ($i === 1) {
        groups_add_member($group, $tutor);
    }
}
cli_writeln('Accounts: ' . (count($learners) + 2));

/**
 * Adds a quiz with all questions of the file. The first exhibit is on page 1, the second on page 2, the other types on page 3.
 *
 * @param stdClass $course
 * @param string $name
 * @param array $settings
 * @return stdClass Row of the quiz
 */
function quizaccess_case_trial_quiz(stdClass $course, string $name, array $settings): stdClass {
    global $CFG, $DB;
    $defaults = (array) get_config('quiz');
    $form = (object) ($settings + array_filter($defaults, 'is_scalar') + [
        'modulename' => 'quiz',
        'module' => $DB->get_field('modules', 'id', ['name' => 'quiz'], MUST_EXIST),
        'section' => 1,
        'visible' => 1,
        'visibleoncoursepage' => 1,
        'cmidnumber' => '',
        'groupingid' => 0,
        'intro' => '',
        'introformat' => FORMAT_HTML,
        'timeopen' => 0,
        'timeclose' => 0,
        'quizpassword' => '',
        'feedbacktext' => [['text' => '', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()]],
        'feedbackboundaries' => [],
    ]);
    foreach (['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'rightanswer'] as $item) {
        foreach (['immediately', 'open', 'closed'] as $time) {
            $form->{$item . $time} = 1;
        }
    }
    $form->name = $name;
    $form->grade = 10;
    $form->preferredbehaviour = 'deferredfeedback';
    $cm = add_moduleinfo($form, $course);
    $context = context_module::instance($cm->coursemodule);
    $category = $CFG->branch < 500
        ? question_make_default_categories([$context])
        : question_get_default_category($context->id, true);

    $format = new qformat_xml();
    $format->setCategory($category);
    $format->setCourse($course);
    $format->setContexts([$context]);
    $format->setFilename(__DIR__ . '/case_exam.xml');
    $format->setRealfilename('case_exam.xml');
    $format->setMatchgrades('error');
    $format->setCatfromfile(false);
    $format->setContextfromfile(false);
    $format->setStoponerror(true);
    $format->set_display_progress(false);
    if (!$format->importpreprocess() || !$format->importprocess() || !$format->importpostprocess()) {
        cli_error('The questions could not be imported.');
    }
    $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
    foreach ($format->questionids as $index => $id) {
        $exhibit = $DB->get_field('question', 'qtype', ['id' => $id]) === 'exhibit';
        quiz_add_quiz_question($id, $quiz, $index < 5 ? 1 : ($index < 8 ? 2 : 3), $exhibit ? 0 : 1);
    }
    quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    cli_writeln("$name: " . count($format->questionids) . " questions, $CFG->wwwroot/mod/quiz/view.php?id=$cm->coursemodule");
    return $DB->get_record('quiz', ['id' => $quiz->id]);
}

/**
 * Attempt of a learner with answers, marks and reading times.
 *
 * @param stdClass $quiz
 * @param int $userid
 * @param float $skill Share of right answers
 * @param bool $quick Whether the learner answers without reading
 */
function quizaccess_case_trial_attempt(stdClass $quiz, int $userid, float $skill, bool $quick): void {
    global $DB;
    \core\session\manager::set_user($DB->get_record('user', ['id' => $userid]));
    $start = time() - 3000;
    $settings = quiz_settings::create($quiz->id, $userid);
    $usage = question_engine::make_questions_usage_by_activity('mod_quiz', $settings->get_context());
    $usage->set_preferred_behaviour($quiz->preferredbehaviour);
    $attempt = quiz_create_attempt($settings, 1, null, $start, false, $userid);
    quiz_start_new_attempt($settings, $usage, $attempt, 1, $start);
    quiz_attempt_save_started($settings, $usage, $attempt);
    $attemptobj = quiz_attempt::create($attempt->id);
    $lucky = fn(): bool => mt_rand() / mt_getrandmax() < $skill;

    $data = [];
    $active = [];
    foreach ($attemptobj->get_slots() as $slot) {
        $qa = $attemptobj->get_question_attempt($slot);
        if ($qa->get_question()->get_type_name() === 'exhibit') {
            continue;
        }
        $active[$slot] = $quick ? 2 : mt_rand(30, 240);
        if ($quick || $lucky()) {
            $data[$slot] = $qa->get_question()->get_type_name() === 'essay'
                ? ['answer' => '<p>Restrict fluids and stop the drug, because sodium is low.</p>', 'answerformat' => FORMAT_HTML]
                : ($qa->get_correct_response() ?? []);
        }
    }
    foreach ($attemptobj->get_slots() as $slot) {
        $question = $attemptobj->get_question_attempt($slot)->get_question();
        if ($question->get_type_name() !== 'exhibit') {
            continue;
        }
        $tabs = [];
        $marks = [];
        foreach ($question->tabs as $key => $tab) {
            $tabs[$key] = $quick ? 2 : (int) ((30 + 200 * $skill) * mt_rand(70, 130) / 100);
            if ($tab->contenttype === 'html' && $lucky()) {
                $from = mt_rand(5, 40);
                $marks[] = ['t' => $key, 'p' => 0, 's' => $from, 'e' => $from + mt_rand(10, 60), 'k' => mt_rand(0, 1) ? 'y' : 'g'];
            }
        }
        $data[$slot] = [
            'seen' => 1,
            'highlights' => json_encode($marks),
            'scratchpad' => str_repeat("Sodium low, check osmolality & fluids.\n", mt_rand(1, 10)),
            'dwell' => json_encode(['tabs' => $tabs, 'visits' => array_map(fn() => mt_rand(1, 6), $tabs), 'active' => $active]),
        ];
    }
    $usage = question_engine::load_questions_usage_by_activity($attempt->uniqueid);
    foreach ($data as $slot => $response) {
        $usage->process_action($slot, $response, time());
    }
    question_engine::save_questions_usage_by_activity($usage);
    $attemptobj = quiz_attempt::create($attempt->id);
    if (method_exists($attemptobj, 'process_submit')) {
        $attemptobj->process_submit(time(), false);
        quiz_attempt::create($attempt->id)->process_grade_submission(time());
    } else {
        $attemptobj->process_finish(time(), false);
    }
}

$exam = quizaccess_case_trial_quiz($course, 'Case exam', ['groupmode' => SEPARATEGROUPS]);
$timed = quizaccess_case_trial_quiz($course, 'Timed case exam', ['groupmode' => NOGROUPS, 'timelimit' => 3600]);
$onebyone = quizaccess_case_trial_quiz(
    $course,
    'Case exam <page by page>',
    ['groupmode' => NOGROUPS, 'navmethod' => QUIZ_NAVMETHOD_SEQ, 'shuffleanswers' => 1]
);

$slots = $DB->get_records_menu('quiz_slots', ['quizid' => $timed->id], 'slot', 'slot, id');
page_rules::save($timed->id, [$slots[1]], 120, false, false);
page_rules::save($timed->id, [$slots[6]], 0, true, false);
page_rules::save($timed->id, [$slots[9]], 0, false, true);

// The last five learners have not begun, for trials by hand.
foreach (array_slice($learners, 0, -5) as $index => $learner) {
    quizaccess_case_trial_attempt($exam, $learner, [0.9, 0.6, 0.3][$index % 3], in_array($index, [9, 21], true));
}
\core\session\manager::set_user(get_admin());
cli_writeln('Attempts: ' . $DB->count_records('quiz_attempts', ['quiz' => $exam->id]));
cli_writeln("Teacher {$prefix}teacher, tutor {$prefix}tutor, learners {$prefix}learner1 to {$prefix}learner" . count($learners));
