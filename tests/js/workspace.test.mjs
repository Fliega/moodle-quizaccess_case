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
 * Two panes: where exhibits and questions go, links into the exhibit, and the line between the panes.
 *
 * @module     quizaccess_case/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {key, load, modules, page, seen, send, settle, texts} from './kit/moodle.mjs';
import {exhibits, question, start} from './workspace.mjs';

for (const name of modules()) {
    test(`${name} loads and exports something`, async() => {
        page();
        exhibits();
        assert.ok(Object.keys(await load(name)).length);
    });
}

test('The exhibit goes to the left, the questions stay, and starting again changes nothing', async() => {
    const quiz = await start();
    const left = document.getElementById('qacase-exhibits');
    assert.ok(left.contains(quiz.node(1)));
    assert.ok(quiz.root.querySelector('.qacase-pane-right').contains(quiz.node(2)));
    await (await load('workspace')).init();
    assert.equal(document.querySelectorAll('.qacase-bar').length, 1);
    assert.equal(document.querySelector('[role="separator"]').getAttribute('aria-controls'), left.id);
});

test('An exhibit of an earlier page moves into the form, and its slot is saved from this page too', async() => {
    const quiz = await start({}, {questions: question(4), earlier: question(1, 'exhibit', '<input name="q7:1_scratchpad" value="My notes">')});
    assert.ok(quiz.root.contains(quiz.node(1)));
    assert.equal(document.querySelector('[name="slots"]').value, '2,3,1');
    assert.equal(document.querySelector('[name="q7:1_scratchpad"]').form.id, 'responseform');
});

test('A page without an exhibit gets no panes', async() => {
    const quiz = await start({exhibits: [], lock: true}, {questions: question(2)});
    assert.ok(document.getElementById('qacase-exhibits') === null);
    assert.equal(quiz.root.querySelector('.qacase-note').textContent, texts.lock);
});

test('A review without a form gets a box for its questions', async() => {
    const quiz = await start({}, {form: '<div>'});
    assert.ok(quiz.root.contains(quiz.node(3)));
    assert.ok(document.getElementById('qacase-exhibits').contains(quiz.node(1)));
});

const TWO = {exhibits: [{slot: 1, name: 'Ann Lee, 64'}, {slot: 3, name: '<img src=x onerror=alert(1)> & Co'}]};
const PAGE = {questions: question(1, 'exhibit', 'A') + question(2, 'essay', '<a href="#exhibit-labs">Labs</a>')
    + question(3, 'exhibit', 'B') + question(4, 'essay', '<a href="https://moodle.test/x#exhibit-ecg-part.2"><b>ECG</b></a><a id="other" href="#top">Top</a>')};

test('With two exhibits one is shown at a time, and names stay text', async() => {
    const quiz = await start(TWO, PAGE);
    assert.equal(quiz.node(3).classList.contains('qacase-away'), true);
    const second = quiz.button(TWO.exhibits[1].name);
    second.click();
    assert.deepEqual([1, 3].map((slot) => quiz.node(slot).classList.contains('qacase-away')), [true, false]);
    assert.equal(second.getAttribute('aria-pressed'), 'true');
    assert.ok(document.querySelector('img') === null);
});

test('A link in a question opens the place in the exhibit before that question', async() => {
    const quiz = await start(TWO, PAGE);
    const heard = [];
    seen.listeners['quizaccess_case:focus_exhibit'] = [(value) => heard.push(value)];
    quiz.button(texts.questions).click();
    assert.equal(send(quiz.node(4).querySelector('b'), 'click'), false);
    assert.deepEqual(heard, [{tab: 'ecg', anchor: 'part.2', slot: 3, usage: 7}]);
    assert.equal(quiz.node(3).classList.contains('qacase-away'), false);
    assert.equal(quiz.root.classList.contains('qacase-on-questions'), false);
    quiz.node(2).querySelector('a').click();
    assert.deepEqual(heard[1], {tab: 'labs', anchor: '', slot: 1, usage: 7});
    document.getElementById('other').click();
    assert.equal(heard.length, 2);
});

