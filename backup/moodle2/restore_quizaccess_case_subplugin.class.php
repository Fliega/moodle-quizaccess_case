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

use quizaccess_case\local\config;
use quizaccess_case\local\evidence;
use quizaccess_case\local\settings_store;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/restore_mod_quiz_access_subplugin.class.php');

/**
 * Restores settings, page rules, evidence and the times of attempts.
 *
 * Questions of the quiz and attempts get their new ids after this part of the file is read. Rows that need them are kept until
 * the activity is complete.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_quizaccess_case_subplugin extends restore_mod_quiz_access_subplugin {
    /** Name of the kept rows in the table of the restore. */
    private const ITEM = 'qacase';

    /** @var int Number of kept rows. */
    private static int $count = 0;

    /**
     * Paths of the quiz.
     *
     * @return restore_path_element[]
     */
    protected function define_quiz_subplugin_structure() {
        return $this->paths(['settings', 'pagerules', 'evidence']);
    }

    /**
     * Paths of an attempt.
     *
     * @return restore_path_element[]
     */
    protected function define_attempt_subplugin_structure() {
        return $this->paths(['progress', 'dwell']);
    }

    /**
     * Paths of some tables.
     *
     * @param string[] $tables
     * @return restore_path_element[]
     */
    private function paths(array $tables): array {
        return array_map(fn(string $table): restore_path_element => new restore_path_element(
            "quizaccess_case_$table",
            $this->get_pathfor("/quizaccess_case_$table")
        ), $tables);
    }

    /**
     * Restores the settings.
     *
     * @param array $data
     */
    public function process_quizaccess_case_settings($data) {
        settings_store::save((int) $this->get_new_parentid('quiz'), $data + ['split' => 50, 'watermark' => 1]);
    }

    /**
     * Keeps a page rule.
     *
     * @param array $data
     */
    public function process_quizaccess_case_pagerules($data) {
        $this->keep('pagerules', $data);
    }

    /**
     * Keeps evidence.
     *
     * @param array $data
     */
    public function process_quizaccess_case_evidence($data) {
        $this->keep('evidence', $data);
    }

    /**
     * Keeps times of a page.
     *
     * @param array $data
     */
    public function process_quizaccess_case_progress($data) {
        $this->keep('progress', $data);
    }

    /**
     * Keeps reading times.
     *
     * @param array $data
     */
    public function process_quizaccess_case_dwell($data) {
        $this->keep('dwell', $data);
    }

    /**
     * Keeps a row until the activity is complete.
     *
     * @param string $table
     * @param array $data
     */
    private function keep(string $table, array $data): void {
        $attempt = in_array($table, ['progress', 'dwell'], true) ? $this->get_old_parentid('quiz_attempt') : 0;
        $info = ['table' => $table, 'attempt' => $attempt, 'data' => $data];
        $quizid = $this->get_new_parentid('quiz');
        restore_dbops::set_backup_ids_record($this->get_restoreid(), self::ITEM, ++self::$count, 0, $quizid, (object) $info);
    }

    /**
     * Writes the kept rows of this quiz.
     */
    public function after_restore_quiz() {
        global $DB;
        $quizid = $this->get_new_parentid('quiz') ?: $this->task->get_activityid();
        $rows = $DB->get_recordset('backup_ids_temp', [
            'backupid' => $this->get_restoreid(),
            'itemname' => self::ITEM,
            'parentitemid' => $quizid,
        ]);
        $written = [];
        foreach ($rows as $row) {
            $info = backup_controller_dbops::decode_backup_temp_info($row->info);
            $record = $info->attempt ? $this->attempt_row($info) : $this->quiz_row($info, (int) $quizid);
            // Each page and question has one row. A second one in an edited backup would stop the whole restore.
            $key = implode('-', [
                $info->table,
                $record['attemptid'] ?? '',
                $record['slotid'] ?? $record['slot'] ?? '',
                $record['tabkey'] ?? '',
            ]);
            if ($record && !isset($written[$key])) {
                $written[$key] = true;
                $DB->insert_record("quizaccess_case_$info->table", $record);
            }
        }
        $rows->close();
        $DB->delete_records('backup_ids_temp', [
            'backupid' => $this->get_restoreid(),
            'itemname' => self::ITEM,
            'parentitemid' => $quizid,
        ]);
    }

    /**
     * Row of a page rule or of evidence. A backup can be edited, so the values pass the same checks as those of a browser.
     *
     * @param stdClass $info
     * @param int $quizid
     * @return array|null
     */
    private function quiz_row(stdClass $info, int $quizid): ?array {
        $data = $info->data;
        $slotid = $this->get_mappingid('quiz_question_instance', $data['slotid']);
        if (!$slotid) {
            return null;
        }
        if ($info->table === 'pagerules') {
            return [
                'quizid' => $quizid,
                'slotid' => $slotid,
                'timelimit' => min(config::MAX_LIMIT, max(0, (int) $data['timelimit'])),
                'lockonleave' => (int) !empty($data['lockonleave']),
                'keepexhibit' => (int) !empty($data['keepexhibit']),
            ];
        }
        $exhibit = $this->get_mappingid('quiz_question_instance', $data['exhibitslotid']);
        $ranges = evidence::clean((string) $data['ranges']);
        return $exhibit && $ranges ? [
            'quizid' => $quizid,
            'slotid' => $slotid,
            'exhibitslotid' => $exhibit,
            'ranges' => json_encode($ranges),
            'usermodified' => (int) $this->get_mappingid('user', $data['usermodified'], 0),
            'timemodified' => (int) $data['timemodified'],
        ] : null;
    }

    /**
     * Row with the times of an attempt. The clock of a page goes on from the same moment in the copy.
     *
     * @param stdClass $info
     * @return array|null
     */
    private function attempt_row(stdClass $info): ?array {
        $attemptid = $this->get_mappingid('quiz_attempt', $info->attempt);
        if (!$attemptid) {
            return null;
        }
        $data = $info->data;
        $number = static fn(string $name): int => max(0, (int) ($data[$name] ?? 0));
        $row = ['attemptid' => $attemptid, 'slot' => $number('slot')];
        if ($info->table === 'progress') {
            return $row + [
                'timeshown' => $number('timeshown'),
                'timestarted' => $number('timestarted'),
                'timeclosed' => $number('timeclosed'),
            ];
        }
        $key = clean_param($data['tabkey'] ?? '', PARAM_ALPHANUM);
        return $row + [
            'tabkey' => $key === '' ? null : substr($key, 0, 12),
            'seconds' => $number('seconds'),
            'visits' => $number('visits'),
            'firstanswer' => isset($data['firstanswer']) ? $number('firstanswer') : null,
        ];
    }
}
