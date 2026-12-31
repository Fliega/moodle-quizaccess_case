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
 * The line between the two panes. It can be dragged, moved with the arrow keys, and set back with a double click.
 *
 * @module     quizaccess_case/splitter
 * @module     quizaccess_case/splitter
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {Number[]} Smallest and largest width of the exhibit in percent. */
const LIMITS = [25, 75];

/**
 * Makes the line.
 *
 * @param {HTMLElement} root
 * @param {Object} options
 * @param {Number} options.width Width set by the teacher, in percent
 * @param {String} options.key Name under which this browser remembers the choice of the learner
 * @param {String} options.label
 * @returns {HTMLElement}
 */
export const make = (root, {width, key, label}) => {
    const line = document.createElement('div');
    line.className = 'qacase-splitter';
    line.tabIndex = 0;
    const attributes = {
        role: 'separator',
        'aria-orientation': 'vertical',
        'aria-label': label,
        'aria-valuemin': LIMITS[0],
        'aria-valuemax': LIMITS[1],
    };
    Object.entries(attributes).forEach(([name, value]) => line.setAttribute(name, value));
    let current = width;
    let frame = 0;
    const set = (value, keep = true) => {
        current = Math.round(Math.min(LIMITS[1], Math.max(LIMITS[0], value)));
        root.style.setProperty('--qacase-split', current);
        line.setAttribute('aria-valuenow', current);
        line.setAttribute('aria-valuetext', `${current}%`);
        // Graphs and drawing areas measure themselves again when the window changes.
        window.cancelAnimationFrame(frame);
        frame = window.requestAnimationFrame(() => window.dispatchEvent(new Event('resize')));
        if (keep) {
            try {
                window.sessionStorage.setItem(key, current);
            } catch (error) {
                // A browser without storage forgets the width on the next page.
            }
        }
    };
    const rtl = () => getComputedStyle(root).direction === 'rtl';
    line.addEventListener('pointerdown', (event) => {
        if (event.button === 0) {
            line.setPointerCapture(event.pointerId);
            root.classList.add('qacase-dragging');
        }
    });
    line.addEventListener('pointermove', (event) => {
        if (line.hasPointerCapture(event.pointerId)) {
            const box = root.getBoundingClientRect();
            const share = (event.clientX - box.left) / box.width * 100;
            set(rtl() ? 100 - share : share);
        }
    });
    ['pointerup', 'pointercancel', 'lostpointercapture'].forEach((name) => line.addEventListener(name, () => {
        root.classList.remove('qacase-dragging');
    }));
    line.addEventListener('dblclick', () => set(width));
    line.addEventListener('keydown', (event) => {
        const step = event.shiftKey ? 10 : 2;
        const target = {
            ArrowLeft: current + (rtl() ? step : -step),
            ArrowRight: current + (rtl() ? -step : step),
            Home: LIMITS[0],
            End: LIMITS[1],
            Enter: width,
        }[event.key];
        if (target !== undefined) {
            event.preventDefault();
            set(target);
        }
    });
    let kept = null;
    try {
        kept = window.sessionStorage.getItem(key);
    } catch (error) {
        kept = null;
    }
    set(Number(kept) || width, false);
    return line;
};