test('On a narrow page one button shows the exhibit and one the questions', async() => {
    const quiz = await start();
    assert.equal(quiz.root.classList.contains('qacase-narrow'), true);
    assert.equal(quiz.button(texts.exhibit).getAttribute('aria-pressed'), 'true');
    quiz.button(texts.questions).click();
    assert.equal(quiz.button(texts.questions).getAttribute('aria-pressed'), 'true');
    assert.equal(quiz.button(texts.exhibit).getAttribute('aria-pressed'), 'false');
    assert.equal(quiz.root.classList.contains('qacase-on-questions'), true);
});

test('A link to one question starts on the questions', async() => {
    const quiz = await start({}, {url: 'https://moodle.test/mod/quiz/review.php?attempt=5#question-7-2'});
    assert.equal(quiz.root.classList.contains('qacase-on-questions'), true);
});

/**
 * The line between the panes.
 *
 * @param {Object} [options]
 * @returns {Promise<Object>}
 */
const line = async({dir = 'ltr', kept = null} = {}) => {
    page(`<div id="root" dir="${dir}"></div>`);
    if (kept !== null) {
        window.sessionStorage.setItem('case-9', kept);
    }
    const root = document.getElementById('root');
    root.box = {x: 100, y: 0, width: 1000, height: 500};
    const element = (await load('splitter')).make(root, {width: 50, key: 'case-9', label: 'Width'});
    root.append(element);
    return {root, element, now: () => Number(element.getAttribute('aria-valuenow'))};
};

test('The line moves with the keyboard and stops at its limits', async() => {
    const {element, now} = await line();
    key(element, 'ArrowRight');
    assert.equal(now(), 52);
    key(element, 'ArrowLeft', {shiftKey: true});
    assert.equal(now(), 42);
    key(element, 'End');
    const most = now();
    key(element, 'ArrowRight');
    assert.equal(now(), most);
    key(element, 'Enter');
    assert.equal(now(), 50);
    assert.equal(String(window.sessionStorage.getItem('case-9')), '50');
});

test('From right to left the arrows and the pointer are mirrored', async() => {
    const {element, now} = await line({dir: 'rtl'});
    key(element, 'ArrowRight');
    assert.equal(now(), 48);
    send(element, 'pointerdown', {button: 0, pointerId: 3});
    send(element, 'pointermove', {clientX: 500, pointerId: 3});
    assert.equal(now(), 60);
});

test('Only the finger that took the line moves it', async() => {
    const {root, element, now} = await line();
    send(element, 'pointermove', {clientX: 500, pointerId: 3});
    assert.equal(now(), 50);
    send(element, 'pointerdown', {button: 0, pointerId: 3});
    send(element, 'pointermove', {clientX: 500, pointerId: 3});
    assert.equal(now(), 40);
    assert.ok(root.classList.contains('qacase-dragging'));
    send(element, 'pointerup', {pointerId: 3});
    assert.equal(root.classList.contains('qacase-dragging'), false);
});

test('The width of the last page is kept, and a damaged one is ignored', async() => {
    assert.equal((await line({kept: '38'})).now(), 38);
    assert.equal((await line({kept: 'wide'})).now(), 50);
});

test('A browser without storage still moves the line', async() => {
    const {element, now} = await line();
    window.sessionStorage.setItem = () => {
        throw new Error('QuotaExceededError');
    };
    key(element, 'ArrowRight');
    assert.equal(now(), 52);
});

test('The heatmap colours texts now and those of later pages, and says the share in words', async() => {
    page(`<div id="heat"><p data-qexh-text="chart" data-page="0">Sodium is low</p>
        <div class="qacase-heat-tab"><p data-late data-qexh-text="scan" data-page="2">Lung</p></div></div>`);
    exhibits();
    const root = document.getElementById('heat');
    root.dataset.heatmap = JSON.stringify({'chart/0': [{s: 0, e: 6, share: 75}], 'scan/2': [{s: 0, e: 4, share: 25}]});
    const {init} = await load('heatmap');
    await init('heat');
    await init('nothing');
    await settle();
    assert.deepEqual([...root.querySelectorAll('mark')].map((mark) => [mark.textContent, String(mark.style.getPropertyValue('--qacase-share')),
        /\d+/.exec(mark.title)[0]]), [['Sodium', '75', '75'], ['Lung', '25', '25']]);
    assert.equal(root.dataset.ready, '1');
});
