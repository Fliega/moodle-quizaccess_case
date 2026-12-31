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

use advanced_testcase;
use context_module;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quizaccess_case\local\page_rules;
use stdClass;

/**
 * Base for tests: a quiz of three pages. Page 1 has an exhibit and two questions, pages 2 and 3 have one question each.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class case_testcase extends advanced_testcase {
    /** @var stdClass Course */
    protected stdClass $course;
    /** @var stdClass Quiz */
    protected stdClass $quiz;
    /** @var stdClass Learner */
    protected stdClass $student;
    /** @var int[] Ids of quiz slots by slot number */
    protected array $slots;

    /**
     * Makes the quiz.
     *
     * @param array $settings Settings of the quiz
     * @param bool $exhibit Whether there is an exhibit. Otherwise a description stands there.
     */
    protected function make_quiz(array $settings = [], bool $exhibit = true): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->student = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Ann', 'lastname' => 'Lee']);
        $this->quiz = $generator->create_module('quiz', ['course' => $this->course->id, 'grade' => 10] + $settings);
        $questions = $generator->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => context_module::instance($this->quiz->cmid)->id]);
        $list = [
            $exhibit ? ['exhibit', 'case', 1] : ['description', null, 1],
            ['truefalse', 'true', 1],
            ['truefalse', 'true', 1],
            ['truefalse', 'true', 2],
            ['truefalse', 'true', 3],
        ];
        foreach ($list as [$type, $which, $page]) {
            $question = $questions->create_question($type, $which, ['category' => $category->id]);
            quiz_add_quiz_question($question->id, $this->quiz, $page, $type === 'truefalse' ? 1 : 0);
        }
        quiz_settings::create($this->quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $this->slots = $DB->get_records_menu('quiz_slots', ['quizid' => $this->quiz->id], 'slot', 'slot, id');
    }

    /**
     * Sets the rule of a page by its first slot.
     *
     * @param int $slot
     * @param int $limit
     * @param bool $lock
     * @param bool $keep
     */
    protected function rule(int $slot, int $limit, bool $lock = false, bool $keep = false): void {
        page_rules::save((int) $this->quiz->id, [$this->slots[$slot]], $limit, $lock, $keep);
    }

    /**
     * Starts an attempt.
     *
     * @param stdClass|null $user
     * @return quiz_attempt
     */
    protected function attempt(?stdClass $user = null): quiz_attempt {
        $user = $user ?? $this->student;
        $this->setUser($user);
        $attempt = $this->getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt($this->quiz->id, $user->id);
        return quiz_attempt::create($attempt->id);
    }

    /**
     * Loads an attempt again.
     *
     * @param quiz_attempt $attempt
     * @return quiz_attempt
     */
    protected function reload(quiz_attempt $attempt): quiz_attempt {
        return quiz_attempt::create($attempt->get_attemptid());
    }

    /**
     * Answers and hands in an attempt.
     *
     * @param quiz_attempt $attempt
     * @param array $data Answers by slot
     * @return quiz_attempt
     */
    protected function finish(quiz_attempt $attempt, array $data): quiz_attempt {
        $attempt->process_submitted_actions(time(), false, $data);
        $attempt = $this->reload($attempt);
        if (method_exists($attempt, 'process_submit')) {
            $attempt->process_submit(time(), false);
            $this->reload($attempt)->process_grade_submission(time());
        } else {
            $attempt->process_finish(time(), false);
        }
        return $this->reload($attempt);
    }
}
