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
 * The time of a page: the clock, and leaving the page while the server does not answer.
 *
 * @module     quizaccess_case/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {seen, server, settle, texts, type} from './kit/moodle.mjs';
import {start} from './workspace.mjs';

beforeEach(() => mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1000000}));
afterEach(() => mock.timers.reset());

/**
 * Lets time pass, second by second.
 *
 * @param {Number} seconds
 */
const pass = async(seconds) => {
    for (let second = 0; second < seconds; second++) {
        mock.timers.tick(1000);
        await settle();
    }
};
const clock = () => document.querySelector('.qacase-timer strong').textContent;
const label = () => document.querySelector('.qacase-timer span').textContent;
const spoken = () => document.querySelector('.qacase-bar [role="status"]').textContent;

test('The clock shows minutes, and hours when there are some', async() => {
    await start({left: 3661});
    assert.equal(clock(), '1:01:01');
    await pass(2);
    assert.equal(clock(), '1:00:59');
    await start({left: 65});
    assert.equal(clock(), '1:05');
});

test('Screen readers hear a warning at one minute and ten seconds, not each second', async() => {
    await start({left: 63});
    assert.equal(spoken(), '');
    await pass(3);
    assert.match(spoken(), /1:00/);
    assert.ok(document.querySelector('.qacase-timer-soon'));
    await pass(20);
    assert.match(spoken(), /1:00/);
    await pass(30);
    assert.match(spoken(), /0:10/);
});

test('At the end the page is closed and saved once, with what was typed', async() => {
    const quiz = await start({left: 5});
    server.answers({core_session_time_remaining: {userid: 5, timeremaining: 900}});
    type(document.querySelector('textarea'), 'My answer');
    await pass(5);
    assert.equal(document.querySelector('.qacase-pane-right').inert, true);
    assert.equal(label(), texts.timeover);
    assert.equal(document.submitted.length, 1);
    assert.equal(document.querySelector('textarea').value, 'My answer');
    await pass(30);
    assert.equal(document.submitted.length, 1);
    assert.equal(quiz.next.disabled, false);
});

for (const state of ['refused', 'down', 'garbage', 'hanging']) {
    test(`Server ${state} when the time is over: the page stays until it answers again`, async() => {
        await start({left: 2});
        server.state = state;
        await pass(15);
        assert.equal(document.submitted.length, 0);
        assert.equal(label(), texts.noconnection);
        assert.equal(spoken(), texts.noconnection);
        await pass(30);
        assert.equal(document.submitted.length, 0);
        server.state = 'ok';
        server.answers({core_session_time_remaining: {userid: 5, timeremaining: 900}});
        await pass(12);
        assert.equal(document.submitted.length, 1);
    });
}

test('An ended login counts as an answer: the quiz itself asks for the sign-in', async() => {
    await start({left: 2});
    server.state = 'loggedout';
    await pass(3);
    assert.equal(document.submitted.length, 1);
    assert.deepEqual(seen.signin, []);
});

test('A computer that slept past the end closes the page at once', async() => {
    await start({left: 600});
    server.answers({core_session_time_remaining: {}});
    mock.timers.setTime(1000000 + 3600000);
    mock.timers.tick(250);
    await settle();
    assert.equal(label(), texts.timeover);
    assert.equal(document.submitted.length, 1);
});

test('A page whose time was over when it arrived is left as well', async() => {
    await start({left: 0});
    server.answers({core_session_time_remaining: {}});
    await pass(4);
    assert.equal(document.submitted.length, 1);
});

test('A page without a time limit has no clock', async() => {
    await start({left: null});
    assert.ok(document.querySelector('.qacase-timer') === null);
});
