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
 * Settings of the Exhibit question type and the Case rule, in one place.
 *
 * @package    quizaccess_case
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('modsettingsquizcat', new admin_category('exhibitsuite', new lang_string('suite', 'quizaccess_case')));

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_case/enabled',
        new lang_string('siteenabled', 'quizaccess_case'),
        new lang_string('siteenabled_desc', 'quizaccess_case'),
        1
    ));
    $settings->add(new admin_setting_configtext(
        'quizaccess_case/grace',
        new lang_string('grace', 'quizaccess_case'),
        new lang_string('grace_desc', 'quizaccess_case'),
        30,
        '/^(\d|[1-9]\d|1[01]\d|120)$/',
        5
    ));
    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_case/telemetry',
        new lang_string('telemetrydefault', 'quizaccess_case'),
        new lang_string('telemetrydefault_desc', 'quizaccess_case'),
        1
    ));
}

$ADMIN->add('exhibitsuite', $settings);
$settings = null;
