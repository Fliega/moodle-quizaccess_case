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

namespace quizaccess_case\report;

use mod_quiz\quiz_settings;
use qtype_exhibit\local\annotations;
use qtype_exhibit\local\tabs;
use question_bank;
use question_engine_data_mapper;
use qubaid_list;
use stdClass;

/**
 * Numbers of the reading report for one exhibit of a quiz.
 *
 * Only finished attempts count, and only those of people the teacher may see. The best and the weakest quarter are formed by the
 * marks of the attempt.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class case_analytics {
    /** Fewer attempts than this are not split into quarters and not searched for unusual ones. */
    public const MIN_GROUP = 8;
    /** A time below this share of the median is unusually short. */
    private const SHORT = 0.15;

    /** @var stdClass[] Finished attempts by usage id: id, userid, sumgrades */
    private array $attempts = [];
    /** @var stdClass Exhibit */
    private stdClass $question;
    /** @var array|null Stored times, loaded once */
    private ?array $times = null;
    /** @var array<string, int[]> Usage ids by cohort: all, top, bottom */
    private array $cohorts = ['all' => [], 'top' => [], 'bottom' => []];

    /**
     * Constructor.
     *
     * @param quiz_settings $quizobj
     * @param int $slot Slot of the exhibit
     * @param int $groupid 0 for everybody
     * @param int $userid Only groups of this person count if groups are separate, 0 for no such limit
     */
    public function __construct(
        /** @var quiz_settings Quiz */
        private quiz_settings $quizobj,
        /** @var int Slot of the exhibit */
        private int $slot,
        int $groupid = 0,
        int $userid = 0
    ) {
        global $DB;
        $params = ['quiz' => $quizobj->get_quizid(), 'state' => 'finished', 'slot' => $slot];
        $where = '';
        if ($groupid) {
            $where = 'AND EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.userid = qa.userid AND gm.groupid = :groupid)';
            $params['groupid'] = $groupid;
        } else if ($userid) {
            // Groups that are only for messages do not separate anybody. Nor do those outside of the grouping of the quiz.
            $grouping = (int) $quizobj->get_cm()->groupingid;
            $own = groups_get_all_groups($quizobj->get_courseid(), $userid, $grouping, 'g.*', false, true);
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($own), SQL_PARAMS_NAMED, 'own', true, 0);
            $where = "AND EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.userid = qa.userid AND gm.groupid $insql)";
            $params += $inparams;
        }
        $attempts = $DB->get_records_sql(
            "SELECT qa.uniqueid, qa.id, qa.userid, qa.sumgrades, q.questionid
               FROM {quiz_attempts} qa
               JOIN {question_attempts} q ON q.questionusageid = qa.uniqueid AND q.slot = :slot
              WHERE qa.quiz = :quiz AND qa.preview = 0 AND qa.state = :state $where
           ORDER BY qa.id",
            $params
        );
        // An exhibit can have several versions. Marks fit only to the text they were made on, so the newest version counts.
        $latest = $attempts ? max(array_column($attempts, 'questionid')) : 0;
        $this->attempts = array_filter($attempts, static fn(stdClass $attempt): bool => $attempt->questionid == $latest);
        $this->question = (object) ['id' => (int) $latest];
        $this->form_cohorts();
    }

    /**
     * Whether a quiz has shown a question in an attempt.
     *
     * @param int $quizid
     * @param int $questionid
     * @return bool
     */
    public static function shows(int $quizid, int $questionid): bool {
        global $DB;
        return $DB->record_exists_sql(
            'SELECT 1
               FROM {quiz_attempts} qa
               JOIN {question_attempts} q ON q.questionusageid = qa.uniqueid
              WHERE qa.quiz = :quiz AND q.questionid = :question',
            ['quiz' => $quizid, 'question' => $questionid]
        );
    }

    /**
     * Splits the attempts by their marks.
     */
    private function form_cohorts(): void {
        $this->cohorts['all'] = array_map('intval', array_keys($this->attempts));
        $marked = array_filter($this->attempts, static fn(stdClass $attempt): bool => $attempt->sumgrades !== null);
        if (count($marked) >= self::MIN_GROUP) {
            uasort($marked, static fn(stdClass $a, stdClass $b): int => $b->sumgrades <=> $a->sumgrades ?: $a->id <=> $b->id);
            $ids = array_map('intval', array_keys($marked));
            $size = (int) floor(count($ids) / 4);
            $this->cohorts['top'] = array_slice($ids, 0, $size);
            $this->cohorts['bottom'] = array_slice($ids, -$size);
        }
    }

    /**
     * Number of attempts.
     *
     * @return int
     */
    public function count(): int {
        return count($this->attempts);
    }

    /**
     * Whether there are enough marked attempts to compare quarters.
     *
     * @return bool
     */
    public function has_quarters(): bool {
        return (bool) $this->cohorts['top'];
    }

    /**
     * Id of the exhibit.
     *
     * @return int
     */
    public function question_id(): int {
        return $this->question->id;
    }

    /**
     * Middle value.
     *
     * @param array $values
     * @return int|null
     */
    public static function median(array $values): ?int {
        if (!$values) {
            return null;
        }
        sort($values);
        $middle = intdiv(count($values), 2);
        return (int) round(count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2);
    }

    /**
     * Stored times of all attempts.
     *
     * @return array Rows by usage id, then by "slot-tab"
     */
    private function times(): array {
        global $DB;
        if ($this->times !== null) {
            return $this->times;
        }
        $byattempt = [];
        foreach ($this->attempts as $usage => $attempt) {
            $byattempt[$attempt->id] = (int) $usage;
        }
        $result = [];
        foreach (array_chunk(array_keys($byattempt), 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $rows = $DB->get_recordset_select('quizaccess_case_dwell', "attemptid $insql", $params);
            foreach ($rows as $row) {
                $result[$byattempt[$row->attemptid]]["$row->slot-$row->tabkey"] = $row;
            }
            $rows->close();
        }
        $this->times = $result;
        return $result;
    }

    /**
     * Values of one tab or question for each cohort.
     *
     * @param array $times
     * @param string $key
     * @param string $field
     * @param bool $zero Whether attempts without a value count as 0
     * @return array{all: int[], top: int[], bottom: int[]}
     */
    private function values(array $times, string $key, string $field, bool $zero): array {
        $result = [];
        foreach ($this->cohorts as $name => $usages) {
            $result[$name] = [];
            foreach ($usages as $usage) {
                // Without any row nothing was measured, so the attempt says nothing about this tab.
                $value = $times[$usage][$key]->$field ?? null;
                if ($value !== null || ($zero && isset($times[$usage]))) {
                    $result[$name][] = (int) $value;
                }
            }
        }
        return $result;
    }

    /**
     * Reading times of the tabs.
     *
     * @return array
     */
    public function tabs(): array {
        if (!$this->attempts) {
            return [];
        }
        $times = $this->times();
        $context = $this->quizobj->get_context();
        $rows = [];
        foreach (question_bank::load_question_data($this->question->id)->options->tabs as $tab) {
            $values = $this->values($times, "$this->slot-$tab->tabkey", 'seconds', true);
            $rows[] = [
                'key' => $tab->tabkey,
                'name' => tabs::title($tab, $context),
                'measured' => count($values['all']),
                'readers' => count(array_filter($values['all'])),
                'median' => self::median($values['all']),
                'top' => self::median($values['top']),
                'bottom' => self::median($values['bottom']),
            ];
        }
        return $rows;
    }

    /**
     * Working times of the questions.
     *
     * @return array
     */
    public function questions(): array {
        $times = $this->times();
        $structure = $this->quizobj->get_structure();
        $rows = [];
        foreach ($structure->get_slots() as $slot) {
            if ($structure->get_question_type_for_slot($slot->slot) === 'exhibit') {
                continue;
            }
            $active = $this->values($times, "$slot->slot-", 'seconds', false);
            $first = $this->values($times, "$slot->slot-", 'firstanswer', false);
            if ($active['all']) {
                $rows[] = [
                    'slot' => (int) $slot->slot,
                    'number' => $structure->get_displayed_number_for_slot($slot->slot),
                    'name' => format_string($structure->get_question_in_slot($slot->slot)->name, true, [
                        'context' => $this->quizobj->get_context(),
                        'escape' => false,
                    ]),
                    'median' => self::median($active['all']),
                    'top' => self::median($active['top']),
                    'bottom' => self::median($active['bottom']),
                    'first' => self::median($first['all']),
                ];
            }
        }
        return $rows;
    }

    /**
     * Attempts with many right answers in an unusually short time.
     *
     * This is a hint to look at an attempt, for example because questions are known outside. It is no proof of anything.
     *
     * @return array
     */
    public function unusual(): array {
        global $CFG;
        if (count($this->attempts) < self::MIN_GROUP) {
            return [];
        }
        require_once($CFG->dirroot . '/question/engine/lib.php');
        $times = $this->times();
        $reading = array_map(fn(array $rows): int => array_sum(array_map(
            fn(stdClass $row): int => $row->tabkey !== null && (int) $row->slot === $this->slot ? (int) $row->seconds : 0,
            $rows
        )), $times);
        $usual = self::median($reading);
        $medians = array_column($this->questions(), 'median', 'slot');
        $right = [];
        $mapper = new question_engine_data_mapper();
        $steps = $medians ? $mapper->load_questions_usages_latest_steps(
            new qubaid_list($this->cohorts['all']),
            array_keys($medians),
            'qas.id, qa.questionusageid, qa.slot, qas.fraction'
        ) : [];
        foreach ($steps as $step) {
            $seconds = $times[$step->questionusageid]["$step->slot-"]->seconds ?? null;
            // Medians of a few seconds say nothing: every answer is close to them.
            if ($seconds !== null && $step->fraction > 0.99 && $medians[$step->slot] >= 20) {
                $right[$step->questionusageid] = ($right[$step->questionusageid] ?? 0) +
                    (int) ($seconds < $medians[$step->slot] * self::SHORT);
            }
        }
        $top = array_flip($this->cohorts['top']);
        $rows = [];
        foreach ($reading as $usage => $seconds) {
            $quick = $right[$usage] ?? 0;
            $unread = $usual >= 30 && $seconds < $usual * self::SHORT && isset($top[$usage]);
            if ($quick || $unread) {
                $rows[] = [
                    'attemptid' => (int) $this->attempts[$usage]->id,
                    'userid' => (int) $this->attempts[$usage]->userid,
                    'reading' => $seconds,
                    'usual' => $usual,
                    'quick' => $quick,
                    'unread' => $unread,
                ];
            }
        }
        usort($rows, static fn(array $a, array $b): int => [$b['quick'], $a['reading']] <=> [$a['quick'], $b['reading']]);
        return $rows;
    }

    /**
     * How many readers have marked which passage.
     *
     * @param string $cohort all, top or bottom
     * @return array Pieces of text by "tab/page": s, e and the share of readers in percent
     */
    public function heatmap(string $cohort): array {
        global $DB;
        $usages = $this->cohorts[$cohort] ?? [];
        $edges = [];
        foreach (array_chunk($usages, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            // Autosaved steps have negative numbers and are gone once the attempt is finished.
            $rows = $DB->get_recordset_sql(
                "SELECT d.id, qa.questionusageid, d.value
                   FROM {question_attempts} qa
                   JOIN {question_attempt_steps} s ON s.questionattemptid = qa.id
                   JOIN {question_attempt_step_data} d ON d.attemptstepid = s.id AND d.name = 'highlights'
                  WHERE qa.slot = :slot AND qa.questionusageid $insql
               ORDER BY qa.questionusageid, s.sequencenumber",
                $params + ['slot' => $this->slot]
            );
            $last = [];
            foreach ($rows as $row) {
                $last[$row->questionusageid] = $row->value;
            }
            $rows->close();
            foreach ($last as $json) {
                $this->count_marks(annotations::highlights($json), $edges);
            }
        }
        return array_map(static function (array $list) use ($usages): array {
            ksort($list);
            $pieces = [];
            $depth = 0;
            $from = 0;
            foreach ($list as $position => $change) {
                if ($depth > 0) {
                    $pieces[] = ['s' => $from, 'e' => $position, 'share' => (int) round($depth / count($usages) * 100)];
                }
                $depth += $change;
                $from = $position;
            }
            return $pieces;
        }, $edges);
    }

    /**
     * Adds the marks of one reader. Overlapping marks of the same reader count once, struck text does not count.
     *
     * @param array $marks
     * @param array $edges Changes of the number of readers by region and position
     */
    private function count_marks(array $marks, array &$edges): void {
        $regions = [];
        foreach ($marks as $mark) {
            if ($mark['k'] !== 'x') {
                $regions["{$mark['t']}/{$mark['p']}"][] = [$mark['s'], $mark['e']];
            }
        }
        foreach ($regions as $region => $list) {
            sort($list);
            $merged = [];
            foreach ($list as [$start, $end]) {
                $previous = array_key_last($merged);
                if ($previous !== null && $start <= $merged[$previous][1]) {
                    $merged[$previous][1] = max($merged[$previous][1], $end);
                } else {
                    $merged[] = [$start, $end];
                }
            }
            foreach ($merged as [$start, $end]) {
                $edges[$region][$start] = ($edges[$region][$start] ?? 0) + 1;
                $edges[$region][$end] = ($edges[$region][$end] ?? 0) - 1;
            }
        }
    }
}
