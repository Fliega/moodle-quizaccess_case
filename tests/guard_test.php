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

use quizaccess_case\event\page_closed;
use quizaccess_case\local\guard;
use quizaccess_case\local\page_rules;
use quizaccess_case\local\progress;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/case_testcase.php');

/**
 * Tests of time limits and locks, and of requests that try to get around them.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \quizaccess_case\local\guard
 * @covers \quizaccess_case\local\page_rules
 * @covers \quizaccess_case\local\progress
 */
final class guard_test extends case_testcase {
    /**
     * Removes the request that a test has made.
     */
    protected function tearDown(): void {
        unset($_POST['slots'], $_GET['slots']);
        parent::tearDown();
    }

    /**
     * The clock of a page starts once. Opening it again gives no new time.
     */
    public function test_time_limit(): void {
        $this->make_quiz();
        $this->rule(1, 60);
        $attempt = $this->attempt();
        $now = time();
        $this->assertSame([null, 60], guard::enter($attempt, 0, $now));
        $this->assertSame([null, 20], guard::enter($attempt, 0, $now + 40));
        $this->assertSame([1, null], guard::enter($attempt, 0, $now + 60));
        $this->assertSame([null, null], guard::enter($attempt, 1, $now + 61));
    }

    /**
     * Answers count until the end of the page and a short tolerance.
     */
    public function test_closed_slots_by_time(): void {
        $this->make_quiz();
        $this->rule(1, 60);
        set_config('grace', 10, 'quizaccess_case');
        $attempt = $this->attempt();
        $now = time();
        $this->assertSame([2, 3], guard::closed_slots($attempt, $now), 'A page that was never opened takes no answers.');
        guard::enter($attempt, 0, $now);
        $this->assertSame([], guard::closed_slots($attempt, $now + 69));
        $this->assertSame([2, 3], guard::closed_slots($attempt, $now + 70));
    }

    /**
     * A locked page closes when another one is opened, and for good.
     */
    public function test_lock(): void {
        $this->make_quiz();
        $this->rule(1, 0, true);
        $this->rule(4, 0, true);
        $attempt = $this->attempt();
        $now = time();
        guard::enter($attempt, 0, $now);
        $this->assertSame([], array_intersect([2, 3], guard::closed_slots($attempt, $now)));
        $sink = $this->redirectEvents();
        $this->assertSame([null, null], guard::enter($attempt, 1, $now + 5));
        $events = array_filter($sink->get_events(), static fn($event): bool => $event instanceof page_closed);
        $this->assertCount(1, $events);
        $this->assertSame(1, reset($events)->other['page']);
        $this->assertSame([2, 3], guard::closed_slots($attempt, $now + 5));
        // Going back is refused, and the attempt to do so does not close the page the learner is on.
        $this->assertSame([1, null], guard::enter($attempt, 0, $now + 6));
        $this->assertSame([2, 3], guard::closed_slots($attempt, $now + 6));
    }

    /**
     * When all pages are closed only the summary is left.
     */
    public function test_nothing_left(): void {
        $this->make_quiz();
        foreach ([1, 4, 5] as $slot) {
            $this->rule($slot, 10);
        }
        $attempt = $this->attempt();
        foreach ([0, 1, 2] as $page) {
            guard::enter($attempt, $page, 1000);
        }
        $this->assertSame([-1, null], guard::enter($attempt, 1, 1010));
    }

    /**
     * Extra time of the quiz gives the same share of extra time for a page.
     */
    public function test_extra_time(): void {
        global $DB;
        $this->make_quiz(['timelimit' => 3600]);
        $this->rule(1, 61);
        $DB->insert_record('quiz_overrides', ['quiz' => $this->quiz->id, 'userid' => $this->student->id, 'timelimit' => 5400]);
        $this->assertSame([null, 92], guard::enter($this->attempt(), 0, time()));
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->assertSame([null, 61], guard::enter($this->attempt($other), 0, time()));
    }

