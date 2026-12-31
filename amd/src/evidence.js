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
 * Shows the passages that justify an answer in the review, and lets teachers choose them there.
 *
 * @module     quizaccess_case/evidence
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call} from 'core/ajax';
import Pending from 'core/pending';
import {publish} from 'core/pubsub';
import {getStrings} from 'core/str';
import {add as toast} from 'core/toast';
import {prepare, tell} from 'quizaccess_case/failure';
import {selected} from 'qtype_exhibit/highlighter';

/**
 * Adds the buttons to the questions.
 *
 * @param {Object} config
 * @param {Object} workspace
 */
export const start = async(config, workspace) => {
    const keys = ['showevidence', 'setevidence', 'removeevidence', 'selectevidence', 'evidencesaved', 'evidenceremoved',
        'evidencefull'];
    const list = await getStrings(keys.map((key) => ({key, component: 'quizaccess_case'})));
    prepare();
    const texts = Object.fromEntries(keys.map((key, index) => [key, list[index]]));
    config.evidence.items.forEach((item) => {
        const question = document.getElementById(`question-${config.usage}-${item.slot}`);
        if (!question) {
            return;
        }
        const box = document.createElement('div');
        box.className = 'qacase-evidence';
        const button = (label, icon, action) => {
            const element = document.createElement('button');
            element.type = 'button';
            element.className = 'qacase-button';
            const picture = document.createElement('i');
            picture.className = `fa ${icon}`;
            picture.setAttribute('aria-hidden', 'true');
            element.append(picture, label);
            element.addEventListener('click', action);
            box.append(element);
            return element;
        };
        let busy = false;
        const save = async(exhibit, ranges) => {
            if (busy) {
                return;
            }
            // A second click would add the same passage again.
            busy = true;
            const pending = new Pending('quizaccess_case/evidence');
            try {
                await call([{
                    methodname: 'quizaccess_case_save_evidence',
                    args: {cmid: config.cmid, slot: item.slot, exhibit, ranges: JSON.stringify(ranges)},
                }], true, true, false, 20000)[0];
                Object.assign(item, {exhibit, ranges});
                refresh();
                toast(ranges.length ? texts.evidencesaved : texts.evidenceremoved);
            } catch (error) {
                await tell(error);
            }
            busy = false;
            pending.resolve();
        };
        const show = button(texts.showevidence, 'fa-magnifying-glass', () => {
            workspace.reveal(item.exhibit);
            publish('quizaccess_case:show_evidence', {slot: item.exhibit, usage: config.usage, ranges: item.ranges});
        });
        let choose = null;
        let remove = null;
        if (config.evidence.edit) {
            choose = button(texts.setevidence, 'fa-highlighter', () => {
                const {slot, node} = workspace.current;
                const passages = selected(node);
                if (!passages.length) {
                    toast(texts.selectevidence, {type: 'warning'});
                    return;
                }
                const ranges = [...(item.exhibit === slot ? item.ranges : []), ...passages];
                if (ranges.length > config.evidence.max) {
                    toast(texts.evidencefull, {type: 'warning'});
                    return;
                }
                save(slot, ranges);
            });
            // A press on the button must not take the selection away.
            choose.addEventListener('mousedown', (event) => event.preventDefault());
            remove = button(texts.removeevidence, 'fa-eraser', () => save(item.exhibit, []));
        }
        const refresh = () => {
            show.hidden = !item.ranges.length;
            if (remove) {
                const focused = document.activeElement === remove;
                remove.hidden = !item.ranges.length;
                if (focused && remove.hidden) {
                    // A hidden button would lose the focus.
                    choose.focus();
                }
            }
        };
        refresh();
        (question.querySelector('.content') || question).append(box);
    });
};
