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

/**
 * Whether something else lies on top of a button.
 *
 * @param {HTMLElement} button
 * @returns {boolean}
 */
const isCovered = button => {
    const {left, top, width, height} = button.getBoundingClientRect();
    const front = document.elementFromPoint(left + width / 2, top + height / 2);
    return front !== null && !button.contains(front);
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
            pill.style.top = `${Math.max(70, Math.min(top, window.innerHeight - 50))}px`;
        };
        // Browsers and other plugins show their own buttons above the selected text, so this one goes below it.
        const above = rect.top - pill.offsetHeight - 8;
        const below = rect.bottom + 8;
        const room = below < window.innerHeight - 110;
        place(room ? below : above);
        if (isCovered(pill)) {
            place(room ? above : below);
        }
    };

    let timer = 0;
    let pending = null;
    const updateSoon = () => {
        clearTimeout(timer);
        pending = pending ?? new Pending('mod_studynote/highlighter');
        timer = setTimeout(() => {
            update();
            pending.resolve();
            pending = null;
        }, 200);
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
