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
 * Offers to save selected text as a quote.
 *
 * @module     mod_studynote/highlighter
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {getString} from 'core/str';

const CONTENT = '#region-main';
const EXCLUDED = 'input, textarea, select, button, .editor_atto, .tox, .mod-studynote-root, [contenteditable="true"]';
const MAX_LENGTH = 5000;

/** @var {string} The last selected text, for the button in the drawer. */
let selected = '';

/**
 * Selected text in the content of the page.
 *
 * @returns {{text: string, rect: DOMRect}|null}
 */
const readSelection = () => {
    const selection = document.getSelection();
    if (!selection || selection.isCollapsed || !selection.rangeCount) {
        return null;
    }
    const range = selection.getRangeAt(0);
    const ancestor = range.commonAncestorContainer;
    const element = ancestor instanceof Element ? ancestor : ancestor.parentElement;
    if (!element?.closest(CONTENT) || element.closest(EXCLUDED)) {
        return null;
    }
    const text = selection.toString().trim().slice(0, MAX_LENGTH);
    return text.length < 2 ? null : {text, rect: range.getBoundingClientRect()};
};

/** @var {number} Distance of the tested points from the edge of the button, inside of its round corners. */
const INSET = 4;

/** @var {number} Highest place in the window, below the navigation bar of Moodle. */
const TOP = 70;

/** @var {number} Distance between two places that are tried below the selected text. */
const STEP = 8;

/** @var {number} Milliseconds until the button is shown after the last change of the selection. */
const DELAY = 200;

/** @var {number} Milliseconds after which buttons of other plugins are there as well. */
const OTHERS = 400;

/**
 * Whether something else lies on top of a part of a button.
 *
 * @param {HTMLElement} button
 * @returns {boolean}
 */
const isCovered = button => {
    const {left, right, top, bottom} = button.getBoundingClientRect();
    return [left + INSET, (left + right) / 2, right - INSET].some(x => [top + INSET, bottom - INSET].some(y => {
        const front = document.elementFromPoint(x, y);
        return front !== null && !button.contains(front);
    }));
};

/**
 * Starts listening to selections.
 *
 * @param {object} callbacks
 * @param {Function} callbacks.onQuote Gets the text of a quote
 * @param {Function} callbacks.onSelect Called when there is a selection
 */
export const init = async({onQuote, onSelect}) => {
    const pill = document.createElement('button');
    pill.type = 'button';
    pill.className = 'btn btn-sm mod-studynote-pillbutton d-print-none';
    pill.hidden = true;
    const icon = document.createElement('i');
    icon.className = 'icon fa fa-book';
    icon.setAttribute('aria-hidden', 'true');
    pill.append(icon, await getString('savequote', 'mod_studynote'));
    document.body.append(pill);

    /**
     * Shows the button next to the selection.
     */
    const update = () => {
        const selection = readSelection();
        pill.hidden = !selection;
        if (!selection) {
            return;
        }
        selected = selection.text;
        onSelect();
        const {rect} = selection;
        if (rect.bottom < 0 || rect.top > window.innerHeight) {
            pill.hidden = true;
            return;
        }
        const left = rect.left + (rect.width - pill.offsetWidth) / 2;
        pill.style.left = `${Math.max(8, Math.min(left, window.innerWidth - pill.offsetWidth - 8))}px`;
        const place = top => {
            pill.style.top = `${Math.max(TOP, Math.min(top, window.innerHeight - 50))}px`;
        };
        // Browsers and other plugins show their own buttons above the selected text, so this one goes below it.
        const above = rect.top - pill.offsetHeight - 8;
        const below = rect.bottom + 8;
        const room = below < window.innerHeight - 110;
        const places = room ? [below] : [above, below];
        // Under the bar of Moodle there may be no room above, and the button would lie on the text itself.
        if (room && above >= TOP) {
            places.push(above);
        }
        // With both taken, the next free place further down.
        for (let top = below + STEP; top < window.innerHeight - 50; top += STEP) {
            places.push(top);
        }
        const free = places.find(top => {
            place(top);
            return !isCovered(pill);
        });
        place(free ?? places[0]);
    };

    let timer = 0;
    let pending = null;
    const updateSoon = () => {
        clearTimeout(timer);
        pending = pending ?? new Pending('mod_studynote/highlighter');
        timer = setTimeout(() => {
            update();
            timer = setTimeout(() => {
                if (!pill.hidden && isCovered(pill)) {
                    update();
                }
                pending.resolve();
                pending = null;
            }, OTHERS);
        }, DELAY);
    };
    document.addEventListener('selectionchange', updateSoon);
    // The button follows the text when scrolling has ended.
    window.addEventListener('scroll', () => {
        if (!pill.hidden) {
            pill.hidden = true;
            updateSoon();
        }
    }, {passive: true, capture: true});
    // The click would remove the selection before it arrives here.
    pill.addEventListener('mousedown', e => e.preventDefault());
    pill.addEventListener('click', () => {
        pill.hidden = true;
        document.getSelection()?.removeAllRanges();
        onQuote(selected);
    });
};

/**
 * The text that was selected last.
 *
 * @returns {string}
 */
export const getSelected = () => selected;
