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
 * What teachers save: the rules of the pages and the evidence, with a server that fails.
 *
 * @module     quizaccess_case/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {mock, test} from 'node:test';
import {choose, load, page, refusal, seen, server, settle, template, texts} from './kit/moodle.mjs';
import {reader, start} from './workspace.mjs';

const card = (number, more = {}) => ({number, questions: [{name: 'Sodium & more', number, exhibit: false}], minutes: '', lock: false, keep: false,
    cankeep: number > 1, keepname: 'Ann Lee, 64', several: true, ruled: false, ...more});

/**
 * Opens the page with the rules.
 *
 * @returns {Promise<Object>}
 */
const rules = async() => {
    page(template('pages', {id: 'pages', cmid: 9, pages: [card(1, {minutes: 10, ruled: true}), card(2), card(3)]}));
    (await load('pages')).init('pages', 9);
    const cards = [...document.querySelectorAll('[data-page]')];
    return {cards, field: (index, name) => cards[index].querySelector(`[name="${name}"]`), sent: () => server.requests.map((one) => one.args)};
};

test('A change is saved at once, minutes as seconds', async() => {
    const {cards, field, sent} = await rules();
    server.answers({quizaccess_case_save_page: null});
    choose(field(1, 'minutes'), '1.5');
    await settle();
    assert.deepEqual(sent(), [{cmid: 9, page: 2, timelimit: 90, lockonleave: false, keepexhibit: false}]);
    assert.ok(cards[1].classList.contains('qacase-card-ruled'));
    assert.deepEqual(seen.toasts, [{message: '[changessaved, core]', type: 'info'}]);
});

for (const [typed, shown, seconds] of [['-5', '', 0], ['5000', '1440', 86400], ['0.001', '', 0]]) {
    test(`${typed} minutes become what the page then shows`, async() => {
        const {field, sent} = await rules();
        server.answers({quizaccess_case_save_page: null});
        choose(field(1, 'minutes'), typed);
        assert.equal(String(field(1, 'minutes').value), shown);
        await settle();
        assert.equal(sent()[0].timelimit, seconds);
    });
}

test('Changes are sent one after the other', async() => {
    const {field, sent} = await rules();
    let arrive;
    server.answers({quizaccess_case_save_page: () => new Promise((resolve) => {
        arrive = () => resolve(null);
    })});
    choose(field(1, 'minutes'), '5');
    field(1, 'lock').click();
    await settle();
    assert.equal(sent().length, 1);
    arrive();
    await settle();
    assert.deepEqual(sent()[1], {cmid: 9, page: 2, timelimit: 300, lockonleave: true, keepexhibit: false});
    arrive();
    await settle();
    assert.equal(seen.pending.length, 0);
});

test('"Use for all pages" copies time and lock, and leaves the exhibits of the pages alone', async() => {
    const {cards, field, sent} = await rules();
    server.answers({quizaccess_case_save_page: null});
    field(2, 'keep').click();
    await settle();
    cards[0].querySelector('[data-action="all"]').click();
    await settle();
    assert.deepEqual(sent().slice(1).map((one) => [one.page, one.timelimit, one.keepexhibit]), [[1, 600, false], [2, 600, false], [3, 600, true]]);
});

for (const state of ['refused', 'down', 'garbage']) {
    test(`Server ${state}: the page shows what is stored and says that nothing was saved`, async() => {
        const {cards, field} = await rules();
        server.state = state;
        choose(field(0, 'minutes'), '45');
        await settle();
        assert.equal(String(field(0, 'minutes').value), '10');
        assert.ok(cards[0].classList.contains('qacase-card-ruled'));
        assert.deepEqual(seen.alerts.map((one) => one.message), [texts.notsaved]);
        assert.deepEqual([seen.toasts.length, seen.exceptions.length, seen.pending.length], [0, 0, 0]);
    });
}

