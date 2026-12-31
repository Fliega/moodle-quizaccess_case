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
 * Saves the rules of the pages as soon as they are changed.
 *
 * @module     quizaccess_case/pages
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call} from 'core/ajax';
import {exception} from 'core/notification';
import Pending from 'core/pending';
import {getString} from 'core/str';
import {add as toast} from 'core/toast';
import {prepare, tell} from 'quizaccess_case/failure';

/**
 * Reads a card.
 *
 * @param {HTMLElement} card
 * @returns {Object}
 */
const read = (card) => {
    const minutes = Math.min(1440, Math.max(0, Number(card.querySelector('[name="minutes"]').value) || 0));
    return {
        // Less than a second would be saved as no limit.
        minutes: Math.round(minutes * 60) ? minutes : 0,
        lock: card.querySelector('[name="lock"]').checked,
        keep: Boolean(card.querySelector('[name="keep"]')?.checked),
    };
};

/**
 * Shows values in a card.
 *
 * @param {HTMLElement} card
 * @param {Object} values
 */
const show = (card, values) => {
    card.querySelector('[name="minutes"]').value = values.minutes || '';
    card.querySelector('[name="lock"]').checked = values.lock;
    const keep = card.querySelector('[name="keep"]');
    if (keep) {
        keep.checked = values.keep;
    }
};

/**
 * Starts the page.
 *
 * @param {String} id
 * @param {Number} cmid
 */
export const init = (id, cmid) => {
    prepare();
    const root = document.getElementById(id);
    // What the server has. A refused change must not stay on the page, else it looks as if it counted.
    const stored = new Map([...root.querySelectorAll('[data-page]')].map((card) => [card, read(card)]));
    const send = async(cards) => {
        const sent = cards.map(read);
        const saved = await Promise.allSettled(call(cards.map((card, index) => {
            const {minutes, lock, keep} = sent[index];
            return {
                methodname: 'quizaccess_case_save_page',
                args: {
                    cmid,
                    page: Number(card.dataset.page),
                    timelimit: Math.round(minutes * 60),
                    lockonleave: lock,
                    keepexhibit: keep,
                },
            };
        }), true, true, false, 20000).map((request) => Promise.resolve(request)));
        cards.forEach((card, index) => {
            if (saved[index].status === 'fulfilled') {
                stored.set(card, sent[index]);
            } else {
                show(card, stored.get(card));
            }
            const {minutes, lock, keep} = stored.get(card);
            card.classList.toggle('qacase-card-ruled', Boolean(minutes) || lock || keep);
        });
        const failed = saved.find((result) => result.status === 'rejected');
        if (failed) {
            await tell(failed.reason);
        } else {
            toast(await getString('changessaved'));
        }
    };
    // One request after the other. Two at once could arrive in the wrong order, and the older values would win.
    let queue = Promise.resolve();
    const save = (cards) => {
        const pending = new Pending('quizaccess_case/pages');
        queue = queue.then(() => send(cards)).catch(exception).finally(() => pending.resolve());
    };
    root.addEventListener('change', (event) => {
        const card = event.target.closest('[data-page]');
        if (card) {
            // A value out of range is corrected at once, so that the page shows what is saved.
            show(card, read(card));
            save([card]);
        }
    });
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action="all"]');
        if (button) {
            const {minutes, lock} = read(button.closest('[data-page]'));
            const cards = [...root.querySelectorAll('[data-page]')];
            cards.forEach((card) => {
                card.querySelector('[name="minutes"]').value = minutes || '';
                card.querySelector('[name="lock"]').checked = lock;
            });
            save(cards);
        }
    });
};
