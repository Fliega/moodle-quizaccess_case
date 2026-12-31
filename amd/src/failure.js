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
 * Tells people that something was not saved, in words that help them.
 *
 * @module     quizaccess_case/failure
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {alert, exception} from 'core/notification';
import {prefetchString, prefetchStrings} from 'core/prefetch';
import {getString} from 'core/str';

/** @type {String[]} Refusals with a message written for people. */
const EXPECTED = ['error_evidence', 'error_page', 'error_running'];

/** Loads the texts early. Without a connection they could not be loaded when they are needed. */
export const prepare = () => {
    prefetchString('core', 'error');
    prefetchStrings('quizaccess_case', ['notsaved']);
};

/**
 * Shows why a request has failed.
 *
 * @param {Object|String} error
 */
export const tell = async(error) => {
    if (error?.errorcode && !EXPECTED.includes(error.errorcode)) {
        exception(error);
        return;
    }
    // Without a code the server has not answered. The error then holds only a technical word, or nothing.
    const text = error?.errorcode ? error.message : await getString('notsaved', 'quizaccess_case');
    await alert(await getString('error', 'core'), text);
};
