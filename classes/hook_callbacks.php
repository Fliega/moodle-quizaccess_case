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

namespace quizaccess_case;

use core\hook\after_config;
use core\hook\output\before_footer_html_generation;
use core\notification;
use quizaccess_case\local\guard;
use quizaccess_case\local\workspace;

/**
 * Callbacks of hooks.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /** Pages of the quiz that take answers. */
    private const SCRIPTS = ['processattempt.php', 'autosave.ajax.php'];

    /**
     * Takes answers of closed pages out of a request.
     *
     * This runs on every page of the site, so everything but the two pages leaves at the first line. There is no other place: the
     * quiz asks its access rules before it shows a page, but not before it saves answers.
     *
     * @param after_config $hook
     */
    public static function after_config(after_config $hook): void {
        global $CFG;
        // The files that PHP has loaded decide, not the address: "processattempt.php/x" runs the same file.
        $folder = realpath("$CFG->dirroot/mod/quiz") . DIRECTORY_SEPARATOR;
        $loaded = array_intersect([$folder . self::SCRIPTS[0], $folder . self::SCRIPTS[1]], get_included_files());
        if (!$loaded) {
            return;
        }
        if (during_initial_install() || !get_config('quizaccess_case', 'version')) {
            return;
        }
        // The moment the request arrived counts. On a busy server the learner may have waited for a while already.
        $refused = guard::filter_request(optional_param('attempt', 0, PARAM_INT), (int) ($_SERVER['REQUEST_TIME'] ?? time()));
        if ($refused && isset($loaded[0])) {
            notification::warning(get_string('answersrefused', 'quizaccess_case'));
        }
    }

    /**
     * Adds the data of the workspace to the pages of an attempt.
     *
     * @param before_footer_html_generation $hook
     */
    public static function before_footer(before_footer_html_generation $hook): void {
        $html = workspace::footer();
        if ($html !== '') {
            $hook->add_html($html);
        }
    }
}
