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
 * Review queue of teachers.
 *
 * @module     mod_studynote/review
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {getString} from 'core/str';
import {ensurePolicy} from 'mod_studynote/ai_actions';
import {call, isExpected, showError} from 'mod_studynote/repository';
import {prepare} from 'mod_studynote/request';

/**
 * Reads a grade the way people type it, with a point or a comma.
 *
 * @param {string} text
 * @returns {number|null} Null for an empty field, NaN for something that is not a number
 */
const readGrade = (text) => {
    const trimmed = text.trim().replace(',', '.');
    return trimmed === '' ? null : Number(trimmed);
};

/**
 * Starts the page.
 */
export const init = () => {
    const root = document.querySelector('[data-region="mod_studynote-review"]');
    const studynoteid = Number(root.dataset.studynoteid);
    prepare().catch(() => null);

    const actions = {
        /**
         * Stores a grade.
         *
         * @param {HTMLElement} button
         * @returns {Promise<string>} Message
         */
        grade: async(button) => {
            const person = button.closest('[data-region="mod_studynote-person"]');
            const field = person.querySelector('[data-region="mod_studynote-grade"]');
            const grade = readGrade(field.value);
            if (Number.isNaN(grade)) {
                field.focus();
                return getString('error:invalidgrade', 'mod_studynote');
            }
            await call('save_grade', {studynoteid, userid: Number(person.dataset.userid), grade});
            return getString('gradesaved', 'mod_studynote');
        },

        /**
         * Stores a comment.
         *
         * @param {HTMLElement} button
         * @returns {Promise<string>} Message
         */
        feedback: async(button) => {
            const item = button.closest('[data-region="mod_studynote-reviewitem"]');
            const comment = item.querySelector('[data-region="mod_studynote-comment"]').value;
            await call('save_feedback', {studynoteid, entryid: Number(item.dataset.entryid), comment});
            return getString('feedbacksaved', 'mod_studynote');
        },

        /**
         * Asks for a draft. It is only put into the field, the teacher stores it.
         *
         * @param {HTMLElement} button
         * @param {HTMLElement} status
         * @returns {Promise<string>} Message
         */
        draft: async(button, status) => {
            if (!await ensurePolicy(Number(root.dataset.userid))) {
                return '';
            }
            const item = button.closest('[data-region="mod_studynote-reviewitem"]');
            const field = item.querySelector('[data-region="mod_studynote-comment"]');
            status.textContent = await getString('aiworking', 'mod_studynote');
            const {text} = await call('run_ai_action', {studynoteid, action: 'feedback', entryid: Number(item.dataset.entryid)});
            // Text that the teacher has already written stays.
            field.value = field.value.trim() ? `${field.value.trim()}\n\n${text}` : text;
            field.focus();
            return getString('aidrafted', 'mod_studynote');
        },
    };

    root.addEventListener('click', async(e) => {
        const button = e.target.closest('[data-studynote-review]');
        if (!button) {
            return;
        }
        const status = button.parentElement.querySelector('[data-region="mod_studynote-reviewstatus"]');
        const pending = new Pending('mod_studynote/review');
        button.disabled = true;
        status.textContent = '';
        try {
            status.textContent = await actions[button.dataset.studynoteReview](button, status);
        } catch (error) {
            status.textContent = isExpected(error) ? error.message : '';
            if (!isExpected(error)) {
                showError(error);
            }
        }
        button.disabled = false;
        pending.resolve();
    });
};
