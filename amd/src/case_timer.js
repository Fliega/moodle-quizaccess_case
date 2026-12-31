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
 * Counts down the time of a page.
 *
 * The server knows when the page was opened and refuses late answers. This clock only shows the time and goes on in good time.
 *
 * @module     quizaccess_case/case_timer
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {Number[]} Seconds left at which screen readers are told. */
const WARNINGS = [300, 60, 10];

/**
 * Seconds as 1:05 or 1:00:05.
 *
 * @param {Number} seconds
 * @returns {String}
 */
const format = (seconds) => {
    const parts = [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60];
    const [hours, minutes, rest] = parts;
    const tail = String(rest).padStart(2, '0');
    return hours ? `${hours}:${String(minutes).padStart(2, '0')}:${tail}` : `${minutes}:${tail}`;
};

/**
 * Whether Moodle answers. Any answer in the right form will do, also "you are not logged in": then the quiz itself reacts.
 *
 * @returns {Promise<Boolean>}
 */
const reachable = async() => {
    const stop = new AbortController();
    const limit = setTimeout(() => stop.abort(), 8000);
    try {
        const response = await fetch(`${M.cfg.wwwroot}/lib/ajax/service.php?sesskey=${M.cfg.sesskey}&nosessionupdate=1`, {
            method: 'POST',
            body: JSON.stringify([{index: 0, methodname: 'core_session_time_remaining', args: {}}]),
            signal: stop.signal,
        });
        return response.ok && Array.isArray(await response.json());
    } catch (error) {
        return false;
    } finally {
        clearTimeout(limit);
    }
};

/**
 * Leaves the page with the button of the quiz, the same way as a click. Offline rules see a normal page change.
 *
 * Without a connection the browser would replace the page and its answers by an error message, so it waits for the server.
 *
 * @param {HTMLFormElement} form
 * @param {Function} waiting Called when the server does not answer
 */
const leave = async(form, waiting) => {
    const button = form.querySelector('[name="next"]');
    if (!button) {
        return;
    }
    while (!await reachable()) {
        waiting();
        await new Promise((resolve) => setTimeout(resolve, 3000));
    }
    button.disabled = false;
    button.click();
};

/**
 * Starts the clock.
 *
 * @param {Object} options
 * @param {HTMLElement} options.bar
 * @param {HTMLFormElement} options.form
 * @param {HTMLElement} options.pane Questions, closed when the time is over
 * @param {Number} options.left Seconds left when the server wrote the page
 * @param {Object} options.texts
 */
export const start = ({bar, form, pane, left, texts}) => {
    // Counted from the moment the page was asked for: a slow server or connection takes away from the time on the screen, not
    // from the tolerance on the server.
    const [entry] = performance.getEntriesByType('navigation');
    const spent = entry?.requestStart ? performance.now() - entry.requestStart : 0;
    const end = Date.now() - spent + left * 1000;
    const box = document.createElement('div');
    box.className = 'qacase-timer';
    box.setAttribute('role', 'timer');
    const icon = document.createElement('i');
    icon.className = 'fa fa-clock';
    icon.setAttribute('aria-hidden', 'true');
    const label = document.createElement('span');
    label.textContent = texts.timeleft;
    const time = document.createElement('strong');
    box.append(icon, label, ' ', time);
    const status = document.createElement('div');
    status.className = 'qacase-sr';
    status.setAttribute('role', 'status');
    bar.append(box, status);
    let last = Infinity;
    let clock = 0;
    const tick = () => {
        const rest = Math.max(0, Math.ceil((end - Date.now()) / 1000));
        time.textContent = format(rest);
        box.classList.toggle('qacase-timer-soon', rest <= 60);
        const warning = WARNINGS.filter((limit) => rest <= limit && last > limit).pop();
        if (warning && last !== Infinity && rest) {
            status.textContent = texts.timewarning.replace('{time}', format(warning));
        }
        last = rest;
        if (!rest) {
            clearInterval(clock);
            label.textContent = texts.timeover;
            time.textContent = '';
            status.textContent = texts.timeover;
            pane.inert = true;
            leave(form, () => {
                label.textContent = texts.noconnection;
                status.textContent = texts.noconnection;
            });
        }
    };
    clock = setInterval(tick, 250);
    tick();
};
