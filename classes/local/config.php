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

use stdClass;

/**
 * Settings of the site.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** Longest time limit of a page in seconds. */
    public const MAX_LIMIT = DAYSECS;

    /**
     * Whether the rule is switched on for the site.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return (bool) get_config('quizaccess_case', 'enabled');
    }

    /**
     * Seconds after the end of a page in which answers that were on their way are still taken.
     *
     * @return int
     */
    public static function grace(): int {
        $grace = get_config('quizaccess_case', 'grace');
        return $grace === false ? 10 : min(120, max(0, (int) $grace));
    }

    /**
     * Whether reading times are measured in a quiz. A quiz that was never saved follows the site.
     *
     * @param stdClass $quiz
     * @return bool
     */
    public static function telemetry(stdClass $quiz): bool {
        return (bool) ($quiz->casetelemetry ?? get_config('quizaccess_case', 'telemetry'));
    }
}
