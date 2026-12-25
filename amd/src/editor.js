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
 * Loads the preferred editor of the user into the drawer and hides the differences between editors.
 *
 * @module     mod_studynote/editor
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Fragment from 'core/fragment';
import Templates from 'core/templates';

/** @var {number} How long to wait for TinyMCE, in steps of 50 milliseconds. */
const MAX_TRIES = 300;

/**
 * Waits for TinyMCE.
 *
 * @param {HTMLTextAreaElement} textarea
 * @returns {Promise<object>} The TinyMCE instance
 */
const waitForTiny = async(textarea) => {
    const tiny = await import('editor_tiny/editor');
    for (let i = 0; i < MAX_TRIES; i++) {
        const instance = tiny.getInstanceForElementId(textarea.id);
        if (instance && instance.initialized) {
            return instance;
        }
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    throw new Error('The editor did not start');
};

/**
 * Starts TinyMCE without the drafts it keeps itself. Moodle loads that plugin even if the option "autosave" is off. A draft that
 * comes back after the note was stored would become a second note.
 *
 * @param {HTMLTextAreaElement} textarea
 * @param {string} js Script that starts the editor
 * @returns {Promise<object>} The TinyMCE instance
 */
const startTiny = async(textarea, js) => {
    // Drafts are restored into empty editors only.
    textarea.value = '-';
    Templates.runTemplateJS(js);
    const tiny = await waitForTiny(textarea);
    try {
        const drafts = await import('tiny_autosave/options');
        drafts.setAutosaveHasReset(tiny);
    } catch (error) {
        window.console.debug(error);
    }
    return tiny;
};

/**
 * Editor on top of TinyMCE.
 *
 * @param {object} tiny
 * @param {number} format
 * @returns {object}
 */
const tinyAdapter = (tiny, format) => ({
    format,
    get: () => tiny.getContent(),
    set: (html) => {
        tiny.setContent(html);
        tiny.undoManager.clear();
        // Without a first level, the first change is not reported.
        tiny.undoManager.add();
    },
    insert: (html) => tiny.insertContent(html),
    focus: () => tiny.focus(),
    onChange: (callback) => tiny.on('input change undo redo keyup ExecCommand AddUndo', callback),
});

/**
 * Editor on top of a text area. Other editors keep their text area up to date and work the same way.
 *
 * @param {HTMLTextAreaElement} textarea
 * @param {number} format
 * @returns {object}
 */
const textareaAdapter = (textarea, format) => ({
    format,
    get: () => textarea.value,
    set: (text) => {
        textarea.value = text;
        textarea.dispatchEvent(new Event('change', {bubbles: true}));
    },
    insert: (html) => {
        textarea.setRangeText(html, textarea.selectionStart, textarea.selectionEnd, 'end');
        textarea.dispatchEvent(new Event('change', {bubbles: true}));
    },
    focus: () => textarea.focus(),
    onChange: (callback) => {
        textarea.addEventListener('input', callback);
        textarea.addEventListener('change', callback);
    },
});

/**
 * Loads the editor.
 *
 * @param {HTMLElement} host Element that gets the editor
 * @param {number} contextid
 * @returns {Promise<object>} get, set, insert, focus, onChange and format
 */
export const load = async(host, contextid) => {
    const {html, js} = await new Promise((resolve, reject) => {
        Fragment.loadFragment('mod_studynote', 'editor', contextid, {})
            .then((html, js) => resolve({html, js}))
            .catch(reject);
    });
    Templates.replaceNodeContents(host, html, '');
    const textarea = host.querySelector('textarea');
    const format = Number(textarea.dataset.format);
    if (js.includes('editor_tiny')) {
        host.classList.add('mod-studynote-starting');
        const adapter = tinyAdapter(await startTiny(textarea, js), format);
        adapter.set('');
        host.classList.remove('mod-studynote-starting');
        return adapter;
    }
    Templates.runTemplateJS(js);
    return textareaAdapter(textarea, format);
};
