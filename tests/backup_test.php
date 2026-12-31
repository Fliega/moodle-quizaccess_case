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

namespace quizaccess_case;

use backup;
use backup_controller;
use mod_quiz\quiz_settings;
use quizaccess_case\local\evidence;
use quizaccess_case\local\page_rules;
use restore_controller;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/case_testcase.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests of backup and restore of both plugins.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \backup_quizaccess_case_subplugin
 * @covers \restore_quizaccess_case_subplugin
 * @covers \backup_qtype_exhibit_plugin
 * @covers \restore_qtype_exhibit_plugin
 */
final class backup_test extends case_testcase {
    /**
     * Copies the course with its attempts into a new one.
     *
     * @param callable|null $edit Changes the file of the quiz between backup and restore
     * @return int Id of the new course
     */
    private function copy_course(?callable $edit = null): int {
        global $CFG, $USER;
        $this->setAdminUser();
        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $backup = new backup_controller(
            backup::TYPE_1COURSE,
            $this->course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        $backup->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $backup->get_plan()->get_setting('users')->set_value(true);
        $id = $backup->get_backupid();
        $backup->execute_plan();
        $backup->destroy();
        if ($edit) {
            foreach (glob("$CFG->tempdir/backup/$id/activities/quiz_*/quiz.xml") as $file) {
                file_put_contents($file, $edit(file_get_contents($file)));
            }
        }
        $courseid = \restore_dbops::create_new_course('Copy', 'COPY', $this->course->category);
        $restore = new restore_controller(
            $id,
            $courseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        return (int) $courseid;
    }

    /**
     * A course with attempts comes back complete, with rules on the new questions.
     */
    public function test_course(): void {
        global $DB;
        $this->make_quiz(['caseenabled' => 1, 'casesplit' => 40, 'casetelemetry' => 1, 'caseevidence' => 1, 'casewatermark' => 0]);
        $this->rule(4, 90, true, true);
        evidence::save($this->quiz->id, 2, 1, [['t' => 'chart', 'p' => 0, 's' => 1, 'e' => 9]]);
        $attempt = $this->attempt();
        local\guard::enter($attempt, 1, 5000);
        $times = json_encode(['tabs' => ['chart' => 40], 'active' => ['2' => 12], 'first' => ['2' => 9]]);
        $this->finish($attempt, [1 => ['seen' => 1, 'dwell' => $times, 'scratchpad' => 'Note & more'], 2 => ['answer' => 1]]);
        $courseid = $this->copy_course();

        $copy = $DB->get_record('quiz', ['course' => $courseid], '*', MUST_EXIST);
        $quiz = quiz_settings::create($copy->id)->get_quiz();
        $this->assertEquals([40, 0], [$quiz->casesplit, $quiz->casewatermark]);
        $rule = page_rules::of_quiz($copy->id)[4];
        $this->assertEquals([90, 1, 1], [$rule->timelimit, $rule->lockonleave, $rule->keepexhibit]);
        $this->assertNotEquals($this->slots[4], $rule->slotid);
        $row = $DB->get_record('quizaccess_case_evidence', ['quizid' => $copy->id], '*', MUST_EXIST);
        $this->assertSame(2, (int) $DB->get_field('quiz_slots', 'slot', ['id' => $row->slotid, 'quizid' => $copy->id]));
        $this->assertSame(1, (int) $DB->get_field('quiz_slots', 'slot', ['id' => $row->exhibitslotid, 'quizid' => $copy->id]));
        $new = $DB->get_record('quiz_attempts', ['quiz' => $copy->id], '*', MUST_EXIST);
        $page = ['attemptid' => $new->id, 'slot' => 4];
        $this->assertSame(5000, (int) $DB->get_field('quizaccess_case_progress', 'timestarted', $page));
        $this->assertSame(2, $DB->count_records('quizaccess_case_dwell', ['attemptid' => $new->id]));
        $question = \mod_quiz\quiz_attempt::create($new->id)->get_question_attempt(1);
        $this->assertSame('Note & more', $question->get_last_qt_var('scratchpad'));
        $this->assertSame(['chart', 'labs', 'secret'], array_keys($question->get_question()->tabs));
    }

    /**
     * A copy of the activity has the rules, but no attempts.
     */
    public function test_duplicate(): void {
        global $DB;
        $this->make_quiz();
        $this->rule(1, 60);
        $this->attempt();
        $this->setAdminUser();
        $cm = get_fast_modinfo($this->course)->get_cm($this->quiz->cmid);
        $actions = new \core_courseformat\local\cmactions(get_course($this->course->id));
        $cm = method_exists($actions, 'duplicate') ? $actions->duplicate($cm->id) : duplicate_module($this->course, $cm);
        $this->assertEquals(60, page_rules::of_quiz($cm->instance)[1]->timelimit);
        $this->assertFalse($DB->record_exists('quiz_attempts', ['quiz' => $cm->instance]));
        $this->assertNotNull(\quizaccess_case::make(quiz_settings::create($cm->instance), time(), false));
    }

    /**
     * A second row for the same page in an edited backup does not stop the restore. The first one counts.
     */
    public function test_edited_backup(): void {
        global $DB;
        $this->make_quiz();
        $this->rule(1, 90);
        evidence::save($this->quiz->id, 2, 1, [['t' => 'chart', 'p' => 0, 's' => 1, 'e' => 9]]);
        $attempt = $this->attempt();
        local\guard::enter($attempt, 0, 5000);
        $courseid = $this->copy_course(static function (string $xml): string {
            foreach (['pagerules', 'evidence', 'progress'] as $table) {
                $pattern = "~<quizaccess_case_$table\\b.*?</quizaccess_case_$table>~s";
                $xml = preg_replace_callback($pattern, static fn(array $match): string => $match[0] . str_replace(
                    ['<timelimit>90<', '<timestarted>5000<'],
                    ['<timelimit>5<', '<timestarted>9999<'],
                    $match[0]
                ), $xml, -1, $count);
                self::assertSame(1, $count, $table);
            }
            return $xml;
        });
        $copy = $DB->get_field('quiz', 'id', ['course' => $courseid], MUST_EXIST);
        $this->assertEquals(90, page_rules::of_quiz($copy)[1]->timelimit);
        $this->assertSame(1, $DB->count_records('quizaccess_case_evidence', ['quizid' => $copy]));
        $new = $DB->get_field('quiz_attempts', 'id', ['quiz' => $copy], MUST_EXIST);
        $this->assertEquals(5000, $DB->get_field('quizaccess_case_progress', 'timestarted', ['attemptid' => $new]));
    }

    /**
     * Pictures go along when a quiz is duplicated, and learners can load them in the copy.
     */
    public function test_duplicate_with_files(): void {
        global $DB, $USER;
        $this->make_quiz();
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draft,
            'filepath' => '/',
            'filename' => 'ECG day 1 & 2.svg',
        ], '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $DB->get_field('question_categories', 'MAX(id)', [
            'contextid' => \context_module::instance($this->quiz->cmid)->id,
        ]);
        $tab = ['tabkey' => 'ecg1', 'title' => 'ECG', 'contenttype' => 'media', 'files' => ['ECG day 1 & 2.svg']];
        $question = $generator->create_question('exhibit', 'plain', [
            'category' => $category,
            'files' => $draft,
            'tabsdata' => json_encode([$tab]),
        ]);
        quiz_add_quiz_question($question->id, $this->quiz, 1, 0);
        $cm = get_fast_modinfo($this->course)->get_cm($this->quiz->cmid);
        $actions = new \core_courseformat\local\cmactions(get_course($this->course->id));
        $cm = method_exists($actions, 'duplicate') ? $actions->duplicate($cm->id) : duplicate_module($this->course, $cm);
        $this->setUser($this->student);
        $attempt = $this->getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt($cm->instance, $this->student->id);
        $attempt = \mod_quiz\quiz_attempt::create($attempt->id);
        $slots = array_filter($attempt->get_slots(), static fn($slot): bool => $attempt->get_question_name($slot) === 'Lease');
        $slot = (int) reset($slots);
        $copy = $attempt->get_question_attempt($slot)->get_question();
        $this->assertSame('ecg1', array_key_first($copy->tabs));
        $files = get_file_storage()->get_area_files($copy->contextid, 'qtype_exhibit', 'files', $copy->id, 'id', false);
        $this->assertCount(1, $files);
        $args = [$copy->id, reset($files)->get_filename()];
        $this->assertTrue($attempt->check_file_access($slot, false, $copy->contextid, 'qtype_exhibit', 'files', $args, false));
    }
}
