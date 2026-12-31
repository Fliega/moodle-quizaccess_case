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

/**
 * Puts the values of an exhibit into the questions next to it, so that {{sodium}} is the same number on both sides.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_values {
    /**
     * Starts to replace. The page is printed later, so its output is caught.
     *
     * @param quiz_attempt $attempt
     * @param int $last Last slot of the page
     */
    public static function replace(quiz_attempt $attempt, int $last): void {
        $values = [];
        foreach (workspace::exhibits($attempt, $attempt->get_slots()) as $slot) {
            if ($slot <= $last) {
                $qa = $attempt->get_question_attempt($slot);
                $values = $qa->get_question()->values($qa) + $values;
            }
        }
        if ($values && !PHPUNIT_TEST) {
            ob_start(static fn(string $html): string => self::fill($html, $values));
        }
    }

    /**
     * Replaces the names in a page. Only names of this exhibit are touched, never what is inside of a tag, a script or an answer
     * in a text field.
     *
     * @param string $html
     * @param string[] $values
     * @return string
     */
    public static function fill(string $html, array $values): string {
        if (strpos($html, '{{') === false) {
            return $html;
        }
        $names = implode('|', array_map(static fn($name): string => preg_quote($name, '~'), array_keys($values)));
        $result = preg_replace_callback(
            '~<(textarea|script|style)\b.*?</\1\s*>|<!--.*?-->|<[a-z/][^>]*+>|\{\{\s*(' . $names . ')\s*\}\}~is',
            static fn(array $match): string => isset($match[2]) ? s($values[$match[2]] ?? $match[0]) : $match[0],
            $html
        );
        return $result ?? $html;
    }
}
