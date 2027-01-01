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
 * Buttons for the AI subsystem of Moodle.
 *
 * @module     mod_studynote/ai_actions
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ModalEvents from 'core/modal_events';
import Pending from 'core/pending';
import Templates from 'core/templates';
import Policy from 'core_ai/policy';
import PolicyModal from 'core_ai/policymodal';
import {getString} from 'core/str';
import {call, isLost, showError} from 'mod_studynote/repository';
import {request} from 'mod_studynote/request';

/**
 * Whether the server knows that the user has accepted the AI policy.
 *
 * @param {number} userid
 * @returns {Promise<boolean>}
 */
const isStored = async(userid) => {
    const {status} = await request('core_ai_get_policy_status', {userid});
    return status;
};

/**
 * Shows the AI policy of the site to users who have not accepted it.
 *
 * @param {number} userid
 * @returns {Promise<boolean>} Whether the policy is accepted
 */
export const ensurePolicy = async(userid) => {
    if (await isStored(userid)) {
        return true;
    }
    const modal = await PolicyModal.create({});
    await new Promise(resolve => modal.getRoot().on(ModalEvents.hidden, resolve));
    if (!await Policy.getPolicyStatus(userid)) {
        return false;
    }
    // The dialogue closes before its request has reached the server.
    for (let i = 0; i < 10; i++) {
        if (await isStored(userid)) {
            return true;
        }
        await new Promise(resolve => setTimeout(resolve, 300));
    }
    return false;
};

/**
 * Turns plain text into HTML.
 *
 * @param {string} text
 * @returns {string}
 */
const toHtml = (text) => {
    const paragraph = document.createElement('p');
    paragraph.textContent = text;
    return paragraph.outerHTML;
};

/**
 * Starts the toolbar in the drawer.
 *
 * @param {HTMLElement} root
 * @param {object} callbacks
 * @param {Function} callbacks.beforeRun Stores the note that is being written
 * @param {Function} callbacks.onInsert Gets HTML for the note
 * @param {Function} callbacks.onCards Called when cards were stored
 */
export const init = (root, {beforeRun, onInsert, onCards}) => {
    const toolbar = root.querySelector('.mod-studynote-ai');
    if (!toolbar) {
        return;
    }
    const studynoteid = Number(root.dataset.studynoteid);
    const cmid = Number(root.dataset.cmid);
    const status = toolbar.querySelector('[data-region="mod_studynote-aistatus"]');
    const result = toolbar.querySelector('[data-region="mod_studynote-airesult"]');
    let cards = [];
    // Whether the first of the cards was sent without an answer.
    let again = false;

    const actions = {
        /**
         * Asks for a summary or for cards.
         *
         * @param {string} action
         */
        run: async(action) => {
            if (!await ensurePolicy(Number(root.dataset.userid))) {
                return;
            }
            await beforeRun();
            result.replaceChildren();
            status.textContent = await getString('aiworking', 'mod_studynote');
            const answer = await call('run_ai_action', {studynoteid, action, cmid});
            cards = answer.cards;
            again = false;
            const {html, js} = await Templates.renderForPromise('mod_studynote/ai_result', {
                html: answer.html,
                cards,
                hascards: cards.length > 0,
            });
            Templates.replaceNodeContents(result, html, js);
        },

        /**
         * Puts the summary into the note.
         */
        insert: async() => {
            const label = await getString('aigenerated', 'mod_studynote');
            const text = result.querySelector('[data-region="mod_studynote-aitext"]').innerHTML;
            await onInsert(`<p><em>${label}</em></p>${text}`);
            result.replaceChildren();
        },

        /**
         * Stores the cards as notes.
         */
        savecards: async() => {
            const label = await getString('aigenerated', 'mod_studynote');
            // After a failure, a second click stores the rest and no card twice.
            while (cards.length) {
                const card = cards[0];
                const content = `${toHtml(card.answer)}<p><em>${label}</em></p>`;
                try {
                    await call('save_note', {studynoteid,
                        note: {cmid, content, quotedtext: card.question, isflashcard: true, again}});
                } catch (error) {
                    again = isLost(error);
                    throw error;
                }
                cards = cards.slice(1);
                again = false;
            }
            result.replaceChildren();
            await onCards();
        },

        /**
         * Removes the result.
         */
        discard: async() => {
            result.replaceChildren();
        },
    };

    toolbar.addEventListener('click', async(e) => {
        const button = e.target.closest('[data-studynote-ai]');
        if (!button) {
            return;
        }
        const name = button.dataset.studynoteAi;
        const pending = new Pending(`mod_studynote/ai:${name}`);
        button.disabled = true;
        try {
            await (actions[name] ? actions[name]() : actions.run(name));
        } catch (error) {
            showError(error);
        }
        status.textContent = '';
        button.disabled = false;
        pending.resolve();
    });
};
