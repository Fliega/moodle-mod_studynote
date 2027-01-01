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
 * Dialogue for studying flashcards.
 *
 * @module     mod_studynote/flashcards
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {call, isLost, showError} from 'mod_studynote/repository';

/**
 * Shows a text and, if there is something left to study, a button.
 *
 * @param {HTMLElement} body
 * @param {string} text
 * @param {string} label Label of the button, empty for none
 * @param {Function} onClick
 */
const showMessage = (body, text, label = '', onClick = null) => {
    const paragraph = document.createElement('p');
    paragraph.textContent = text;
    paragraph.tabIndex = -1;
    body.replaceChildren(paragraph);
    if (label) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-primary';
        button.textContent = label;
        button.addEventListener('click', onClick);
        body.append(button);
    }
    paragraph.focus();
};

/**
 * Shows one card and waits for the answer.
 *
 * @param {HTMLElement} body
 * @param {object} card
 * @param {number} position
 * @param {number} total
 * @returns {Promise<boolean>} Whether the learner knew it
 */
const askCard = async(body, card, position, total) => {
    const {html, js} = await Templates.renderForPromise('mod_studynote/flashcards', {...card, position, total});
    Templates.replaceNodeContents(body, html, js);
    const find = (name) => body.querySelector(name);
    find('[data-region="mod_studynote-front"]').focus();
    return new Promise(resolve => {
        find('[data-studynote-card="flip"]').addEventListener('click', e => {
            e.currentTarget.hidden = true;
            const back = find('[data-region="mod_studynote-back"]');
            back.hidden = false;
            find('[data-studynote-card="again"]').hidden = false;
            find('[data-studynote-card="known"]').hidden = false;
            back.focus();
        });
        find('[data-studynote-card="again"]').addEventListener('click', () => resolve(false));
        find('[data-studynote-card="known"]').addEventListener('click', () => resolve(true));
    });
};

/**
 * Goes through the cards. Cards that were not known come again at the end of the round.
 *
 * @param {HTMLElement} body
 * @param {number} studynoteid
 * @param {object[]} cards
 */
const study = async(body, studynoteid, cards) => {
    const queue = [...cards];
    const total = cards.length;
    let done = 0;
    while (queue.length) {
        const card = queue.shift();
        const known = await askCard(body, card, done + 1, total);
        const pending = new Pending('mod_studynote/flashcards:review');
        try {
            await call('review_flashcard', {studynoteid, entryid: card.id, known});
        } catch (error) {
            showError(error);
            // Without a connection the card comes again. One that was deleted in the meantime is left out.
            if (isLost(error) || error.errorcode === 'error:session') {
                queue.unshift(card);
            } else {
                done++;
            }
            continue;
        } finally {
            pending.resolve();
        }
        if (known) {
            done++;
        } else {
            queue.push(card);
        }
    }
    showMessage(body, await getString('cardsdone', 'mod_studynote'));
};

/**
 * Opens the dialogue.
 *
 * @param {number} studynoteid
 */
export const open = async(studynoteid) => {
    const pending = new Pending('mod_studynote/flashcards:open');
    try {
        const cards = await call('get_flashcards', {studynoteid});
        const modal = await Modal.create({
            title: getString('flashcards', 'mod_studynote'),
            body: '<div class="mod-studynote-study"></div>',
            show: true,
            removeOnClose: true,
        });
        const body = modal.getBody()[0].querySelector('.mod-studynote-study');
        const due = cards.filter(card => card.due);
        const start = (selection) => study(body, studynoteid, selection).catch(showError);
        if (!cards.length) {
            showMessage(body, await getString('cardsnone', 'mod_studynote'));
        } else if (due.length) {
            start(due);
        } else {
            const [text, label] = await Promise.all([
                getString('cardsnotdue', 'mod_studynote'),
                getString('cardsstudyall', 'mod_studynote'),
            ]);
            showMessage(body, text, label, () => start(cards));
        }
    } catch (error) {
        showError(error);
    }
    pending.resolve();
};