    /**
     * Requests that a learner can send for a page that is closed.
     *
     * @return array
     */
    public static function request_provider(): array {
        return [
            'answers of the closed page' => ['1,2,3', '1'],
            'answers of a closed and an open page' => ['2,3,4', '4'],
            'no list, which means all questions' => [null, '1,4,5'],
            'an empty list' => ['', ''],
            'the open page' => ['4', '4'],
        ];
    }

    /**
     * Answers of a closed page never reach the quiz. The exhibit stays, so that notes are not lost.
     *
     * @dataProvider request_provider
     * @param string|null $sent
     * @param string $expected
     */
    public function test_filter_request(?string $sent, string $expected): void {
        $this->make_quiz();
        $this->rule(1, 0, true);
        $attempt = $this->attempt();
        guard::enter($attempt, 0, time());
        guard::enter($attempt, 1, time());
        if ($sent !== null) {
            $_POST['slots'] = $sent;
        }
        guard::filter_request((int) $attempt->get_attemptid(), time());
        $this->assertSame($expected, $_POST['slots']);
    }

    /**
     * The list in the address of the page cannot get around the check.
     */
    public function test_filter_request_in_address(): void {
        $this->make_quiz();
        $this->rule(1, 0, true);
        $attempt = $this->attempt();
        guard::enter($attempt, 0, time());
        guard::enter($attempt, 1, time());
        $_GET['slots'] = '2,3';
        $this->assertTrue(guard::filter_request((int) $attempt->get_attemptid(), time()));
        $this->assertSame('', optional_param('slots', null, PARAM_SEQUENCE));
    }

    /**
     * A quiz without such pages, a switched off rule and the attempt of somebody else are left alone.
     */
    public function test_filter_request_elsewhere(): void {
        $this->make_quiz();
        $attempt = $this->attempt();
        $this->assertFalse(guard::filter_request((int) $attempt->get_attemptid(), time()));
        $this->assertArrayNotHasKey('slots', $_POST);
        $this->rule(1, 60);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(guard::filter_request((int) $attempt->get_attemptid(), time()));
        $this->assertArrayNotHasKey('slots', $_POST);
        $this->setUser($this->student);
        set_config('enabled', 0, 'quizaccess_case');
        $this->assertFalse(guard::filter_request((int) $attempt->get_attemptid(), time()));
        $this->assertArrayNotHasKey('slots', $_POST);
    }

    /**
     * An exhibit can be read only while its page, or a later page that shows it, is open.
     */
    public function test_readable(): void {
        $this->make_quiz();
        $this->rule(1, 60);
        $attempt = $this->attempt();
        $usage = (int) $attempt->get_uniqueid();
        $now = time();
        $this->assertFalse(guard::readable($usage, 1, $now), 'Nobody reads ahead before the clock starts.');
        guard::enter($attempt, 0, $now);
        progress::note((int) $attempt->get_attemptid(), 1, 'timeshown', $now);
        $this->assertTrue(guard::readable($usage, 1, $now + 59));
        $this->assertFalse(guard::readable($usage, 1, $now + 60));
        $this->rule(4, 0, false, true);
        $this->assertTrue(guard::readable($usage, 1, $now + 60));
    }

    /**
     * An attempt that is overdue can only be handed in, and one that Moodle made in advance has not begun.
     *
     * @dataProvider state_provider
     * @param string $state
     */
    public function test_states(string $state): void {
        global $DB;
        $this->make_quiz();
        $this->rule(1, 0, true);
        $attempt = $this->attempt();
        $id = (int) $attempt->get_attemptid();
        guard::enter($attempt, 0, time());
        progress::note($id, 1, 'timeshown', time());
        $this->assertTrue(guard::readable((int) $attempt->get_uniqueid(), 1, time()));
        $DB->set_field('quiz_attempts', 'state', $state, ['id' => $id]);
        $_POST['slots'] = '2,3,4';
        $this->assertTrue(guard::filter_request($id, time()));
        $this->assertSame('4', $_POST['slots']);
        $this->assertFalse(guard::readable((int) $attempt->get_uniqueid(), 1, time()));
    }

