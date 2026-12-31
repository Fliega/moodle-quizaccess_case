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
use quizaccess_case\local\page_rules;
use renderable;
use renderer_base;
use templatable;

/**
 * The pages of a quiz with their rules.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pages implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param quiz_settings $quizobj
     */
    public function __construct(
        /** @var quiz_settings Quiz */
        private quiz_settings $quizobj
    ) {
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $structure = $this->quizobj->get_structure();
        $rules = page_rules::of_quiz((int) $this->quizobj->get_quizid());
        $context = $this->quizobj->get_context();
        $pages = [];
        $exhibit = '';
        $own = [];
        foreach ($structure->get_slots() as $slot) {
            $number = (int) $slot->page;
            $type = $structure->get_question_type_for_slot($slot->slot);
            $name = $structure->get_question_in_slot($slot->slot)->name;
            $name = format_string($name, true, ['context' => $context, 'escape' => false]);
            $pages[$number] ??= [
                'number' => $number,
                'questions' => [],
                'seconds' => 0,
                'lock' => false,
                'keep' => false,
                'cankeep' => false,
                'keepname' => $exhibit,
            ];
            $rule = $rules[$slot->slot] ?? null;
            if ($rule) {
                $pages[$number]['seconds'] = (int) $rule->timelimit;
                $pages[$number]['lock'] = (bool) $rule->lockonleave;
                $pages[$number]['keep'] = (bool) $rule->keepexhibit;
            }
            if ($type === 'exhibit') {
                $exhibit = $name;
                $own[$number] = true;
            }
            $pages[$number]['questions'][] = [
                'number' => $structure->get_displayed_number_for_slot($slot->slot),
                'name' => $name,
                'exhibit' => $type === 'exhibit',
            ];
        }
        foreach ($pages as $number => $page) {
            $pages[$number]['minutes'] = $page['seconds'] ? round($page['seconds'] / 60, 2) : '';
            $pages[$number]['ruled'] = $page['seconds'] || $page['lock'] || $page['keep'];
            $pages[$number]['cankeep'] = $page['keepname'] !== '' && empty($own[$number]);
        }
        $shuffled = array_filter($structure->get_sections(), static fn($section): bool => (bool) $section->shufflequestions);
        $limited = array_filter(array_column($pages, 'seconds'));
        return [
            'id' => 'qacase-pages',
            'extratime' => $limited && !$this->quizobj->get_quiz()->timelimit,
            'cmid' => (int) $this->quizobj->get_cmid(),
            'notice' => $shuffled ? get_string('shuffled', 'quizaccess_case') : '',
            'pages' => array_values($pages),
            'several' => count($pages) > 1,
        ];
    }
}
