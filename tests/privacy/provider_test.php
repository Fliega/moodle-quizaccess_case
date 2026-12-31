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

namespace quizaccess_case\privacy;

use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_quiz\quiz_settings;
use quizaccess_case\case_testcase;
use quizaccess_case\local\evidence;
use quizaccess_case\local\progress;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../case_testcase.php');

/**
 * Tests of export and deletion of personal data.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \quizaccess_case\privacy\provider
 */
final class provider_test extends case_testcase {
    /**
     * Data of two learners and a teacher.
     *
     * @return array Quiz settings, second learner, teacher
     */
    private function data(): array {
        global $DB;
        $this->make_quiz();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($teacher);
        evidence::save($this->quiz->id, 2, 1, [['t' => 'chart', 'p' => 0, 's' => 1, 'e' => 2]]);
        foreach ([$this->student, $other] as $user) {
            $id = (int) $this->attempt($user)->get_attemptid();
            progress::note($id, 1, 'timestarted', 1000);
            $row = ['attemptid' => $id, 'slot' => 1, 'tabkey' => 'chart', 'seconds' => 7, 'visits' => 1];
            $DB->insert_record('quizaccess_case_dwell', $row);
        }
        return [quiz_settings::create($this->quiz->id), $other, $teacher];
    }

    /**
     * A learner gets the own times, a teacher the own evidence.
     */
    public function test_export(): void {
        global $DB;
        [$quizobj, , $teacher] = $this->data();
        $attempt = $DB->get_record('quiz_attempts', ['quiz' => $this->quiz->id, 'userid' => $this->student->id]);
        $notes = str_repeat('Long note. ', 100);
        $this->setUser($this->student);
        \mod_quiz\quiz_attempt::create($attempt->id)
            ->process_submitted_actions(time(), false, [1 => ['seen' => 1, 'scratchpad' => $notes]]);
        $data = provider::export_quizaccess_user_data($quizobj, $this->student);
        $this->assertCount(1, $data->pages);
        $this->assertEquals(7, $data->reading[0]->seconds);
        $this->assertSame($notes, $data->exhibits[0]->notes);
        $context = context_module::instance($this->quiz->cmid);
        $path = [get_string('pluginname', 'quizaccess_case'), get_string('evidence', 'quizaccess_case')];
        provider::export_user_data(new approved_contextlist($this->student, 'quizaccess_case', [$context->id]));
        $this->assertFalse(writer::with_context($context)->has_any_data());
        provider::export_user_data(new approved_contextlist($teacher, 'quizaccess_case', [$context->id]));
        $this->assertCount(1, writer::with_context($context)->get_data($path)->evidence);
    }

    /**
     * Deleting one person leaves the others alone.
     */
    public function test_delete(): void {
        global $DB;
        [$quizobj, $other, $teacher] = $this->data();
        provider::delete_quizaccess_data_for_user($quizobj, $this->student);
        $this->assertSame(1, $DB->count_records('quizaccess_case_progress'));
        $this->assertSame(1, $DB->count_records('quizaccess_case_dwell'));
        $context = context_module::instance($this->quiz->cmid);
        provider::delete_quizaccess_data_for_users(new approved_userlist($context, 'quizaccess_case', [$other->id, $teacher->id]));
        $this->assertSame(0, $DB->count_records('quizaccess_case_dwell'));
        $this->assertSame(1, $DB->count_records('quizaccess_case_evidence', ['usermodified' => 0]));
    }

    /**
     * Deleting everybody.
     */
    public function test_delete_all(): void {
        global $DB;
        [$quizobj] = $this->data();
        provider::delete_quizaccess_data_for_all_users_in_context($quizobj);
        $this->assertSame(0, $DB->count_records('quizaccess_case_progress') + $DB->count_records('quizaccess_case_dwell'));
    }

    /**
     * Notes that only the autosave has stored are newer than the saved ones, so they are in the export.
     */
    public function test_export_of_autosaved_notes(): void {
        $this->make_quiz();
        $attempt = $this->attempt();
        foreach (['One', 'Two'] as $text) {
            $attempt->process_submitted_actions(time(), false, [1 => ['seen' => 1, 'scratchpad' => $text, 'highlights' => '[]']]);
            $attempt = $this->reload($attempt);
        }
        $marks = '[{"t":"chart","p":0,"s":4,"e":11,"k":"y"}]';
        $usage = $attempt->get_question_usage();
        $usage->process_all_autosaves(time(), $usage->prepare_simulated_post_data([
            1 => ['seen' => 1, 'scratchpad' => 'Three', 'highlights' => $marks],
        ]));
        \question_engine::save_questions_usage_by_activity($usage);
        $data = provider::export_quizaccess_user_data(quiz_settings::create($this->quiz->id), $this->student);
        $this->assertSame(['Three', $marks], [$data->exhibits[0]->notes, $data->exhibits[0]->highlights]);
    }

    /**
     * A teacher who has only linked a passage is found and forgotten when they ask for it. The passage stays.
     */
    public function test_teacher_without_attempt(): void {
        global $DB;
        [, , $teacher] = $this->data();
        $context = context_module::instance($this->quiz->cmid);
        $this->assertEquals([$context->id], provider::get_contexts_for_userid($teacher->id)->get_contextids());
        $this->assertSame([], provider::get_contexts_for_userid($this->student->id)->get_contextids());
        $list = new userlist($context, 'quizaccess_case');
        provider::get_users_in_context($list);
        $this->assertEquals([$teacher->id], $list->get_userids());
        $all = (new \core_privacy\manager())->get_contexts_for_userid($teacher->id);
        $this->assertNotNull($all->get_contextlist_for_component('quizaccess_case'));
        provider::delete_data_for_user(new approved_contextlist($this->student, 'quizaccess_case', [$context->id]));
        $this->assertSame(1, $DB->count_records('quizaccess_case_evidence', ['usermodified' => $teacher->id]));
        provider::delete_data_for_user(new approved_contextlist($teacher, 'quizaccess_case', [$context->id]));
        $this->assertSame(0, $DB->count_records('quizaccess_case_evidence', ['usermodified' => $teacher->id]));
        $this->assertSame(1, $DB->count_records('quizaccess_case_evidence'));
    }

    /**
     * The other ways of deletion, and a context that is no quiz.
     */
    public function test_forgetting_authors(): void {
        global $DB;
        [, $other, $teacher] = $this->data();
        $context = context_module::instance($this->quiz->cmid);
        $named = static fn(): int => $DB->count_records('quizaccess_case_evidence', ['usermodified' => $teacher->id]);
        provider::delete_data_for_all_users_in_context(\context_course::instance($this->course->id));
        provider::delete_data_for_users(new approved_userlist($context, 'quizaccess_case', [$other->id]));
        $this->assertSame(1, $named());
        provider::delete_data_for_users(new approved_userlist($context, 'quizaccess_case', [$other->id, $teacher->id]));
        $this->assertSame(0, $named());
        $DB->set_field('quizaccess_case_evidence', 'usermodified', $teacher->id, []);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $named());
    }

    /**
     * Every text of the description exists.
     */
    public function test_texts(): void {
        foreach (provider::get_metadata(new collection('quizaccess_case'))->get_collection() as $item) {
            foreach (array_merge([$item->get_summary()], $item->get_privacy_fields()) as $key) {
                $this->assertTrue(get_string_manager()->string_exists($key, 'quizaccess_case'), $key);
            }
        }
    }
}
