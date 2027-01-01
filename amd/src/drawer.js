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
 * Notebook drawer: writes notes, saves them by itself and lists them.
 *
 * @module     mod_studynote/drawer
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import Drawers from 'theme_boost/drawers';
import {getString, getStrings} from 'core/str';
import * as Ai from 'mod_studynote/ai_actions';
import * as Editor from 'mod_studynote/editor';
import * as Flashcards from 'mod_studynote/flashcards';
import * as Highlighter from 'mod_studynote/highlighter';
import * as Media from 'mod_studynote/media_sync';
import {call, isExpected, isLost, sendOnExit, showError} from 'mod_studynote/repository';
import {prepare as prepareRequests, runUnasked} from 'mod_studynote/request';

const SAVE_DELAY = 800;
const RETRY_DELAY = 10000;
/** @var {number} Boost moves the focus a moment after a drawer has opened or closed. */
const FOCUS_DELAY = 350;
const DESKTOP = '(min-width: 992px)';
// The z-index of the drawer in styles.css.
const LAYER = 1025;

/** @var {HTMLElement} Element around drawer and button. */
let root;
/** @var {HTMLElement} The drawer. */
let node;
/** @var {number} Id of the notebook. */
let studynoteid;
/** @var {object|null} Editor, null until the drawer was opened. */
let editor = null;
/** @var {Promise|null} Loading of the editor. */
let loading = null;
/** @var {object} The note in the editor. */
let note = {id: 0, version: '', quotedtext: '', source: ''};
/** @var {string} Section and activity of this page. */
let place = '';
/** @var {string} What the server has. */
let stored = '';
/** @var {Promise|null} Request that is on its way. */
let saving = null;
/** @var {boolean} Whether the last request has failed. */
let failed = false;
/** @var {number} Timer of the next save. */
let timer = 0;
/** @var {Pending|null} Tells tests that a save will follow. */
let waiting = null;
/** @var {object} Texts for the status line. */
const texts = {};

/**
 * An element of the drawer.
 *
 * @param {string} name Name of the region without its prefix
 * @returns {HTMLElement|null}
 */
const region = (name) => root.querySelector(`[data-region="mod_studynote-${name}"]`);

/**
 * Tells the page of the notebook that something has changed.
 */
const announce = () => document.dispatchEvent(new CustomEvent('mod_studynote:changed'));

/**
 * What would be sent to the server.
 *
 * @returns {object}
 */
const readNote = () => ({
    id: note.id,
    cmid: Number(root.dataset.cmid),
    chapterid: Number(root.dataset.chapterid),
    content: editor ? editor.get() : '',
    contentformat: note.format ?? editor?.format ?? 1,
    quotedtext: note.quotedtext,
    isshared: root.querySelector('#mod-studynote-shared')?.checked ?? note.isshared ?? false,
    isflashcard: region('flashcard').checked,
});

/**
 * Whether there is nothing worth saving.
 *
 * @param {object} data
 * @returns {boolean}
 */
const isBlank = (data) => {
    const text = new DOMParser().parseFromString(data.content, 'text/html').body;
    return !data.id && !data.quotedtext && !text.textContent.trim() && !text.querySelector('img');
};

/**
 * Whether the editor has something that the server does not have.
 *
 * @returns {boolean}
 */
const isDirty = () => {
    const data = readNote();
    return !isBlank(data) && JSON.stringify(data) !== stored;
};

/**
 * Shows a message in the status line.
 *
 * @param {string} name
 * @param {string} text Another text than the usual one
 */
const setStatus = (name, text = '') => {
    const status = region('status');
    status.textContent = text || (texts[name] ?? '');
    status.classList.toggle('mod-studynote-status-error', name === 'error');
};

/**
 * Shows or replaces the card of a note in the list.
 *
 * @param {object} data Note as the server returns it
 */
const showCard = async(data) => {
    const {html, js} = await Templates.renderForPromise('mod_studynote/note_card', data);
    const list = region('notes');
    const old = list.querySelector(`[data-entryid="${data.id}"]`);
    if (old) {
        Templates.replaceNode(old, html, js);
    } else if (data.cmid === Number(root.dataset.cmid)) {
        Templates.prependNodeContents(list, html, js);
    }
    region('empty').hidden = list.children.length > 0;
};

