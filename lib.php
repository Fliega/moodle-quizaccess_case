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
 * Functions that Moodle looks for in this file.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_case\report\case_analytics;

/**
 * Sends a file of an exhibit to a teacher who looks at the reading report.
 *
 * @param context $previewcontext Context of the quiz
 * @param int $questionid
 * @param context $filecontext
 * @param string $filecomponent
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 */
function quizaccess_case_question_preview_pluginfile(
    $previewcontext,
    $questionid,
    $filecontext,
    $filecomponent,
    $filearea,
    $args,
    $forcedownload,
    $options = []
) {
    [$context, $course, $cm] = get_context_info_array($previewcontext->id);
    require_login($course, false, $cm);
    require_capability('quizaccess/case:viewtelemetry', $context);
    // Only files of exhibits that this quiz has shown to somebody. The address could name any file of the site.
    $own = $cm && $cm->modname === 'quiz' && $filecomponent === 'qtype_exhibit' && $filearea === 'files' &&
        (int) reset($args) === (int) $questionid && case_analytics::shows((int) $cm->instance, (int) $questionid);
    $file = $own ? get_file_storage()->get_file_by_hash(
        sha1("/{$filecontext->id}/{$filecomponent}/{$filearea}/" . implode('/', $args))
    ) : false;
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}
