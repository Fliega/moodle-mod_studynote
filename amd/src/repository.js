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
 * Web services of the study notebook.
 *
 * @module     mod_studynote/repository
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString} from 'core/str';
import {request} from 'mod_studynote/request';

/**
 * Calls a service of this plugin.
 *
 * @param {string} name Name without the prefix
 * @param {object} args
 * @returns {Promise<*>}
 */
export const call = (name, args) => {
    const pending = new Pending(`mod_studynote/repository:${name}`);
    return request(`mod_studynote_${name}`, args).finally(() => pending.resolve());
};

/**
 * Sends a note while the page is being closed, when normal requests would be cancelled.
 *
 * @param {number} studynoteid
 * @param {object} note
 * @returns {boolean} False if the note is too long for this way
 */
export const sendOnExit = (studynoteid, note) => {
    const methodname = 'mod_studynote_save_note';
    const body = JSON.stringify([{index: 0, methodname, args: {studynoteid, note}}]);
    // Browsers refuse more than 64 KiB.
    if (new Blob([body]).size > 60000) {
        return false;
    }
    const url = `${M.cfg.wwwroot}/lib/ajax/service.php?sesskey=${M.cfg.sesskey}&info=${methodname}`;
    // The page is gone before an answer arrives.
    fetch(url, {method: 'POST', body, keepalive: true, headers: {'Content-Type': 'application/json'}}).catch(() => null);
    return true;
};

/**
 * Whether an error is an answer for the person, such as a grade out of range, and no fault of the site.
 *
 * @param {object} error
 * @returns {boolean}
 */
export const isExpected = (error) => String(error.errorcode ?? '').startsWith('error:');

/**
 * Whether a request had no answer. Nobody knows then whether the server has carried it out.
 *
 * @param {object} error
 * @returns {boolean}
 */
export const isLost = (error) => ['error:connection', 'error:timeout'].includes(error.errorcode);

/**
 * Shows an error, each only once. Expected ones come without technical details.
 *
 * @param {object} error
 */
export const showError = (error) => {
    if (error.shown) {
        return;
    }
    error.shown = true;
    if (isExpected(error)) {
        Notification.alert(getString('error', 'core'), error.message, getString('ok', 'core'));
    } else {
        Notification.exception(error);
    }
};