    /**
     * States in which no page is open although the attempt is not finished.
     *
     * @return array
     */
    public static function state_provider(): array {
        return ['overdue' => ['overdue'], 'made in advance' => ['notstarted']];
    }

    /**
     * Two rules that meet on one page after pages were joined: the stricter values count.
     */
    public function test_joined_pages(): void {
        global $DB;
        $this->make_quiz();
        $this->rule(1, 60);
        $this->rule(4, 30, true);
        $DB->set_field('quiz_slots', 'page', 1, ['id' => $this->slots[4]]);
        $rules = page_rules::of_attempt($this->attempt());
        $this->assertCount(1, $rules);
        $this->assertSame(1, $rules[0]->slot);
        $this->assertSame(30, $rules[0]->timelimit);
        $this->assertTrue((bool) $rules[0]->lockonleave);
    }

    /**
     * A time that is stored stays.
     */
    public function test_first_time_counts(): void {
        $this->make_quiz();
        $id = (int) $this->attempt()->get_attemptid();
        progress::note($id, 1, 'timeshown', 100);
        progress::note($id, 1, 'timeshown', 200);
        progress::note($id, 1, 'timestarted', 150);
        $row = progress::of_attempt($id)[1];
        $this->assertEquals([100, 150, 0], [$row->timeshown, $row->timestarted, $row->timeclosed]);
    }

    /**
     * A page that is closed for the learner is not closed for the teacher who looks at the running attempt.
     */
    public function test_teacher_reads_a_closed_page(): void {
        $this->make_quiz();
        $this->rule(1, 60);
        $attempt = $this->attempt();
        guard::enter($attempt, 0, time() - 100);
        progress::note((int) $attempt->get_attemptid(), 1, 'timeshown', time() - 100);
        $this->assertFalse(\qtype_exhibit\local\reveal::readable($attempt->get_question_attempt(1)));
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'teacher'));
        $this->assertTrue(\qtype_exhibit\local\reveal::readable($this->reload($attempt)->get_question_attempt(1)));
    }

    /**
     * The waiting time of a late tab runs from the first look at the exhibit, not from the start of the attempt.
     */
    public function test_waiting_time_starts_with_the_exhibit(): void {
        $this->make_quiz();
        $clock = $this->mock_clock_with_frozen(time());
        $attempt = $this->attempt();
        $usage = (int) $attempt->get_uniqueid();
        $clock->bump(600);
        $this->assertSame(60, \qtype_exhibit\external\open_tab::execute($usage, 1, 'labs')['wait']);
        progress::note((int) $attempt->get_attemptid(), 1, 'timeshown', $clock->time());
        $clock->bump(45);
        $this->assertSame(15, \qtype_exhibit\external\open_tab::execute($usage, 1, 'labs')['wait']);
        $clock->bump(15);
        $this->assertTrue(\qtype_exhibit\external\open_tab::execute($usage, 1, 'labs')['open']);
    }

    /**
     * On a page with a limit nothing is handed out before the page was opened, nor after its end.
     */
    public function test_tab_of_a_closed_page(): void {
        $this->make_quiz();
        $this->rule(1, 60);
        $clock = $this->mock_clock_with_frozen(time());
        $attempt = $this->attempt();
        $usage = (int) $attempt->get_uniqueid();
        $code = static function () use ($usage): string {
            try {
                return \qtype_exhibit\external\open_tab::execute($usage, 1, 'chart')['open'] ? 'open' : 'closed';
            } catch (\moodle_exception $exception) {
                return $exception->errorcode;
            }
        };
        $this->assertSame('error_noattempt', $code());
        guard::enter($attempt, 0, $clock->time());
        progress::note((int) $attempt->get_attemptid(), 1, 'timeshown', $clock->time());
        $this->assertSame('open', $code());
        $clock->bump(60);
        $this->assertSame('error_noattempt', $code());
    }
}
