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

namespace quizaccess_case\output;

use mod_quiz\quiz_settings;
use moodle_url;
use qtype_exhibit\local\variables;
use qtype_exhibit\output\tab_content;
use question_bank;
use quizaccess_case\report\case_analytics;
use renderable;
use renderer_base;
use templatable;

/**
 * Reading report of a quiz.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param quiz_settings $quizobj
     * @param case_analytics $analytics
     * @param string $cohort all, top or bottom
     * @param moodle_url $url
     */
    public function __construct(
        /** @var quiz_settings Quiz */
        private quiz_settings $quizobj,
        /** @var case_analytics Numbers */
        private case_analytics $analytics,
        /** @var string Whose marks are shown */
        private string $cohort,
        /** @var moodle_url This page */
        private moodle_url $url
    ) {
    }

    /**
     * Seconds as minutes and seconds.
     *
     * @param int|null $seconds
     * @return string
     */
    public static function time(?int $seconds): string {
        return $seconds === null ? '-' : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $tabs = $this->analytics->tabs();
        $longest = max(array_merge([1], array_column($tabs, 'median')));
        $cohorts = [];
        foreach ($this->analytics->has_quarters() ? ['all', 'top', 'bottom'] : ['all'] as $cohort) {
            $cohorts[] = [
                'name' => get_string("cohort_$cohort", 'quizaccess_case'),
                'url' => (new moodle_url($this->url, ['cohort' => $cohort]))->out(false),
                'active' => $cohort === $this->cohort,
            ];
        }
        $format = fn(array $row): array => array_merge($row, [
            'median' => self::time($row['median']),
            'top' => self::time($row['top']),
            'bottom' => self::time($row['bottom']),
        ]);
        return [
            'count' => $this->analytics->count(),
            'quarters' => $this->analytics->has_quarters(),
            'few' => $this->analytics->count() < case_analytics::MIN_GROUP,
            'tabs' => array_map(static fn(array $row): array => $format($row) + [
                'width' => (int) round((int) $row['median'] / $longest * 100),
                'unread' => $row['measured'] - $row['readers'],
            ], $tabs),
            'questions' => array_map(static fn(array $row): array => array_merge($format($row), [
                'first' => self::time($row['first']),
            ]), $this->analytics->questions()),
            'cansee' => has_capability('mod/quiz:viewreports', $this->quizobj->get_context()),
            'unusual' => $this->unusual(),
            'cohorts' => $cohorts,
            'heatmap' => json_encode((object) $this->analytics->heatmap($this->cohort)),
            'exhibit' => $this->exhibit($output),
        ];
    }

    /**
     * Unusual attempts with the names of the learners.
     *
     * @return array
     */
    private function unusual(): array {
        global $DB;
        $context = $this->quizobj->get_context();
        // Who had right answers, and how fast, is part of the results of the quiz.
        if (!has_capability('mod/quiz:viewreports', $context)) {
            return [];
        }
        $named = has_capability('quiz/grading:viewstudentnames', $context);
        $rows = array_slice($this->analytics->unusual(), 0, 100);
        $fields = 'id' . \core_user\fields::for_name()->get_sql()->selects;
        $users = $DB->get_records_list('user', 'id', array_column($rows, 'userid'), '', $fields);
        return array_map(static fn(array $row): array => [
            'name' => $named
                ? fullname($users[$row['userid']], has_capability('moodle/site:viewfullnames', $context))
                : get_string('attemptnumber', 'quizaccess_case', $row['attemptid']),
            // The review shows the name.
            'url' => $named ? (new moodle_url('/mod/quiz/review.php', ['attempt' => $row['attemptid']]))->out(false) : '',
            'reading' => self::time($row['reading']),
            'usual' => self::time($row['usual']),
            'quick' => $row['quick'],
            'unread' => $row['unread'],
        ], $rows);
    }

    /**
     * The tabs of the exhibit as a teacher sees them. Values that differ between learners appear as their names.
     *
     * @param renderer_base $output
     * @return array
     */
    private function exhibit(renderer_base $output): array {
        $id = $this->analytics->question_id();
        if (!$id) {
            return [];
        }
        $question = question_bank::load_question_data($id);
        $context = $this->quizobj->get_context();
        $names = array_column(variables::clean((string) $question->options->variables), 'name');
        $content = new tab_content(
            $output,
            static fn(string $text): string => question_rewrite_question_preview_urls(
                $text,
                $id,
                $question->contextid,
                'qtype_exhibit',
                'files',
                $id,
                $context->id,
                'quizaccess_case'
            ),
            array_combine($names, $names)
        );
        return array_values(array_map(static fn($tab): array => [
            'title' => format_string($tab->title, true, ['context' => $context, 'escape' => false]),
            'icon' => tab_content::icon($tab->contenttype),
            'html' => $content->render($tab),
        ], $question->options->tabs));
    }
}