/**
 * Ends the time in which tests have to wait.
 */
const release = () => {
    if (waiting) {
        waiting.resolve();
        waiting = null;
    }
};

/**
 * Waits for the request that is on its way, and for one that may have followed it.
 */
const settle = async() => {
    if (saving) {
        await saving.catch(() => null);
        await settle();
    }
};

/**
 * Shows the states that the server has stored, unless they were changed here in the meantime. Another window may have shared the
 * note or taken it back.
 *
 * @param {object} sent
 * @param {object} result Note as the server returns it
 */
const showStates = (sent, result) => {
    const now = readNote();
    if (now.isshared === sent.isshared) {
        showShared(result.isshared);
    }
    if (now.isflashcard === sent.isflashcard) {
        region('flashcard').checked = result.isflashcard;
    }
};

/**
 * Takes over what the server has stored.
 *
 * @param {object} current The note in the editor
 * @param {object} sent
 * @param {object} result Note as the server returns it
 */
const takeOver = async(current, sent, result) => {
    const copied = Boolean(current.id) && current.id !== result.id;
    Object.assign(current, {id: result.id, version: result.version, unanswered: null});
    showStates(sent, result);
    stored = JSON.stringify({...sent, id: result.id, isshared: result.isshared, isflashcard: result.isflashcard});
    if (copied) {
        current.copied = true;
        region('source').textContent = place;
        await refresh();
    } else {
        await showCard(result);
    }
    announce();
};

/**
 * Saves when a timer has run out. The status line tells about a failure.
 */
const saveUnasked = () => {
    if (!runUnasked('save', () => save().catch(() => null))) {
        release();
    }
};

/**
 * Remembers what is not certain after a failure, tells the person about it and tries again later if that can help.
 *
 * @param {object} current The note in the editor
 * @param {object} sent
 * @param {object} error
 */
const handleFailure = (current, sent, error) => {
    const lost = isLost(error);
    if (lost) {
        // The server may have stored it all the same. Then a new note must not be created twice, and the version is another one.
        current.unanswered = current.id ? null : sent;
        current.version = '';
    }
    setStatus('error', lost || !error.message ? '' : error.message);
    if (!isExpected(error)) {
        window.console.error(error);
    }
    if (lost || error.errorcode === 'error:session' || !isExpected(error)) {
        timer = setTimeout(saveUnasked, RETRY_DELAY);
    }
};

/**
 * Sends the note if it has changed. Only one request runs at a time, so an older text never replaces a newer one, and a new
 * note is never created twice.
 */
const save = async() => {
    clearTimeout(timer);
    await settle();
    const data = readNote();
    const text = JSON.stringify(data);
    if (isBlank(data) || text === stored) {
        release();
        return;
    }
    const current = note;
    setStatus('saving');
    // A new note without an answer is sent again as it was, so that the server recognises it. The rest follows.
    const sent = current.unanswered ?? data;
    saving = call('save_note', {studynoteid, note: {...sent, version: current.version, again: Boolean(current.unanswered)}});
    let result;
    try {
        result = await saving;
        saving = null;
        failed = false;
    } catch (error) {
        saving = null;
        failed = true;
        handleFailure(current, sent, error);
        release();
        throw error;
    }
    if (result.saved) {
        await takeOver(current, sent, result.note);
    } else {
        stored = text;
    }
    if (sent !== data && isDirty()) {
        await save();
        return;
    }
    // Somebody who went on writing has started the timer again.
    if (isDirty()) {
        setStatus('saving');
    } else {
        setStatus(current.copied ? 'copied' : 'saved');
        release();
    }
};

/**
 * Saves after a short break in writing.
 */
const saveSoon = () => {
    if (!isDirty()) {
        return;
    }
    clearTimeout(timer);
    waiting = waiting ?? new Pending('mod_studynote/drawer:save');
    timer = setTimeout(saveUnasked, SAVE_DELAY);
};

