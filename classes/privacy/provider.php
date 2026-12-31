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

use context;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_quiz\privacy\quizaccess_provider;
use mod_quiz\privacy\quizaccess_user_provider;
use mod_quiz\quiz_settings;
use stdClass;

/**
 * Privacy information: times of pages and reading times of attempts, and who has linked a passage to a question.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    quizaccess_provider,
    quizaccess_user_provider {
    /**
     * Describes the data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'progress' => ['slot', 'timeshown', 'timestarted', 'timeclosed'],
            'dwell' => ['tabkey', 'seconds', 'visits', 'firstanswer'],
            'evidence' => ['usermodified', 'timemodified'],
        ];
        foreach ($tables as $table => $fields) {
            $texts = [];
            foreach ($fields as $field) {
                $texts[$field] = "privacy:metadata:$table:$field";
            }
            $collection->add_database_table("quizaccess_case_$table", $texts, "privacy:metadata:$table");
        }
        return $collection;
    }

    /**
     * Exports the data of a person in a quiz.
     *
     * @param quiz_settings $quiz
     * @param stdClass $user
     * @return stdClass
     */
    public static function export_quizaccess_user_data(quiz_settings $quiz, stdClass $user): stdClass {
        global $DB;
        $result = new stdClass();
        $params = ['quiz' => $quiz->get_quizid(), 'user' => $user->id];
        $where = 'JOIN {quiz_attempts} qa ON qa.id = t.attemptid WHERE qa.quiz = :quiz AND qa.userid = :user AND qa.preview = 0';
        $time = static fn($value): ?string => $value ? transform::datetime($value) : null;
        $rows = $DB->get_records_sql("SELECT t.*, qa.attempt FROM {quizaccess_case_progress} t $where ORDER BY t.id", $params);
        foreach ($rows as $row) {
            $result->pages[] = (object) [
                'attempt' => $row->attempt,
                'slot' => $row->slot,
                'timeshown' => $time($row->timeshown),
                'timestarted' => $time($row->timestarted),
                'timeclosed' => $time($row->timeclosed),
            ];
        }
        $rows = $DB->get_records_sql("SELECT t.*, qa.attempt FROM {quizaccess_case_dwell} t $where ORDER BY t.id", $params);
        foreach ($rows as $row) {
            $result->reading[] = (object) [
                'attempt' => $row->attempt,
                'slot' => $row->slot,
                'tab' => $row->tabkey,
                'seconds' => $row->seconds,
                'visits' => $row->visits,
                'firstanswer' => $row->firstanswer,
            ];
        }
        // Moodle itself exports only the beginning of the notes. Each step holds everything, so the last one is enough.
        // The step of an autosave has the number of the next step with a minus sign.
        $rows = $DB->get_records_sql(
            "SELECT d.id, qa.attempt, t.slot, d.name, d.value
               FROM {quiz_attempts} qa
               JOIN {question_attempts} t ON t.questionusageid = qa.uniqueid
               JOIN {question} q ON q.id = t.questionid AND q.qtype = 'exhibit'
               JOIN {question_attempt_steps} s ON s.questionattemptid = t.id
               JOIN {question_attempt_step_data} d ON d.attemptstepid = s.id AND d.name IN ('scratchpad', 'highlights')
              WHERE qa.quiz = :quiz AND qa.userid = :user AND qa.preview = 0
           ORDER BY ABS(s.sequencenumber), d.id",
            $params
        );
        $exhibits = [];
        foreach ($rows as $row) {
            $key = "$row->attempt-$row->slot";
            $exhibits[$key] ??= (object) ['attempt' => $row->attempt, 'slot' => $row->slot, 'notes' => '', 'highlights' => ''];
            $exhibits[$key]->{$row->name === 'scratchpad' ? 'notes' : 'highlights'} = $row->value;
        }
        if ($exhibits) {
            $result->exhibits = array_values($exhibits);
        }
        return $result;
    }

    /**
     * Quizzes in which a person has linked a passage to a question.
     *
     * The quiz itself knows only people with attempts, overrides or grades given by hand. A teacher can have none of them.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql(
            "SELECT c.id
               FROM {quizaccess_case_evidence} e
               JOIN {course_modules} cm ON cm.instance = e.quizid
               JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
               JOIN {context} c ON c.instanceid = cm.id AND c.contextlevel = :level
              WHERE e.usermodified = :user",
            ['level' => CONTEXT_MODULE, 'user' => $userid]
        );
        return $list;
    }

    /**
     * People who have linked passages in a quiz.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $params = ['quiz' => self::quizid($userlist->get_context())];
        $sql = 'SELECT usermodified FROM {quizaccess_case_evidence} WHERE quizid = :quiz AND usermodified > 0';
        $userlist->add_from_sql('usermodified', $sql, $params);
    }

    /**
     * Exports when a person has linked passages.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            $params = ['quizid' => self::quizid($context), 'usermodified' => $contextlist->get_user()->id];
            $times = $DB->get_fieldset_select(
                'quizaccess_case_evidence',
                'timemodified',
                'quizid = :quizid AND usermodified = :usermodified ORDER BY id',
                $params
            );
            if ($times) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'quizaccess_case'), get_string('evidence', 'quizaccess_case')],
                    (object) ['evidence' => array_map(
                        static fn($time): array => ['timemodified' => transform::datetime($time)],
                        $times
                    )]
                );
            }
        }
    }

    /**
     * Takes all names off the evidence of a quiz.
     *
     * @param context $context
     */
    public static function delete_data_for_all_users_in_context(context $context) {
        self::forget_authors($context, '', []);
    }

    /**
     * Takes one name off the evidence.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::forget_authors($context, '= :user', ['user' => $contextlist->get_user()->id]);
        }
    }

    /**
     * Takes several names off the evidence.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        if ($userlist->get_userids()) {
            [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
            self::forget_authors($userlist->get_context(), $insql, $params);
        }
    }

    /**
     * Id of the quiz of a context.
     *
     * @param context $context
     * @return int 0 if it belongs to something else
     */
    private static function quizid(context $context): int {
        $cm = $context->contextlevel == CONTEXT_MODULE ? get_coursemodule_from_id('quiz', $context->instanceid) : null;
        return $cm ? (int) $cm->instance : 0;
    }

    /**
     * Takes names off the evidence. The evidence itself belongs to the course.
     *
     * @param context $context
     * @param string $users Condition for the id of the person, empty for everybody
     * @param array $params
     */
    private static function forget_authors(context $context, string $users, array $params): void {
        global $DB;
        $params['quiz'] = self::quizid($context);
        $and = $users === '' ? '' : "AND usermodified $users";
        $DB->set_field_select('quizaccess_case_evidence', 'usermodified', 0, "quizid = :quiz $and", $params);
    }

    /**
     * Deletes the data of everybody in a quiz.
     *
     * @param quiz_settings $quiz
     */
    public static function delete_quizaccess_data_for_all_users_in_context(quiz_settings $quiz) {
        self::delete((int) $quiz->get_quizid(), '', []);
    }

    /**
     * Deletes the data of one person in a quiz.
     *
     * @param quiz_settings $quiz
     * @param stdClass $user
     */
    public static function delete_quizaccess_data_for_user(quiz_settings $quiz, stdClass $user) {
        self::delete((int) $quiz->get_quizid(), '= :user', ['user' => $user->id]);
    }

    /**
     * Deletes the data of several people in a quiz.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_quizaccess_data_for_users(approved_userlist $userlist) {
        global $DB;
        $quizid = self::quizid($userlist->get_context());
        if ($quizid && $userlist->get_userids()) {
            [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
            self::delete($quizid, $insql, $params);
        }
    }

    /**
     * Deletes times, and takes names off the evidence. The evidence itself belongs to the course.
     *
     * @param int $quizid
     * @param string $users Condition for the id of the person, empty for everybody
     * @param array $params
     */
    private static function delete(int $quizid, string $users, array $params): void {
        global $DB;
        $params['quiz'] = $quizid;
        $and = $users === '' ? '' : "AND userid $users";
        foreach (['progress', 'dwell'] as $table) {
            $DB->delete_records_select(
                "quizaccess_case_$table",
                "attemptid IN (SELECT id FROM {quiz_attempts} WHERE quiz = :quiz AND preview = 0 $and)",
                $params
            );
        }
        $and = $users === '' ? '' : "AND usermodified $users";
        $DB->set_field_select('quizaccess_case_evidence', 'usermodified', 0, "quizid = :quiz $and", $params);
    }
}
