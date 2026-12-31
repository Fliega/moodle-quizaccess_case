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

namespace quizaccess_case\local;

use mod_quiz\quiz_attempt;
use stdClass;

/**
 * Rules of quiz pages. A rule belongs to a question, and with it to the page this question is on.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_rules {
    /**
     * Rules of a quiz.
     *
     * @param int $quizid
     * @return stdClass[] By slot number: slotid, slot, timelimit, lockonleave, keepexhibit
     */
    public static function of_quiz(int $quizid): array {
        global $DB;
        // Rules of deleted questions stay out through the join.
        return $DB->get_records_sql(
            'SELECT s.slot, r.slotid, r.timelimit, r.lockonleave, r.keepexhibit
               FROM {quizaccess_case_pagerules} r
               JOIN {quiz_slots} s ON s.id = r.slotid AND s.quizid = r.quizid
              WHERE r.quizid = :quizid
           ORDER BY s.slot',
            ['quizid' => $quizid]
        );
    }

    /**
     * Whether a quiz has any rule.
     *
     * @param int $quizid
     * @return bool
     */
    public static function in_use(int $quizid): bool {
        global $DB;
        return $DB->record_exists('quizaccess_case_pagerules', ['quizid' => $quizid]);
    }

    /**
     * Whether a quiz has a page with a time limit or a lock.
     *
     * @param int $quizid
     * @return bool
     */
    public static function strict(int $quizid): bool {
        foreach (self::of_quiz($quizid) as $rule) {
            if ($rule->timelimit || $rule->lockonleave) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether somebody is working on a quiz at the moment.
     *
     * @param int $quizid
     * @return bool
     */
    public static function running(int $quizid): bool {
        global $DB;
        return $DB->record_exists_select(
            'quiz_attempts',
            "quiz = :quizid AND preview = 0 AND state IN ('inprogress', 'overdue')",
            ['quizid' => $quizid]
        );
    }

    /**
     * Rules by page of an attempt. If two rules meet on one page, after pages were joined, the stricter values count.
     *
     * @param quiz_attempt $attempt
     * @return stdClass[] By page number, from 0: slot (first of the page), timelimit, lockonleave, keepexhibit
     */
    public static function of_attempt(quiz_attempt $attempt): array {
        $result = [];
        $factor = self::factor($attempt);
        $known = array_flip($attempt->get_slots());
        foreach (self::of_quiz((int) $attempt->get_quizid()) as $rule) {
            // Questions added after the start are not part of the attempt.
            if (!isset($known[$rule->slot])) {
                continue;
            }
            $page = (int) $attempt->get_question_page($rule->slot);
            $limit = (int) ceil($rule->timelimit * $factor);
            $entry = $result[$page] ?? (object) [
                'slot' => (int) current($attempt->get_slots($page)),
                'timelimit' => 0,
                'lockonleave' => false,
                'keepexhibit' => false,
            ];
            $entry->timelimit = $limit && $entry->timelimit ? min($limit, $entry->timelimit) : max($limit, $entry->timelimit);
            $entry->lockonleave = $entry->lockonleave || $rule->lockonleave;
            $entry->keepexhibit = $entry->keepexhibit || $rule->keepexhibit;
            $result[$page] = $entry;
        }
        return $result;
    }

    /**
     * Extra time. Somebody whose override gives 90 instead of 60 minutes for the quiz gets half as much again for each page.
     *
     * @param quiz_attempt $attempt
     * @return float 0 if the override takes the time limit away
     */
    public static function factor(quiz_attempt $attempt): float {
        global $DB;
        $base = (int) $DB->get_field('quiz', 'timelimit', ['id' => $attempt->get_quizid()]);
        // The attempt carries the quiz with the overrides of this person.
        $own = (int) $attempt->get_quiz()->timelimit;
        return $base ? $own / $base : 1.0;
    }

    /**
     * Saves the rule of a page. A rule without any effect is deleted.
     *
     * @param int $quizid
     * @param int[] $slotids All questions of the page, the first one first
     * @param int $timelimit
     * @param bool $lock
     * @param bool $keep
     */
    public static function save(int $quizid, array $slotids, int $timelimit, bool $lock, bool $keep): void {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED);
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records_select('quizaccess_case_pagerules', "slotid $insql", $params);
        if ($timelimit || $lock || $keep) {
            $DB->insert_record('quizaccess_case_pagerules', [
                'quizid' => $quizid,
                'slotid' => reset($slotids),
                'timelimit' => min(config::MAX_LIMIT, max(0, $timelimit)),
                'lockonleave' => (int) $lock,
                'keepexhibit' => (int) $keep,
            ]);
        }
        $transaction->allow_commit();
    }
}
