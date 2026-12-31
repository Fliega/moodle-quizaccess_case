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
use mod_quiz\quiz_settings;
use quizaccess_case;
use quizaccess_case\external\save_page;
use quizaccess_case\local\guard;
use quizaccess_case\local\page_rules;
use quizaccess_case\local\page_values;
use quizaccess_case\local\progress;
use quizaccess_case\local\settings_store;
use quizaccess_case\local\workspace;
use quizaccess_case\output\pages;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/case_testcase.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/case/rule.php');

/**
 * Tests of the rule itself, its settings and the page with the rules.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \quizaccess_case
 * @covers \quizaccess_case\local\settings_store
 * @covers \quizaccess_case\local\workspace
 * @covers \quizaccess_case\local\page_values
 * @covers \quizaccess_case\external\save_page
 * @covers \quizaccess_case\output\pages
 * @covers \quizaccess_case\hook_callbacks
 */
final class rule_test extends case_testcase {
    /**
     * Ends what a test has changed outside of the database.
     */
    protected function tearDown(): void {
        guard::phpunit_set_service(null);
        parent::tearDown();
    }

    /**
     * The rule for the quiz of a test.
     *
     * @return quizaccess_case|null
     */
    private function make_rule(): ?quizaccess_case {
        return quizaccess_case::make(quiz_settings::create($this->quiz->id), time(), false);
    }

    /**
     * The rule takes part only where it is needed.
     */
    public function test_make(): void {
        $this->make_quiz();
        $this->assertNotNull($this->make_rule());
        settings_store::save((int) $this->quiz->id, ['enabled' => 0, 'split' => 50]);
        $this->assertNull($this->make_rule());
        settings_store::save((int) $this->quiz->id, ['enabled' => 1, 'split' => 50]);
        set_config('enabled', 0, 'quizaccess_case');
        $this->assertNull($this->make_rule());
        set_config('enabled', 1, 'quizaccess_case');
        $this->make_quiz([], false);
        $this->assertNull($this->make_rule());
        $this->rule(1, 60);
        $this->assertNotNull($this->make_rule());
    }

    /**
     * Settings are saved with limits, loaded with the quiz and deleted with it.
     */
    public function test_settings(): void {
        global $DB;
        $this->make_quiz(['caseenabled' => 1, 'casesplit' => 95, 'casetelemetry' => 0, 'caseevidence' => 1, 'casewatermark' => 0]);
        $quiz = quiz_settings::create($this->quiz->id)->get_quiz();
        $this->assertEquals(
            [1, 70, 0, 1, 0],
            [$quiz->caseenabled, $quiz->casesplit, $quiz->casetelemetry, $quiz->caseevidence, $quiz->casewatermark]
        );
        $this->rule(1, 60);
        $attempt = $this->attempt();
        local\progress::note((int) $attempt->get_attemptid(), 1, 'timestarted', 5);
        $actions = new \core_courseformat\local\cmactions(get_course($this->course->id));
        if (method_exists($actions, 'delete')) {
            $actions->delete($this->quiz->cmid);
        } else {
            course_delete_module($this->quiz->cmid);
        }
        foreach (['settings', 'pagerules', 'progress', 'dwell', 'evidence'] as $table) {
            $this->assertSame(0, $DB->count_records("quizaccess_case_$table"), $table);
        }
    }

    /**
     * A quiz can turn the watermark off for all of its exhibits.
     */
    public function test_watermark(): void {
        $this->make_quiz();
        $usage = (int) $this->attempt()->get_uniqueid();
        $this->assertTrue(settings_store::watermark($usage));
        settings_store::save((int) $this->quiz->id, ['enabled' => 1, 'split' => 50, 'watermark' => 0]);
        $this->assertFalse(settings_store::watermark($usage));
        $context = context_module::instance($this->quiz->cmid);
        $this->assertFalse(\qtype_exhibit\output\watermark::needed($context, $usage));
        settings_store::save((int) $this->quiz->id, ['enabled' => 1, 'split' => 50, 'watermark' => 1]);
        $this->assertTrue(\qtype_exhibit\output\watermark::needed($context, $usage));
        $this->assertTrue(settings_store::watermark(0));
    }

    /**
     * Learners are told what happens, and see no links for teachers.
     */
    public function test_description(): void {
        $this->make_quiz();
        $this->rule(1, 60, true);
        $this->setUser($this->student);
        $text = implode(' ', $this->make_rule()->description());
        foreach (['description_time', 'description_lock', 'description_telemetry'] as $key) {
            $this->assertStringContainsString(get_string($key, 'quizaccess_case'), $text);
        }
        $this->assertStringNotContainsString('report.php', $text);
        $this->assertStringNotContainsString('pages.php', $text);
        $this->setAdminUser();
        $this->assertStringContainsString('report.php', implode(' ', $this->make_rule()->description()));
    }

    /**
     * The page shows every page of the quiz with its rule, and offers to keep an exhibit only where one came before.
     */
    public function test_pages(): void {
        global $PAGE;
        $this->make_quiz();
        $this->rule(4, 90, false, true);
        $data = (new pages(quiz_settings::create($this->quiz->id)))->export_for_template($PAGE->get_renderer('core'));
        $this->assertCount(3, $data['pages']);
        $this->assertSame([false, true, true], array_column($data['pages'], 'cankeep'));
        $this->assertEquals(1.5, $data['pages'][1]['minutes']);
        $this->assertTrue($data['pages'][1]['keep']);
        $this->assertSame('Case A & B', $data['pages'][1]['keepname']);
        $this->assertTrue($data['extratime']);
    }

