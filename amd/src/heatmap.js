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
 * Colours the passages of an exhibit by the share of readers who marked them.
 *
 * @module     quizaccess_case/heatmap
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {show} from 'qtype_exhibit/exhibit_tabs';
import {paint} from 'qtype_exhibit/highlighter';

/**
 * Starts the heatmap.
 *
 * @param {String} id
 */
export const init = async (id) => {
    const root = document.getElementById(id);
    if (!root) {
        return;
    }
    const data = JSON.parse(root.dataset.heatmap);
    const draw = (region) => {
        const pieces = data[`${region.dataset.qexhText}/${region.dataset.page}`] || [];
        paint(region, pieces.map((piece) => ({s: piece.s, e: piece.e, k: piece.share})), 'qacase-heat');
        region.querySelectorAll('.qacase-heat').forEach(async(mark) => {
            const share = Number(mark.className.match(/qacase-heat-(\d+)/)[1]);
            mark.style.setProperty('--qacase-share', share);
            // A colour alone says nothing to many people.
            mark.title = await getString('markedby', 'quizaccess_case', share);
        });
    };
    root.querySelectorAll('[data-qexh-text]').forEach(draw);
    await Promise.all([...root.querySelectorAll('.qacase-heat-tab')].map((tab) => show(tab, draw)));
    root.dataset.ready = '1';
};
