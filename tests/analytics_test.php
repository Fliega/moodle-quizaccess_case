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

use context_module;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quizaccess_case\external\save_evidence;
use quizaccess_case\local\evidence;
use quizaccess_case\report\case_analytics;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/case_testcase.php');

/**
 * Tests of reading times, the report and evidence.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \quizaccess_case\local\telemetry
 * @covers \quizaccess_case\report\case_analytics
 * @covers \quizaccess_case\output\report
 * @covers \quizaccess_case\local\evidence
 * @covers \quizaccess_case\external\save_evidence
 * @covers \quizaccess_case\event\exhibit_tab_viewed
 * @covers \quizaccess_case\task\cleanup
 */
final class analytics_test extends case_testcase {
    /**
     * Hands in an attempt with times and marks.
     *
     * @param int $number
     * @param int $right Number of right answers
     * @param int $reading Seconds on the first tab
     * @param int $active Seconds on the first question
     * @param array $marks
     * @return quiz_attempt
     */
    private function learner(int $number, int $right, int $reading, int $active, array $marks = []): quiz_attempt {
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['lastname' => "N$number & Co"]);
        $times = ['tabs' => ['chart' => $reading], 'visits' => ['chart' => 2], 'active' => [2 => $active], 'first' => [2 => 30]];
        $data = [1 => ['seen' => 1, 'dwell' => json_encode($times), 'highlights' => json_encode($marks)]];
        foreach ([2, 3, 4, 5] as $index => $slot) {
            $data[$slot] = ['answer' => (int) ($index < $right)];
        }
        return $this->finish($this->attempt($user), $data);
    }

    /**
     * Times are stored once the attempt is handed in, with one event for each tab.
     */
    public function test_collect(): void {
        global $DB;
        $this->make_quiz();
        $sink = $this->redirectEvents();
        $user = $this->attempt();
        $sink->close();
        $times = [
            'tabs' => ['chart' => 40, 'other' => 7],
            'visits' => ['chart' => 3],
            'active' => ['2' => 12, '99' => 5],
            'first' => ['2' => 9],
        ];
        $attempt = $this->finish($user, [1 => ['seen' => 1, 'dwell' => json_encode($times)], 2 => ['answer' => 1]]);
        $fields = 'slot, tabkey, seconds, visits, firstanswer';
        $rows = $DB->get_records('quizaccess_case_dwell', ['attemptid' => $attempt->get_attemptid()], 'slot', $fields);
        $this->assertSame([1, 2], array_keys($rows));
        $this->assertEquals(['chart', 40, 3], [$rows[1]->tabkey, $rows[1]->seconds, $rows[1]->visits]);
        $this->assertEquals([12, 9], [$rows[2]->seconds, $rows[2]->firstanswer]);
        quiz_delete_attempt($attempt->get_attempt(), $attempt->get_quiz());
        $this->assertSame(0, $DB->count_records('quizaccess_case_dwell'));
    }

    /**
     * Nothing is stored when the quiz does not measure.
     */
    public function test_no_telemetry(): void {
        global $DB;
        $this->make_quiz(['caseenabled' => 1, 'casetelemetry' => 0]);
        $this->learner(1, 1, 40, 10);
        $this->assertSame(0, $DB->count_records('quizaccess_case_dwell'));
    }

    /**
     * Medians, quarters and the heatmap.
     */
    public function test_report(): void {
        global $PAGE;
        $this->make_quiz();
        for ($i = 0; $i < 8; $i++) {
            // The two best learners have marked the first characters, one of them twice.
            $marks = $i < 2 ? [
                ['t' => 'chart', 'p' => 0, 's' => 0, 'e' => 10, 'k' => 'y'],
                ['t' => 'chart', 'p' => 0, 's' => 5, 'e' => 12, 'k' => 'g'],
            ] : [];
            $this->learner($i, $i < 2 ? 4 : ($i < 6 ? 2 : 0), $i < 2 ? 100 : 60, 50, $marks);
        }
        $this->setAdminUser();
        $quizobj = quiz_settings::create($this->quiz->id);
        $analytics = new case_analytics($quizobj, 1);
        $this->assertSame(8, $analytics->count());
        $tab = $analytics->tabs()[0];
        $this->assertSame([60, 100, 60, 8], [$tab['median'], $tab['top'], $tab['bottom'], $tab['readers']]);
        $this->assertSame(0, $analytics->tabs()[1]['readers']);
        $this->assertSame(50, $analytics->questions()[0]['median']);
        $this->assertSame(['chart/0' => [['s' => 0, 'e' => 12, 'share' => 25]]], $analytics->heatmap('all'));
        $this->assertSame(100, $analytics->heatmap('top')['chart/0'][0]['share']);
        $this->assertSame([], $analytics->heatmap('bottom'));
        $PAGE->set_url('/mod/quiz/accessrule/case/report.php');
        $report = new output\report($quizobj, $analytics, 'all', $PAGE->url);
        $html = $PAGE->get_renderer('core')->render($report);
        $this->assertStringContainsString('1:00', $html);
        $this->assertStringContainsString('years old', $html);
    }

    /**
     * Quick right answers are pointed out. Quick wrong ones are not.
     */
    public function test_unusual(): void {
        global $DB, $PAGE;
        $this->make_quiz();
        for ($i = 0; $i < 8; $i++) {
            $this->learner($i, 2, 60, 50);
        }
        $quick = $this->learner(8, 4, 60, 2);
        $this->learner(9, 0, 60, 2);
        $rows = (new case_analytics(quiz_settings::create($this->quiz->id), 1))->unusual();
        $this->assertCount(1, $rows);
        $this->assertSame((int) $quick->get_attemptid(), $rows[0]['attemptid']);
        $this->assertSame(1, $rows[0]['quick']);
        // Without the right to see names there is a number, without the right to see results there is nothing.
        $quizobj = quiz_settings::create($this->quiz->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $unusual = function () use ($quizobj, $PAGE): array {
            $report = new output\report($quizobj, new case_analytics($quizobj, 1), 'all', new \moodle_url('/'));
            return $report->export_for_template($PAGE->get_renderer('core'))['unusual'];
        };
        $this->assertSame(fullname($DB->get_record('user', ['id' => $quick->get_userid()])), $unusual()[0]['name']);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('quiz/grading:viewstudentnames', CAP_PROHIBIT, $role, $quizobj->get_context()->id, true);
        $this->assertSame(['Attempt ' . $quick->get_attemptid(), ''], [$unusual()[0]['name'], $unusual()[0]['url']]);
        assign_capability('mod/quiz:viewreports', CAP_PROHIBIT, $role, $quizobj->get_context()->id, true);
        $this->assertSame([], $unusual());
    }

    /**
     * With separate groups a teacher sees the own groups, and nobody without a group.
     */
    public function test_groups(): void {
        $this->make_quiz();
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $first = $this->learner(1, 1, 40, 10);
        $this->learner(2, 1, 40, 10);
        $quizobj = quiz_settings::create($this->quiz->id);
        $this->assertSame(0, (new case_analytics($quizobj, 1, 0, $teacher->id))->count());
        $group = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($group, $teacher);
        groups_add_member($group, $first->get_userid());
        $this->assertSame(1, (new case_analytics($quizobj, 1, 0, $teacher->id))->count());
        $this->assertSame(1, (new case_analytics($quizobj, 1, $group->id))->count());
        $this->assertSame(2, (new case_analytics($quizobj, 1))->count());
    }

    /**
     * Files are handed out only for exhibits of the quiz.
     */
    public function test_shows(): void {
        $this->make_quiz();
        $attempt = $this->attempt();
        $id = (int) $attempt->get_question_attempt(1)->get_question_id();
        $this->assertTrue(case_analytics::shows($this->quiz->id, $id));
        $this->assertFalse(case_analytics::shows($this->quiz->id, $id + 100));
        $this->assertFalse(case_analytics::shows($this->quiz->id + 1, $id));
    }

    /**
     * Learners get evidence only when they may see the right answer.
     */
    public function test_evidence_for_learners(): void {
        global $DB;
        $this->make_quiz();
        $this->setAdminUser();
        $ranges = '[{"t":"chart","p":0,"s":4,"e":11}]';
        $this->assertSame(['count' => 1], save_evidence::execute($this->quiz->cmid, 2, 1, $ranges));
        $attempt = $this->finish($this->attempt(), [2 => ['answer' => 1]]);
        $shown = evidence::for_review($attempt, [1, 2, 3], [1]);
        $this->assertFalse($shown['edit']);
        $this->assertSame([['slot' => 2, 'exhibit' => 1, 'ranges' => json_decode($ranges, true)]], $shown['items']);
        $DB->set_field('quiz', 'reviewrightanswer', 0, ['id' => $this->quiz->id]);
        $this->assertSame([], evidence::for_review($this->reload($attempt), [1, 2, 3], [1])['items']);
        $this->setAdminUser();
        $this->assertCount(2, evidence::for_review($this->reload($attempt), [1, 2, 3], [1])['items']);
        save_evidence::execute($this->quiz->cmid, 2, 1, '[]');
        $this->assertSame(0, $DB->count_records('quizaccess_case_evidence'));
    }

    /**
     * Only people who manage the quiz can set evidence.
     */
    public function test_evidence_rights(): void {
        $this->make_quiz();
        $this->setUser($this->student);
        $this->expectException(\required_capability_exception::class);
        save_evidence::execute($this->quiz->cmid, 2, 1, '[]');
    }

    /**
     * Evidence from a browser is checked like marks.
     */
    public function test_evidence_clean(): void {
        $this->assertSame([], evidence::clean('{"a":1}'));
        $this->assertSame([], evidence::clean('[{"t":"<b>","p":0,"s":1,"e":2}]'));
        $many = array_fill(0, 50, ['t' => 'chart', 'p' => 0, 's' => 1, 'e' => 2]);
        $this->assertCount(evidence::MAX_RANGES, evidence::clean(json_encode($many)));
    }

    /**
     * The task removes rows whose attempt or question is gone.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->make_quiz();
        $attempt = $this->learner(1, 1, 40, 10);
        $this->rule(4, 60);
        $before = $DB->count_records('quizaccess_case_dwell');
        $DB->insert_record('quizaccess_case_dwell', ['attemptid' => 999999, 'slot' => 1, 'seconds' => 1, 'visits' => 1]);
        $DB->insert_record('quizaccess_case_pagerules', ['quizid' => $this->quiz->id, 'slotid' => 999999, 'timelimit' => 5]);
        $DB->insert_record('quizaccess_case_progress', ['attemptid' => 999999, 'slot' => 1]);
        (new task\cleanup())->execute();
        $this->assertSame($before, $DB->count_records('quizaccess_case_dwell'));
        $this->assertSame(1, $DB->count_records('quizaccess_case_pagerules'));
        $this->assertSame(0, $DB->count_records('quizaccess_case_progress', ['attemptid' => 999999]));
        $this->assertGreaterThan(0, $attempt->get_attemptid());
    }

    /**
     * Groups that separate nobody: only for messages, or outside of the grouping of the quiz.
     */
    public function test_groups_that_do_not_count(): void {
        global $DB;
        $this->make_quiz();
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_and_enrol($this->course, 'teacher');
        $ann = $this->learner(1, 1, 40, 10);
        $count = fn(): int => (new case_analytics(quiz_settings::create($this->quiz->id), 1, 0, (int) $teacher->id))->count();
        $chat = $generator->create_group(['courseid' => $this->course->id, 'participation' => 0]);
        groups_add_member($chat, $teacher);
        groups_add_member($chat, $ann->get_userid());
        $this->assertSame(0, $count(), 'A group for messages opens nothing.');
        $ward = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($ward, $teacher);
        groups_add_member($ward, $ann->get_userid());
        $this->assertSame(1, $count());
        $grouping = $generator->create_grouping(['courseid' => $this->course->id]);
        $DB->set_field('course_modules', 'groupingid', $grouping->id, ['id' => $this->quiz->cmid]);
        rebuild_course_cache($this->course->id, true);
        $this->assertSame(0, $count(), 'The quiz works with other groups.');
        groups_assign_grouping($grouping->id, $ward->id);
        $this->assertSame(1, $count());
    }

    /**
     * A group in another course says nothing about this one.
     */
    public function test_group_of_another_course(): void {
        $this->make_quiz();
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_and_enrol($this->course, 'teacher');
        $ann = $this->learner(1, 1, 40, 10);
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);
        foreach ([$teacher->id, $ann->get_userid()] as $id) {
            $generator->enrol_user($id, $course->id);
            groups_add_member($group, $id);
        }
        $this->assertSame(0, (new case_analytics(quiz_settings::create($this->quiz->id), 1, 0, (int) $teacher->id))->count());
    }

    /**
     * Names with signs are complete in the report.
     */
    public function test_signs_in_the_report(): void {
        global $DB, $PAGE;
        $this->make_quiz();
        $DB->set_field('qtype_exhibit_tabs', 'title', 'Na<135 & p<0.05', ['tabkey' => 'chart']);
        \question_bank::notify_question_edited($DB->get_field('question', 'id', ['qtype' => 'exhibit']));
        $this->learner(1, 1, 40, 10);
        $this->setAdminUser();
        $quizobj = quiz_settings::create($this->quiz->id);
        $analytics = new case_analytics($quizobj, 1);
        $this->assertSame('Na<135 & p<0.05', $analytics->tabs()[0]['name']);
        $PAGE->set_url('/mod/quiz/accessrule/case/report.php');
        $html = $PAGE->get_renderer('core')->render(new output\report($quizobj, $analytics, 'all', $PAGE->url));
        $this->assertSame(2, substr_count($html, 'Na&lt;135 &amp; p&lt;0.05'));
    }

    /**
     * Slots that cannot carry evidence: they do not exist, or question and exhibit are mixed up.
     *
     * @return array
     */
    public static function wrong_slots_provider(): array {
        return [
            'the question as exhibit' => [2, 3],
            'the exhibit as question' => [1, 1],
            'mixed up' => [1, 2],
            'no such question' => [99, 1],
            'no such exhibit' => [2, 99],
        ];
    }

    /**
     * Such evidence is refused with a sentence for people, not with the name of a table.
     *
     * @dataProvider wrong_slots_provider
     * @param int $slot
     * @param int $exhibit
     */
    public function test_evidence_on_wrong_slots(int $slot, int $exhibit): void {
        global $DB;
        $this->make_quiz();
        $this->setAdminUser();
        try {
            save_evidence::execute($this->quiz->cmid, $slot, $exhibit, '[{"t":"chart","p":0,"s":4,"e":11}]');
            $this->fail('It was saved.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('error_evidence', $exception->errorcode);
        }
        $this->assertSame(0, $DB->count_records('quizaccess_case_evidence'));
    }

    /**
     * Evidence of one quiz cannot be changed with the number of another one, and a non-editing teacher changes nothing.
     */
    public function test_evidence_of_another_quiz(): void {
        global $DB;
        $this->make_quiz();
        $this->setAdminUser();
        save_evidence::execute($this->quiz->cmid, 2, 1, '[{"t":"chart","p":0,"s":4,"e":11}]');
        $first = $this->quiz;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $mine = $generator->create_module('quiz', ['course' => $course->id]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->enrol_user($teacher->id, $this->course->id, 'teacher');
        $this->setUser($teacher);
        $refusals = [$mine->cmid => \moodle_exception::class, $first->cmid => \required_capability_exception::class];
        foreach ($refusals as $cmid => $class) {
            try {
                save_evidence::execute($cmid, 2, 1, '[]');
                $this->fail('It was accepted.');
            } catch (\moodle_exception $exception) {
                $this->assertInstanceOf($class, $exception);
            }
        }
        $this->assertSame(1, $DB->count_records('quizaccess_case_evidence', ['quizid' => $first->id]));
    }
}