/**
 * Shows the quote above the editor.
 *
 * @param {string} text
 */
const setQuote = (text) => {
    note.quotedtext = text;
    region('quotetext').textContent = text;
    region('quote').hidden = !text;
};

/**
 * Chooses who can read the note.
 *
 * @param {boolean} isshared
 */
const showShared = (isshared) => {
    note.isshared = isshared;
    const shared = root.querySelector('#mod-studynote-shared');
    if (shared) {
        shared.checked = isshared;
        root.querySelector('#mod-studynote-private').checked = !isshared;
    }
};

/**
 * Puts a note into the editor.
 *
 * @param {object} data id, version, content, format, quotedtext, isshared, isflashcard and source; empty for a new note
 */
const openNote = (data = {}) => {
    note = {id: data.id ?? 0, version: data.version ?? '', format: data.format, quotedtext: '', isshared: false};
    editor.set(data.content ?? '');
    setQuote(data.quotedtext ?? '');
    showShared(data.isshared ?? false);
    region('flashcard').checked = data.isflashcard ?? false;
    region('source').textContent = data.source && data.source !== root.dataset.source ? data.source : place;
    stored = JSON.stringify(readNote());
    setStatus(note.id ? 'editing' : '');
};

/**
 * Loads the editor and the notes when they are needed for the first time.
 *
 * @returns {Promise}
 */
const prepare = () => {
    loading = loading ?? (async() => {
        const pending = new Pending('mod_studynote/drawer:prepare');
        try {
            const names = ['statussaving', 'statussaved', 'statuserror', 'editing', 'statuscopied'];
            const strings = await getStrings(names.map(key => ({key, component: 'mod_studynote'})));
            [texts.saving, texts.saved, texts.error, texts.editing, texts.copied] = strings;
            const [loaded] = await Promise.all([
                Editor.load(region('editor'), Number(root.dataset.contextid)),
                refresh(),
            ]);
            editor = loaded;
            stored = JSON.stringify(readNote());
            editor.onChange(saveSoon);
        } catch (error) {
            loading = null;
            showError(error);
            throw error;
        } finally {
            pending.resolve();
        }
    })();
    return loading;
};

/**
 * Loads the prompt and the list of notes.
 */
const refresh = async() => {
    const list = region('notes');
    const {prompt, notes} = await call('get_notes', {studynoteid, cmid: Number(root.dataset.cmid)});
    const cards = await Promise.all(notes.map(data => Templates.renderForPromise('mod_studynote/note_card', data)));
    Templates.replaceNodeContents(list, cards.map(card => card.html).join(''), cards.map(card => card.js).join(';'));
    list.removeAttribute('aria-busy');
    region('empty').hidden = notes.length > 0;
    region('prompt').hidden = !prompt;
    // The prompt can be text without any element.
    Templates.replaceNodeContents(region('prompttext'), `<div>${prompt}</div>`, '');
};

/**
 * Opens the drawer and waits for the editor.
 */
const open = async() => {
    const drawer = Drawers.getDrawerInstanceForNode(node);
    if (!drawer.isOpen) {
        drawer.openDrawer({focusOnCloseButton: false});
        await new Promise(resolve => setTimeout(resolve, FOCUS_DELAY));
    }
    await prepare();
};

/**
 * Starts a new note after the present one is safe.
 *
 * @param {object} data See openNote()
 */
const switchNote = async(data = {}) => {
    await open();
    await save();
    openNote(data);
    editor.focus();
};

/**
 * Puts a quote into the note, or into a new one if the note already has a quote.
 *
 * @param {string} text
 */
const addQuote = async(text) => {
    await open();
    // While an older note is open, a quote from this page belongs to a new note.
    if (note.quotedtext || note.id) {
        await switchNote();
    }
    setQuote(text);
    saveSoon();
    editor.focus();
};

/**
 * Puts the position of the video into the note.
 */
