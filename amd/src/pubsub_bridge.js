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
 * Links in questions that lead to a place in the exhibit.
 *
 * The address "#exhibit-2-sodium" opens the second tab at the row "sodium". Teachers can write it in every editor. The attributes
 * data-qacase-tab and data-qacase-anchor do the same, but the editor removes them for people without trusted content.
 *
 * @module     quizaccess_case/pubsub_bridge
 * @module     quizaccess_case/pubsub_bridge
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Place that a link names.
 *
 * @param {HTMLElement} link
 * @returns {{tab: String, anchor: String}|null}
 */
export const parse = (link) => {
    if (link.dataset.qacaseTab) {
        return {tab: link.dataset.qacaseTab, anchor: link.dataset.qacaseAnchor || ''};
    }
    const match = (link.getAttribute('href') || '').match(/#exhibit-([a-z0-9]+)(?:-([\w.-]+))?$/i);
    return match ? {tab: match[1], anchor: match[2] || ''} : null;
};

/**
 * Calls back for each click on such a link.
 *
 * @param {Function} go Receives the link and the place
 */
export const listen = (go) => {
    document.addEventListener('click', (event) => {
        const link = event.target.closest?.('.que [data-qacase-tab], .que a[href*="#exhibit-"]');
        const target = link && parse(link);
        if (target) {
            event.preventDefault();
            go(link, target);
        }
    });
};
