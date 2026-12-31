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
use mod_quiz\quiz_settings;
use moodle_exception;
use qtype_exhibit\local\annotations;
use question_display_options;

/**
 * Passages of an exhibit that justify the answer to a question.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evidence {
    /** Largest number of passages for one question. */
    public const MAX_RANGES = 20;

    /**
     * Checks passages that come from a browser or a backup.
     *
     * @param string $json
     * @return array
     */
    public static function clean(string $json): array {
        $list = json_decode($json, true, 4);
        $list = is_array($list) ? array_slice($list, 0, self::MAX_RANGES) : [];
        // Same form as the marks of learners, only without a colour.
        $list = array_map(static fn($range) => is_array($range) ? ['k' => 'y'] + $range : $range, $list);
        return array_map(
            static fn(array $range): array => array_diff_key($range, ['k' => 1]),
            annotations::highlights(json_encode($list))
        );
    }

    /**
     * What the review page may show.
     *
     * Learners get the passages only when the review options show them the right answer: a passage gives the answer away.
     *
     * @param quiz_attempt $attempt
     * @param int[] $slots
     * @param int[] $exhibits
     * @return array
     */
    public static function for_review(quiz_attempt $attempt, array $slots, array $exhibits): array {
        global $DB;
        $edit = $exhibits && has_capability('mod/quiz:manage', $attempt->get_context());
        $options = $attempt->get_display_options(true);
        $allowed = $attempt->get_quiz()->caseevidence ?? 1;
        $visible = $edit || ($allowed && $options->rightanswer == question_display_options::VISIBLE);
        if (!$visible) {
            return ['edit' => false, 'items' => []];
        }
        $rows = $DB->get_records_sql(
            'SELECT s.slot, x.slot AS exhibit, e.ranges
               FROM {quizaccess_case_evidence} e
               JOIN {quiz_slots} s ON s.id = e.slotid
               JOIN {quiz_slots} x ON x.id = e.exhibitslotid
              WHERE e.quizid = :quizid',
            ['quizid' => $attempt->get_quizid()]
        );
        $random = self::random_slots((int) $attempt->get_quizid());
        $items = [];
        foreach ($slots as $slot) {
            if (!in_array((int) $slot, $exhibits, true) && !isset($random[$slot]) && $attempt->is_real_question($slot)) {
                $row = $rows[$slot] ?? null;
                $shown = $row && in_array((int) $row->exhibit, $exhibits, true);
                if ($shown || $edit) {
                    $items[] = [
                        'slot' => (int) $slot,
                        'exhibit' => $shown ? (int) $row->exhibit : 0,
                        'ranges' => $shown ? self::clean($row->ranges) : [],
                    ];
                }
            }
        }
        return ['edit' => $edit, 'max' => self::MAX_RANGES, 'items' => $items];
    }

    /**
     * Slots with random questions. A passage belongs to one question, so these slots cannot have any.
     *
     * @param int $quizid
     * @return array By slot number
     */
    private static function random_slots(int $quizid): array {
        global $DB;
        return $DB->get_records_sql_menu(
            "SELECT s.slot, s.id
               FROM {quiz_slots} s
               JOIN {question_set_references} r ON r.component = 'mod_quiz' AND r.questionarea = 'slot' AND r.itemid = s.id
              WHERE s.quizid = :quizid",
            ['quizid' => $quizid]
        );
    }

    /**
     * Saves the passages of a question. No passages delete them.
     *
     * @param int $quizid
     * @param int $slot
     * @param int $exhibit
     * @param array $ranges
     */
    public static function save(int $quizid, int $slot, int $exhibit, array $ranges): void {
        global $DB, $USER;
        $slotid = 0;
        $exhibitid = 0;
        $structure = quiz_settings::create($quizid)->get_structure();
        // A random slot has the type "random", so it is neither.
        foreach ($structure->get_slots() as $row) {
            $type = $structure->get_question_type_for_slot($row->slot);
            if ((int) $row->slot === $exhibit && $type === 'exhibit') {
                $exhibitid = (int) $row->id;
            } else if ((int) $row->slot === $slot && !in_array($type, ['exhibit', 'random'], true)) {
                $slotid = (int) $row->id;
            }
        }
        // Evidence can be removed also after the exhibit has gone.
        if (!$slotid || ($ranges && !$exhibitid)) {
            throw new moodle_exception('error_evidence', 'quizaccess_case');
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('quizaccess_case_evidence', ['slotid' => $slotid]);
        if ($ranges) {
            $DB->insert_record('quizaccess_case_evidence', [
                'quizid' => $quizid,
                'slotid' => $slotid,
                'exhibitslotid' => $exhibitid,
                'ranges' => json_encode($ranges),
                'usermodified' => $USER->id,
                'timemodified' => time(),
            ]);
        }
        $transaction->allow_commit();
    }
}