const addStamp = async() => {
    const position = await Media.getPosition();
    if (!position) {
        return;
    }
    const link = document.createElement('a');
    link.className = 'mod-studynote-stamp';
    link.href = root.dataset.pageurl + Media.toAnchor(position);
    link.textContent = `[${Media.toLabel(position.seconds)}] ${root.dataset.source}`;
    editor.insert(`${link.outerHTML}&nbsp;`);
    saveSoon();
};

/**
 * Changes a state of a note from its card.
 *
 * @param {HTMLElement} card
 * @param {string} field
 * @param {boolean} value
 */
const setState = async(card, field, value) => {
    const entryid = Number(card.dataset.entryid);
    if (note.id === entryid) {
        await save();
    }
    // If the note was changed in another window, the text in the editor is another note by now.
    const isOpen = note.id === entryid;
    const data = await call('set_note_state', {studynoteid, entryid, field, value});
    if (isOpen) {
        openNote({...note, content: editor.get(), quotedtext: note.quotedtext, isshared: data.isshared, version: data.version,
            isflashcard: data.isflashcard, source: data.sourceplain});
    }
    await showCard(data);
    announce();
};

/**
 * Runs an action. Tests wait for its end, people see its errors.
 *
 * @param {Function} action
 */
const run = async(action) => {
    const pending = new Pending('mod_studynote/drawer:action');
    try {
        await action();
    } catch (error) {
        showError(error);
    }
    pending.resolve();
};

/**
 * Deletes a note.
 *
 * @param {number} entryid
 */
const deleteNote = async(entryid) => {
    if (note.id === entryid) {
        clearTimeout(timer);
        await settle();
        release();
    }
    await call('delete_note', {studynoteid, entryid});
    if (editor && note.id === entryid) {
        openNote();
    }
    root.querySelector(`[data-entryid="${entryid}"]`)?.remove();
    region('empty').hidden = region('notes').children.length > 0;
    announce();
};

/** @var {object} What the buttons do. They get the card of the note, if there is one. */
const actions = {
    'new': () => switchNote(),
    study: () => Flashcards.open(studynoteid),
    stamp: () => addStamp(),
    quote: () => addQuote(Highlighter.getSelected()),
    removequote: async() => {
        setQuote('');
        saveSoon();
    },
    edit: ({dataset}) => switchNote({
        id: Number(dataset.entryid),
        content: dataset.raw,
        format: Number(dataset.format),
        quotedtext: dataset.quote,
        version: dataset.version,
        isshared: Boolean(dataset.shared),
        isflashcard: Boolean(dataset.flashcard),
        source: dataset.source,
    }),
    share: (card) => setState(card, 'isshared', !card.dataset.shared),
    flashcard: (card) => setState(card, 'isflashcard', !card.dataset.flashcard),
    'delete': async({dataset}) => {
        // The question stays open for as long as people need, so the action ends here.
        Notification.deleteCancel(
            getString('delete', 'core'),
            getString('confirmdelete', 'mod_studynote'),
            getString('delete', 'core'),
            () => run(() => deleteNote(Number(dataset.entryid))),
        );
    },
};

/**
 * Buttons in the drawer and on the page of the notebook.
 */
const listenToButtons = () => {
    document.addEventListener('click', e => {
        const button = e.target.closest('[data-studynote-action]');
        if (button) {
            run(() => actions[button.dataset.studynoteAction](button.closest('[data-region="mod_studynote-card"]')));
        }
    });
};

/**
 * Saves what is still open when the page is closed.
 */
const listenToExit = () => {
    window.addEventListener('beforeunload', e => {
        if (!editor || !isDirty()) {
            return;
        }
        const data = readNote();
        // While a request is on its way, a second one could create the note twice. After a failure, nobody would see another one.
        if (!saving && !failed && sendOnExit(studynoteid, {...data, version: note.version})) {
            clearTimeout(timer);
            stored = JSON.stringify(data);
            return;
        }
        e.preventDefault();
    });
};

/**
 * Makes room for the drawer on large screens, where it stands next to the page. The block drawer has the same place.
 */
