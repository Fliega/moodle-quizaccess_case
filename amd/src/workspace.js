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
 * Puts the exhibits of a page next to its questions.
 *
 * Only exhibits are moved, and only inside of the form of the quiz. The questions stay where the quiz has printed them, so
 * iframes, canvases and editors are not loaded twice, and autosave and offline rules find every field.
 *
 * @module     quizaccess_case/workspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {publish} from 'core/pubsub';
import {getStrings} from 'core/str';
import {start as startEvidence} from 'quizaccess_case/evidence';
import {listen as listenToLinks} from 'quizaccess_case/pubsub_bridge';
import {make as makeSplitter} from 'quizaccess_case/splitter';
import {start as startTimer} from 'quizaccess_case/case_timer';

/** @type {Number} Below this width, in pixels, there is one pane at a time. */
const NARROW = 760;

/**
 * Makes an element.
 *
 * @param {String} tag
 * @param {String} className
 * @param {String} [text]
 * @returns {HTMLElement}
 */
const make = (tag, className, text = '') => {
    const element = document.createElement(tag);
    element.className = className;
    element.textContent = text;
    return element;
};

/** The two panes of a page. */
class Workspace {
    /**
     * Builds the panes.
     *
     * @param {Object} config
     * @param {HTMLElement} data Element with the exhibit of an earlier page
     * @param {String[]} texts
     */
    constructor(config, data, texts) {
        this.config = config;
        this.texts = texts;
        this.root = this.findRoot();
        this.right = this.root.querySelector(':scope > div');
        this.root.classList.add('qacase');
        this.left = make('aside', 'qacase-pane-left');
        this.left.id = 'qacase-exhibits';
        this.left.setAttribute('aria-label', texts.exhibits);
        this.right.classList.add('qacase-pane-right');
        this.right.setAttribute('role', 'region');
        this.right.setAttribute('aria-label', texts.questions);
        this.bar = make('div', 'qacase-bar');
        this.root.prepend(this.bar);
        const kept = this.adopt(data);
        this.exhibits = config.exhibits
            .map((item) => ({...item, node: kept || document.getElementById(`question-${config.usage}-${item.slot}`)}))
            .filter((item) => item.node);
        if (this.exhibits.length) {
            this.split();
        }
        this.fillBar();
        this.measure();
    }

    /**
     * The form of the quiz. A review without flags has none, so its questions get a box of their own.
     *
     * @returns {HTMLElement}
     */
    findRoot() {
        const form = document.querySelector('#responseform, form.questionflagsaveform');
        if (form) {
            return form;
        }
        const questions = [...document.querySelectorAll('[role="main"] .que')];
        const root = make('div', '');
        const inner = make('div', '');
        questions[0].before(root);
        inner.append(...questions);
        root.append(inner);
        return root;
    }

    /**
     * Takes the exhibit of an earlier page into the form, so that marks and notes are saved from this page too.
     *
     * @param {HTMLElement} data
     * @returns {HTMLElement|null} The exhibit. It is not yet in the document, so it cannot be found by its id.
     */
    adopt(data) {
        const node = data.querySelector('.que');
        if (!node) {
            return null;
        }
        this.left.append(node);
        const slots = this.root.querySelector('input[name="slots"]');
        if (slots) {
            slots.value = [...slots.value.split(','), this.config.exhibits[0].slot].filter(Boolean).join(',');
        }
        return node;
    }

    /** Moves the exhibits and adds the line between the panes. */
    split() {
        // Questions are asked for their exhibit later, when it is no longer in front of them.
        this.owners = new Map();
        let owner = this.exhibits[0];
        this.right.querySelectorAll('.que').forEach((node) => {
            const exhibit = this.exhibits.find((item) => item.node === node);
            owner = exhibit || owner;
            if (!exhibit) {
                this.owners.set(node, owner);
            }
        });
        this.left.append(...this.exhibits.map((item) => item.node));
        this.root.classList.add('qacase-split');
        // Two panes need the whole window. Boost places its drawers by this class, so they move along.
        document.body.classList.remove('limitedwidth');
        const splitter = makeSplitter(this.root, {
            width: this.config.split,
            key: `quizaccess_case-${this.config.cmid}`,
            label: this.texts.splitter,
        });
        splitter.setAttribute('aria-controls', this.left.id);
        this.bar.after(this.left, splitter);
        this.show(this.exhibits[0]);
        new ResizeObserver(() => this.measure()).observe(this.root);
        window.addEventListener('scroll', () => window.requestAnimationFrame(() => this.fit()), {passive: true});
        if (this.exhibits.length > 1) {
            this.follow();
        }
    }

    /**
     * Shows one of several exhibits.
     *
     * @param {Object} exhibit
     */
    show(exhibit) {
        this.current = exhibit;
        this.exhibits.forEach((item) => {
            item.node.classList.toggle('qacase-away', item !== exhibit);
            item.button?.setAttribute('aria-pressed', item === exhibit ? 'true' : 'false');
        });
        window.dispatchEvent(new Event('resize'));
    }

    /**
     * Shows the exhibit of a slot, also on a phone where the questions cover it.
     *
     * @param {Number} slot
     */
    reveal(slot) {
        const exhibit = this.exhibits.find((item) => item.slot === slot);
        if (exhibit) {
            if (exhibit !== this.current) {
                this.show(exhibit);
            }
            this.pane('exhibit');
        }
    }

