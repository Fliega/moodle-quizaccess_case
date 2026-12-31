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

/**
 * Settings of quizzes.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_store {
    /**
     * Saves the settings of a quiz.
     *
     * @param int $quizid
     * @param array $values
     */
    public static function save(int $quizid, array $values): void {
        global $DB;
        $record = [
            'quizid' => $quizid,
            'enabled' => (int) !empty($values['enabled']),
            'split' => min(70, max(30, (int) $values['split'])),
            'telemetry' => (int) !empty($values['telemetry']),
            'evidence' => (int) !empty($values['evidence']),
            'watermark' => (int) !empty($values['watermark']),
        ];
        $id = $DB->get_field('quizaccess_case_settings', 'id', ['quizid' => $quizid]);
        if ($id) {
            $DB->update_record('quizaccess_case_settings', $record + ['id' => $id]);
        } else {
            $DB->insert_record('quizaccess_case_settings', $record);
        }
    }

    /**
     * Whether the rule is switched on for a quiz. A quiz that was never saved uses it.
     *
     * @param int $quizid
     * @return bool
     */
    public static function enabled(int $quizid): bool {
        global $DB;
        return (string) $DB->get_field('quizaccess_case_settings', 'enabled', ['quizid' => $quizid]) !== '0';
    }

    /**
     * Whether the quiz of an attempt lets exhibits show the watermark. Previews outside of a quiz have no such choice.
     *
     * @param int $usageid
     * @return bool
     */
    public static function watermark(int $usageid): bool {
        global $DB;
        return !config::enabled() || !$DB->record_exists_sql(
            'SELECT 1
               FROM {quizaccess_case_settings} s
               JOIN {quiz_attempts} qa ON qa.quiz = s.quizid
              WHERE qa.uniqueid = :usage AND s.watermark = 0',
            ['usage' => $usageid]
        );
    }

    /**
     * Deletes everything about a quiz. Its attempts are deleted before this is called.
     *
     * @param int $quizid
     */
    public static function delete(int $quizid): void {
        global $DB;
        foreach (['settings', 'pagerules', 'evidence'] as $table) {
            $DB->delete_records("quizaccess_case_$table", ['quizid' => $quizid]);
        }
        // The quiz has deleted its attempts before it asks the rules, so they can no longer be found by the quiz.
        self::delete_orphans();
    }

    /**
     * Deletes times whose attempt is gone.
     */
    public static function delete_orphans(): void {
        global $DB;
        foreach (['progress', 'dwell'] as $table) {
            $DB->delete_records_select(
                "quizaccess_case_$table",
                "NOT EXISTS (SELECT 1 FROM {quiz_attempts} qa WHERE qa.id = {quizaccess_case_$table}.attemptid)"
            );
        }
    }
}