const listenToDrawers = () => {
    let blocks = null;
    const closeBlocks = () => {
        const open = document.querySelector('.drawer-right[data-region="fixed-drawer"].show');
        if (open && window.matchMedia(DESKTOP).matches) {
            blocks = Drawers.getDrawerInstanceForNode(open);
            blocks.closeDrawer({focusOnOpenButton: false, updatePreferences: false});
        }
    };
    // On phones the dark layer of Boost lies directly below the drawers of Boost. In Moodle 4.5 that is above ours.
    const standAboveBackdrop = () => {
        const boost = document.querySelector('.drawer[data-region="fixed-drawer"]:not(.mod-studynote-drawer)');
        const layer = boost ? Number(getComputedStyle(boost).zIndex) || 0 : 0;
        node.style.setProperty('--studynote-layer', Math.max(layer, LAYER));
    };
    document.addEventListener(Drawers.eventTypes.drawerShow, e => {
        if (e.target === node) {
            standAboveBackdrop();
            closeBlocks();
        } else if (e.target.classList.contains('drawer-right') && node.classList.contains('show')) {
            blocks = null;
            Drawers.getDrawerInstanceForNode(node).closeDrawer({focusOnOpenButton: false, updatePreferences: false});
        }
    });
    node.addEventListener(Drawers.eventTypes.drawerShown, () => {
        // The course index closes to make room, and its button takes the focus.
        setTimeout(() => {
            if (document.activeElement?.closest('[data-toggler="drawers"]') && !node.contains(document.activeElement)) {
                node.querySelector('[data-action="closedrawer"]')?.focus();
            }
        }, FOCUS_DELAY);
        if (root.dataset.writes) {
            region('composer').querySelector('[data-studynote-action="stamp"]').hidden = !Media.hasMedia();
            prepare().catch(() => null);
        }
    });
    node.addEventListener(Drawers.eventTypes.drawerHide, e => {
        // Dialogues and menus of the editor are outside of the drawer. Focus in them must not close it.
        if (document.activeElement?.closest('.modal, .tox')) {
            e.preventDefault();
        }
    });
    node.addEventListener(Drawers.eventTypes.drawerHidden, () => {
        if (editor) {
            save().catch(() => null);
        }
        if (blocks) {
            blocks.openDrawer({focusOnCloseButton: false, setUserPref: false});
            blocks = null;
        }
    });
    node.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !e.defaultPrevented && !e.target.closest('.tox, .modal')) {
            Drawers.getDrawerInstanceForNode(node).closeDrawer();
        }
    });
    if (node.classList.contains('show')) {
        closeBlocks();
    }
};

/**
 * Starts everything that only people who write notes have.
 */
const initWriter = () => {
    listenToButtons();
    listenToExit();
    root.querySelectorAll('[name="mod_studynote-shared"], [data-region="mod_studynote-flashcard"]')
        .forEach(field => field.addEventListener('change', saveSoon));
    Ai.init(root, {
        beforeRun: () => save(),
        onInsert: async(html) => {
            editor.insert(html);
            saveSoon();
        },
        onCards: async() => {
            await refresh();
            announce();
        },
    });
    if (root.dataset.canquote) {
        Highlighter.init({
            onQuote: (text) => run(() => addQuote(text)),
            onSelect: () => {
                root.querySelector('[data-studynote-action="quote"]').disabled = false;
            },
        }).catch(Notification.exception);
    }
};

/**
 * Starts the drawer.
 */
export const init = () => {
    root = document.querySelector('[data-region="mod_studynote-root"]');
    if (!root) {
        return;
    }
    node = root.querySelector('.mod-studynote-drawer');
    studynoteid = Number(root.dataset.studynoteid);
    // Inside of the content, other styles of the page could move or cover it.
    document.body.append(root);
    place = region('source').textContent;
    prepareRequests().catch(() => null);
    Media.init();
    listenToDrawers();
    if (root.dataset.writes) {
        initWriter();
        if (node.classList.contains('show')) {
            region('composer').querySelector('[data-studynote-action="stamp"]').hidden = !Media.hasMedia();
            prepare().catch(() => null);
        }
    }
};