test('A server that never answers does not block the next change', async(t) => {
    mock.timers.enable({apis: ['setTimeout']});
    t.after(() => mock.timers.reset());
    const {field, sent} = await rules();
    server.state = 'hanging';
    choose(field(1, 'minutes'), '5');
    await settle();
    mock.timers.tick(20000);
    await settle();
    assert.equal(seen.alerts[0].message, texts.notsaved);
    server.state = 'ok';
    server.answers({quizaccess_case_save_page: null});
    choose(field(1, 'minutes'), '6');
    await settle();
    assert.equal(sent().at(-1).timelimit, 360);
    assert.equal(seen.pending.length, 0);
});

test('A refusal for people is shown with its own words', async() => {
    const {field} = await rules();
    server.answers({quizaccess_case_save_page: refusal('error_page', 'This page does not exist any more.')});
    field(1, 'lock').click();
    await settle();
    assert.equal(field(1, 'lock').checked, false);
    assert.equal(seen.alerts[0].message, 'This page does not exist any more.');
});

const PASSAGE = {t: 'chart', p: 0, s: 0, e: 6};

/**
 * Opens a review in which evidence can be set.
 *
 * @param {Object[]} [ranges]
 * @param {Object} [more]
 * @returns {Promise<Object>}
 */
const review = (ranges = [], more = {}) => start({evidence: {edit: true, max: 3, items: [{slot: 2, exhibit: 1, ranges}], ...more}});

test('A selected passage becomes evidence, once, also with two clicks', async() => {
    const quiz = await review();
    server.answers({quizaccess_case_save_evidence: null});
    const heard = [];
    seen.listeners['quizaccess_case:show_evidence'] = [(value) => heard.push(value)];
    assert.equal(quiz.button(texts.showevidence).hidden, true);
    reader.passages = [PASSAGE];
    quiz.button(texts.setevidence).click();
    quiz.button(texts.setevidence).click();
    await settle();
    assert.deepEqual(server.requests.map((one) => one.args), [{cmid: 9, slot: 2, exhibit: 1, ranges: JSON.stringify([PASSAGE])}]);
    quiz.button(texts.showevidence).click();
    assert.deepEqual(heard, [{slot: 1, usage: 7, ranges: [PASSAGE]}]);
});

test('Without a selection, or beyond the limit, nothing is sent', async() => {
    const quiz = await review([PASSAGE, {...PASSAGE, s: 7, e: 9}, {...PASSAGE, s: 10, e: 12}]);
    quiz.button(texts.setevidence).click();
    reader.passages = [{...PASSAGE, s: 20, e: 25}];
    quiz.button(texts.setevidence).click();
    await settle();
    assert.deepEqual(seen.toasts.map((one) => one.message), [texts.selectevidence, texts.evidencefull]);
    assert.equal(server.requests.length, 0);
});

test('Removed evidence hides its buttons and moves the focus', async() => {
    const quiz = await review([PASSAGE]);
    server.answers({quizaccess_case_save_evidence: null});
    const remove = quiz.button(texts.removeevidence);
    remove.focus();
    remove.click();
    await settle();
    assert.equal(remove.hidden, true);
    assert.equal(quiz.button(texts.showevidence).hidden, true);
    assert.ok(document.activeElement === quiz.button(texts.setevidence));
});

test('Evidence that was not saved is not shown as saved, and can be tried again', async() => {
    const quiz = await review();
    reader.passages = [PASSAGE];
    server.state = 'down';
    quiz.button(texts.setevidence).click();
    await settle();
    assert.equal(seen.alerts[0].message, texts.notsaved);
    assert.equal(quiz.button(texts.showevidence).hidden, true);
    server.state = 'ok';
    server.answers({quizaccess_case_save_evidence: null});
    quiz.button(texts.setevidence).click();
    await settle();
    assert.equal(quiz.button(texts.showevidence).hidden, false);
});

test('A learner in the review sees evidence and cannot change it', async() => {
    const quiz = await review([PASSAGE], {edit: false});
    assert.equal(quiz.button(texts.showevidence).hidden, false);
    assert.equal(quiz.button(texts.setevidence), undefined);
    assert.equal(quiz.button(texts.removeevidence), undefined);
});