    /**
     * Rules are saved for a page, replaced and removed.
     */
    public function test_save_page(): void {
        $this->make_quiz();
        save_page::execute($this->quiz->cmid, 1, 120, true, false);
        $this->assertEquals([1 => 120], array_column(page_rules::of_quiz($this->quiz->id), 'timelimit', 'slot'));
        save_page::execute($this->quiz->cmid, 1, 0, false, false);
        $this->assertSame([], page_rules::of_quiz($this->quiz->id));
        $this->expectException(\moodle_exception::class);
        save_page::execute($this->quiz->cmid, 9, 120, true, false);
    }

    /**
     * Learners and teachers without the right to edit cannot change rules.
     */
    public function test_save_page_rights(): void {
        $this->make_quiz();
        foreach (['student', 'teacher'] as $role) {
            $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, $role));
            try {
                save_page::execute($this->quiz->cmid, 1, 120, true, false);
                $this->fail($role);
            } catch (\required_capability_exception $exception) {
                $this->assertSame([], page_rules::of_quiz($this->quiz->id));
            }
        }
    }

    /**
     * Pages with names in braces, and what comes out.
     *
     * @return array
     */
    public static function fill_provider(): array {
        return [
            'text' => ['<p>Na {{na}}</p>', '<p>Na 118</p>'],
            'spaces' => ['<p>{{ na }}</p>', '<p>118</p>'],
            'escaped' => ['<p>{{drug}}</p>', '<p>&lt;b&gt;A&lt;/b&gt; &amp; B</p>'],
            'unknown name' => ['<p>{{other}}</p>', '<p>{{other}}</p>'],
            'answer of a learner' => ['<textarea name="a">{{na}}</textarea>', '<textarea name="a">{{na}}</textarea>'],
            'attribute' => ['<input value="{{na}}">', '<input value="{{na}}">'],
            'script' => ['<script>x="{{na}}"</script>', '<script>x="{{na}}"</script>'],
        ];
    }

    /**
     * Values go into texts only.
     *
     * @dataProvider fill_provider
     * @param string $html
     * @param string $expected
     */
    public function test_fill(string $html, string $expected): void {
        $this->assertSame($expected, page_values::fill($html, ['na' => '118', 'drug' => '<b>A</b> & B']));
    }

    /**
     * On other pages of the site the hook does nothing.
     */
    public function test_hook_elsewhere(): void {
        global $DB;
        $reads = $DB->perf_get_reads();
        hook_callbacks::after_config(new \core\hook\after_config());
        $this->assertSame($reads, $DB->perf_get_reads());
    }

    /**
     * The service that saves answers does not ask whether access is allowed. The check before an attempt stops it.
     */
    public function test_service_that_saves_answers(): void {
        guard::phpunit_set_service(true);
        $this->make_quiz();
        $attempt = $this->attempt();
        $id = (int) $attempt->get_attemptid();
        $data = [
            ['name' => 'slots', 'value' => '2'],
            ['name' => $attempt->get_question_attempt(2)->get_control_field_name('sequencecheck'), 'value' => '1'],
            ['name' => $attempt->get_question_attempt(2)->get_qt_field_name('answer'), 'value' => '1'],
        ];
        $answers = fn(): string => (string) $this->reload($attempt)->get_question_attempt(2)->get_last_qt_var('answer', '');
        \mod_quiz_external::process_attempt($id, $data);
        $this->assertSame('1', $answers(), 'Without page rules the service works.');
        $this->rule(1, 60);
        $data[1]['value'] = '2';
        $data[2]['value'] = '0';
        try {
            \mod_quiz_external::process_attempt($id, $data);
            $this->fail('The service has saved an answer.');
        } catch (\moodle_exception $exception) {
            $this->assertSame(get_string('browseronly', 'quizaccess_case'), $exception->errorcode);
            $this->assertSame('1', $answers());
        }
    }

    /**
     * Quizzes with a fixed order of pages: "Next" opens the page and starts its clock, jumping ahead starts nothing.
     */
    public function test_sequential(): void {
        global $PAGE;
        $this->make_quiz(['navmethod' => 'sequential']);
        $this->rule(1, 0, true);
        $this->rule(4, 60);
        $attempt = $this->attempt();
        $id = (int) $attempt->get_attemptid();
        $open = function (int $page) use ($id): void {
            global $PAGE;
            $PAGE = new \moodle_page();
            $PAGE->set_url('/mod/quiz/attempt.php', ['attempt' => $id, 'page' => $page]);
            $PAGE->set_pagetype('mod-quiz-attempt');
            $_GET = ['attempt' => $id, 'page' => $page];
            unset($GLOBALS['attemptobj']);
            workspace::setup($PAGE, quiz_settings::create($this->quiz->id));
        };
        $open(2);
        $this->assertSame([], progress::of_attempt($id), 'The third page cannot be opened yet.');
        $open(0);
        $open(1);
        $rows = progress::of_attempt($id);
        $this->assertGreaterThan(0, $rows[4]->timestarted);
        $this->assertGreaterThan(0, $rows[1]->timeclosed);
        $_GET = [];
    }

    /**
     * While learners work, a rule can be relaxed but not added or tightened: they would lose answers.
     */
    public function test_running_quiz(): void {
        $this->make_quiz();
        $this->rule(1, 60);
        $this->attempt();
        $this->setAdminUser();
        $save = fn(int $page, int $limit, bool $lock): array => save_page::execute($this->quiz->cmid, $page, $limit, $lock, false);
        $this->assertTrue($save(1, 90, false)['saved']);
        $this->assertTrue($save(1, 0, false)['saved']);
        foreach ([[1, 90, false], [2, 0, true]] as $change) {
            try {
                $save(...$change);
                $this->fail('The rule was tightened.');
            } catch (\moodle_exception $exception) {
                $this->assertSame('error_running', $exception->errorcode);
            }
        }
    }
}
