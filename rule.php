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

/**
 * Case quiz rule.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\local\access_rule_base;
use mod_quiz\quiz_settings;
use qtype_exhibit\output\watermark;
use quizaccess_case\local\config;
use quizaccess_case\local\guard;
use quizaccess_case\local\page_rules;
use quizaccess_case\local\settings_store;
use quizaccess_case\local\workspace;

/**
 * Shows exhibits next to the questions, limits the time of pages and closes pages that were left.
 *
 * The rule takes no part in a quiz without exhibits and without page rules. It never uses time_left_display() or end_time():
 * Moodle would send the whole attempt in when the time of one page is over.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizaccess_case extends access_rule_base {
    /**
     * The rule, if the quiz needs it.
     *
     * @param quiz_settings $quizobj
     * @param int $timenow
     * @param bool $canignoretimelimits
     * @return self|null
     */
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        $quiz = $quizobj->get_quiz();
        if (!config::enabled() || !($quiz->caseenabled ?? 1)) {
            return null;
        }
        return page_rules::in_use((int) $quiz->id) || workspace::has_exhibit((int) $quiz->id) ? new self($quizobj, $timenow) : null;
    }

    /**
     * Fields in the settings of a quiz.
     *
     * @param mod_quiz_mod_form $quizform
     * @param MoodleQuickForm $mform
     */
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        if (!config::enabled()) {
            return;
        }
        $mform->addElement('header', 'caseheader', get_string('settingsheader', 'quizaccess_case'));
        $mform->addElement(
            'advcheckbox',
            'caseenabled',
            get_string('layout', 'quizaccess_case'),
            get_string('layout_label', 'quizaccess_case')
        );
        $mform->setDefault('caseenabled', 1);
        $mform->addHelpButton('caseenabled', 'layout', 'quizaccess_case');
        $widths = [];
        foreach (range(30, 70, 5) as $width) {
            $widths[$width] = get_string('percents', '', $width);
        }
        $mform->addElement('select', 'casesplit', get_string('split', 'quizaccess_case'), $widths);
        $mform->setDefault('casesplit', 50);
        $mform->addHelpButton('casesplit', 'split', 'quizaccess_case');
        $mform->addElement(
            'advcheckbox',
            'casetelemetry',
            get_string('telemetry', 'quizaccess_case'),
            get_string('telemetry_label', 'quizaccess_case')
        );
        $mform->setDefault('casetelemetry', (int) get_config('quizaccess_case', 'telemetry'));
        $mform->addHelpButton('casetelemetry', 'telemetry', 'quizaccess_case');
        $mform->addElement(
            'advcheckbox',
            'caseevidence',
            get_string('evidence', 'quizaccess_case'),
            get_string('evidence_label', 'quizaccess_case')
        );
        $mform->setDefault('caseevidence', 1);
        $mform->addHelpButton('caseevidence', 'evidence', 'quizaccess_case');
        foreach (['casesplit', 'casetelemetry', 'caseevidence'] as $name) {
            $mform->hideIf($name, 'caseenabled');
        }
        $allowed = watermark::allowed();
        $mform->addElement(
            'advcheckbox',
            'casewatermark',
            get_string('watermark', 'quizaccess_case'),
            get_string($allowed ? 'watermark_label' : 'watermark_off', 'quizaccess_case')
        );
        $mform->setDefault('casewatermark', 1);
        $mform->addHelpButton('casewatermark', 'watermark', 'quizaccess_case');
        $cm = $quizform->get_coursemodule();
        $text = get_string('pageslater', 'quizaccess_case');
        if ($cm) {
            $url = new moodle_url('/mod/quiz/accessrule/case/pages.php', ['id' => $cm->id]);
            $text = html_writer::link($url, get_string('openpages', 'quizaccess_case'));
        }
        $mform->addElement('static', 'casepages', get_string('pages', 'quizaccess_case'), $text);
    }

    /**
     * Saves the settings. Quizzes made by web services and generators have no such fields.
     *
     * @param stdClass $quiz
     */
    public static function save_settings($quiz) {
        if (isset($quiz->caseenabled)) {
            settings_store::save((int) $quiz->id, [
                'enabled' => (int) !empty($quiz->caseenabled),
                'split' => (int) ($quiz->casesplit ?? 50),
                'telemetry' => (int) !empty($quiz->casetelemetry),
                'evidence' => (int) !empty($quiz->caseevidence),
                'watermark' => (int) !empty($quiz->casewatermark),
            ]);
        }
    }

    /**
     * Deletes everything about a quiz.
     *
     * @param stdClass $quiz
     */
    public static function delete_settings($quiz) {
        settings_store::delete((int) $quiz->id);
    }

    /**
     * Loads the settings with the quiz.
     *
     * @param int $quizid
     * @return array
     */
    public static function get_settings_sql($quizid) {
        return [
            'qacase.enabled AS caseenabled, qacase.split AS casesplit, qacase.telemetry AS casetelemetry, ' .
                'qacase.evidence AS caseevidence, qacase.watermark AS casewatermark',
            'LEFT JOIN {quizaccess_case_settings} qacase ON qacase.quizid = quiz.id',
            [],
        ];
    }

    /**
     * Tells learners about time limits and measuring, and gives teachers their links.
     *
     * @return string[]
     */
    public function description() {
        $messages = [];
        $rules = page_rules::of_quiz((int) $this->quiz->id);
        if (array_filter(array_column($rules, 'timelimit'))) {
            $messages[] = get_string('description_time', 'quizaccess_case');
        }
        if (array_filter(array_column($rules, 'lockonleave'))) {
            $messages[] = get_string('description_lock', 'quizaccess_case');
        }
        if (config::telemetry($this->quiz)) {
            $messages[] = get_string('description_telemetry', 'quizaccess_case');
        }
        $links = [];
        $context = $this->quizobj->get_context();
        foreach (['pages' => 'mod/quiz:manage', 'report' => 'quizaccess/case:viewtelemetry'] as $page => $capability) {
            if (has_capability($capability, $context)) {
                $url = new moodle_url("/mod/quiz/accessrule/case/$page.php", ['id' => $this->quizobj->get_cmid()]);
                $links[] = html_writer::link($url, get_string($page, 'quizaccess_case'));
            }
        }
        if ($links) {
            $messages[] = implode(' | ', $links);
        }
        return $messages;
    }

    /**
     * Keeps web services out of quizzes with page rules.
     *
     * The services hand out and take answers for all pages at once, without any page being opened. A time limit or a lock would
     * mean nothing there.
     *
     * @return string|false
     */
    public function prevent_access() {
        $closed = guard::is_service() && page_rules::strict((int) $this->quiz->id);
        return $closed ? get_string('browseronly', 'quizaccess_case') : false;
    }

    /**
     * The service that saves answers never asks prevent_access(). It does ask for the check that comes before an attempt, so the
     * refusal is given there too.
     *
     * @param int|null $attemptid
     * @return bool
     */
    public function is_preflight_check_required($attemptid) {
        return (bool) $this->prevent_access();
    }

    /**
     * Refuses web services. Nothing they send can satisfy this check.
     *
     * @param array $data
     * @param array $files
     * @param array $errors
     * @param int|null $attemptid
     * @return array
     */
    public function validate_preflight_check($data, $files, $errors, $attemptid) {
        $message = $this->prevent_access();
        return $message ? ['case' => $message] + $errors : $errors;
    }

    /**
     * Checks the settings of a quiz. Rules that come back while learners work would close pages that are open on their screens.
     *
     * @param array $errors
     * @param array $data
     * @param array $files
     * @param mod_quiz_mod_form $quizform
     * @return array
     */
    public static function validate_settings_form_fields(array $errors, array $data, $files, mod_quiz_mod_form $quizform) {
        $quizid = (int) ($data['instance'] ?? 0);
        if ($quizid && !empty($data['caseenabled']) && page_rules::strict($quizid) && page_rules::running($quizid)) {
            $before = settings_store::enabled($quizid);
            if (!$before) {
                $errors['caseenabled'] = get_string('error_running', 'quizaccess_case');
            }
        }
        return $errors;
    }

    /**
     * Opens a page of the attempt, or sends the learner to the next one that is open.
     *
     * @param moodle_page $page
     */
    public function setup_attempt_page($page) {
        workspace::setup($page, $this->quizobj);
    }
}