    /**
     * Exhibit that belongs to an element of a question.
     *
     * @param {HTMLElement} element
     * @returns {Object|undefined}
     */
    owner(element) {
        return this.owners?.get(element.closest('.que')) || this.current;
    }

    /** Changes the exhibit when the reader comes to the questions of the next one. */
    follow() {
        let last = this.current;
        let waiting = false;
        const look = () => {
            waiting = false;
            const line = window.innerHeight * 0.4;
            const node = [...this.owners.keys()].filter((item) => item.getBoundingClientRect().top < line).pop();
            const owner = node && this.owners.get(node);
            if (owner && owner !== last) {
                last = owner;
                this.show(owner);
            }
        };
        document.addEventListener('scroll', () => {
            if (!waiting && !this.root.classList.contains('qacase-narrow')) {
                waiting = true;
                window.requestAnimationFrame(look);
            }
        }, {passive: true, capture: true});
    }

    /** Fills the line above the panes: which exhibit, which pane, how much time. */
    fillBar() {
        if (this.exhibits.length > 1) {
            const group = make('div', 'qacase-choice');
            group.setAttribute('role', 'group');
            group.setAttribute('aria-label', this.texts.exhibits);
            this.exhibits.forEach((item) => {
                item.button = this.button(item.name, () => {
                    this.show(item);
                    this.pane('exhibit');
                });
                item.button.setAttribute('aria-pressed', item === this.current ? 'true' : 'false');
                group.append(item.button);
            });
            this.bar.append(group);
        }
        if (this.exhibits.length) {
            const group = make('div', 'qacase-choice qacase-panes');
            group.setAttribute('role', 'group');
            group.setAttribute('aria-label', this.texts.panes);
            this.switches = {
                exhibit: this.button(this.texts.exhibit, () => this.pane('exhibit')),
                questions: this.button(this.texts.questions, () => this.pane('questions')),
            };
            group.append(this.switches.exhibit, this.switches.questions);
            this.bar.append(group);
            const wanted = document.getElementById(window.location.hash.slice(1));
            this.pane(wanted && this.right.contains(wanted) ? 'questions' : 'exhibit');
        }
        if (this.config.lock) {
            const note = make('p', 'qacase-note', this.texts.lock);
            const icon = make('i', 'fa fa-lock');
            icon.setAttribute('aria-hidden', 'true');
            note.prepend(icon);
            this.bar.append(note);
        }
        if (this.config.left !== null) {
            startTimer({bar: this.bar, form: this.root, pane: this.right, left: this.config.left, texts: this.texts});
        }
        this.bar.classList.toggle('qacase-bar-quiet', this.exhibits.length < 2 && !this.config.lock && this.config.left === null);
    }

    /**
     * Makes a button of the bar.
     *
     * @param {String} label
     * @param {Function} action
     * @returns {HTMLButtonElement}
     */
    button(label, action) {
        const button = make('button', 'qacase-button', label);
        button.type = 'button';
        button.addEventListener('click', action);
        return button;
    }

    /**
     * Chooses the pane for narrow screens. On wide ones both are visible.
     *
     * @param {String} name exhibit or questions
     */
    pane(name) {
        this.root.classList.toggle('qacase-on-questions', name === 'questions');
        Object.entries(this.switches).forEach(([key, button]) => {
            button.setAttribute('aria-pressed', key === name ? 'true' : 'false');
        });
        window.dispatchEvent(new Event('resize'));
    }

    /** Fits the layout to the width, and to whatever sticks to the top of the window. */
    measure() {
        this.root.classList.toggle('qacase-narrow', this.root.clientWidth < NARROW);
        let top = 0;
        document.querySelectorAll('.navbar.fixed-top, #quiz-timer-wrapper').forEach((element) => {
            if (['fixed', 'sticky'].includes(getComputedStyle(element).position)) {
                top += element.offsetHeight;
            }
        });
        this.root.style.setProperty('--qacase-top', `${top}px`);
        this.root.style.setProperty('--qacase-bar', `${this.bar.offsetHeight}px`);
        this.fit();
    }

    /** Shortens the exhibit at the end of the page. Its tabs would otherwise slide under the head of the site. */
    fit() {
        const end = this.right.getBoundingClientRect().bottom + 16;
        const long = this.right.offsetHeight > window.innerHeight;
        this.root.style.setProperty('--qacase-end', `${long ? Math.min(window.innerHeight, end) : window.innerHeight}px`);
    }
}

/** Starts the workspace. */
export const init = async() => {
    const data = document.getElementById('qacase-data');
    if (!data || data.dataset.ready) {
        return;
    }
    data.dataset.ready = '1';
    const config = JSON.parse(data.dataset.config);
    const keys = ['exhibit', 'exhibits', 'questions', 'panes', 'splitter', 'lock', 'timeleft', 'timewarning', 'timeover',
        'noconnection'];
    const list = await getStrings(keys.map((key) => ({key, component: 'quizaccess_case'})));
    const texts = Object.fromEntries(keys.map((key, index) => [key, list[index]]));
    const workspace = new Workspace(config, data, texts);
    listenToLinks((link, target) => {
        const exhibit = workspace.owner(link);
        if (exhibit) {
            workspace.reveal(exhibit.slot);
            publish('quizaccess_case:focus_exhibit', {...target, slot: exhibit.slot, usage: config.usage});
        }
    });
    if (config.evidence?.items.length) {
        startEvidence(config, workspace);
    }
};
