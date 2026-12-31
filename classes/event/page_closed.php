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

namespace quizaccess_case\event;

use mod_quiz\quiz_attempt;
use moodle_url;

/**
 * A learner has left a page that cannot be opened again.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @property-read array $other {
 *      - int quizid: quiz
 *      - int page: number of the page, from 1
 * }
 */
class page_closed extends \core\event\base {
    /**
     * Basic data.
     */
    protected function init() {
        $this->data['objecttable'] = 'quiz_attempts';
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
    }

    /**
     * Fires the event.
     *
     * @param quiz_attempt $attempt
     * @param int $page Number of the page, from 0
     */
    public static function fire(quiz_attempt $attempt, int $page): void {
        self::create([
            'objectid' => $attempt->get_attemptid(),
            'context' => $attempt->get_context(),
            'relateduserid' => $attempt->get_userid(),
            'other' => ['quizid' => (int) $attempt->get_quizid(), 'page' => $page + 1],
        ])->trigger();
    }

    /**
     * Name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_closed', 'quizaccess_case');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->relateduserid' left page {$this->other['page']} of the attempt with id " .
            "'$this->objectid', and the page was closed.";
    }

    /**
     * Page of the event.
     *
     * @return moodle_url
     */
    public function get_url() {
        return new moodle_url('/mod/quiz/review.php', ['attempt' => $this->objectid, 'page' => $this->other['page'] - 1]);
    }

    /**
     * Mapping for a restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'quiz_attempts', 'restore' => 'quiz_attempt'];
    }

    /**
     * Mapping of the other data for a restore.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['quizid' => ['db' => 'quiz', 'restore' => 'quiz']];
    }
}
