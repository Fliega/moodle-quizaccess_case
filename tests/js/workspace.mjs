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
 * A page of a quiz with an exhibit beside its questions, for the tests.
 *
 * @module     quizaccess_case/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {load, page, settle, stub} from './kit/moodle.mjs';

/** What the reader has selected, as qtype_exhibit reports it. */
export const reader = {passages: []};

/** Stands in for the modules of qtype_exhibit. Wrong arguments fail here as they do there. */
export const exhibits = () => {
    reader.passages = [];
    stub('qtype_exhibit/highlighter', {
        selected: (root) => {
            root.querySelectorAll('[data-qexh-text]');
            return reader.passages;
        },
        paint: (region, list, name) => {
            const text = region.textContent;
            region.replaceChildren(...list.map(({s, e, k}) => {
                const mark = document.createElement('mark');
                mark.className = `${name} ${name}-${k}`;
                mark.textContent = text.slice(s, e);
                return mark;
            }));
        },
    });
    stub('qtype_exhibit/exhibit_tabs', {show: async(element, drawn) => element.querySelectorAll('[data-late]').forEach(drawn)});
};

/**
 * One question.
 *
 * @param {Number} slot
 * @param {String} [kind]
 * @param {String} [html]
 * @returns {String}
 */
export const question = (slot, kind = 'essay', html = '<textarea></textarea>') =>
    `<div class="que ${kind}" id="question-7-${slot}"><div class="content">${html}</div></div>`;

/**
 * Opens a page of the quiz.
 *
 * @param {Object} [config]
 * @param {Object} [options]
 * @param {String} [options.questions]
 * @param {String} [options.earlier] Exhibit of an earlier page
 * @param {String} [options.form] Opening tag around the questions
 * @param {String} [options.url]
 * @returns {Promise<Object>}
 */
export const start = async(config = {}, {questions = question(1, 'exhibit', 'Chart') + question(2) + question(3), earlier = '',
    form = '<form id="responseform">', url = 'https://moodle.test/mod/quiz/attempt.php?attempt=5'} = {}) => {
    page(`<div role="main">${form}<div>${questions}<input type="hidden" name="slots" value="2,3">
        <input type="submit" name="next" value="Next page"></div>${form.startsWith('<form') ? '</form>' : '</div>'}
        <div id="qacase-data" hidden>${earlier}</div></div>`, {url});
    exhibits();
    document.getElementById('qacase-data').dataset.config = JSON.stringify({cmid: 9, usage: 7, split: 50, lock: false, left: null,
        exhibits: [{slot: 1, name: 'Ann Lee, 64'}], ...config});
    await (await load('workspace')).init();
    await settle();
    return {
        root: document.querySelector('.qacase'),
        node: (slot) => document.getElementById(`question-7-${slot}`),
        button: (label) => [...document.querySelectorAll('button')].find((one) => one.textContent === label),
        next: document.querySelector('[name="next"]'),
    };
};
