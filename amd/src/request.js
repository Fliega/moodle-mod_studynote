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
 * Requests that leave the page as it is when they fail.
 *
 * core/ajax opens the login page once the session has ended, and waits for ever for a server that does not answer. A note
 * that somebody is writing would be lost. Here each request ends, with a sentence that says what to do.
 *
 * @module     mod_studynote/request
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import {processCollectedJavascript} from 'core/fragment';
import {getStrings} from 'core/str';

/** @type {number} Milliseconds after which a request counts as lost. */
const LIMIT = 30000;

/** @type {number} The same for an answer of an AI model, which takes longer. */
const AI_LIMIT = 180000;

/** @type {string[]} What Moodle answers when the session has ended or was replaced by another one. */
const SESSION = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'];

/** @type {string[]} Texts for requests without a usable answer. They are also the codes of these errors. */
const KEYS = ['error:connection', 'error:session', 'error:timeout'];

/** @type {object} Texts by key. */
let texts = {};

/** @type {boolean} Whether the last answer said that the login has ended. */
let isLoggedOut = false;

/** @type {Map<string, Function>} Requests of timers that wait until the person comes back to this tab. */
const waiting = new Map();

/**
 * Runs a request that no person has asked for, such as one of a timer. After the end of the login, a tab in the background
 * waits until the person comes back to it.
 *
 * A request with the old session while the person logs in again in another tab would make Moodle start an empty session, and
 * its cookie would replace that of the new login.
 *
 * @param {string} name A later request with the same name replaces one that waits
 * @param {Function} action
 * @returns {boolean} False if the request waits
 */
export const runUnasked = (name, action) => {
    if (isLoggedOut && document.hidden) {
        waiting.set(name, action);
        return false;
    }
    action();
    return true;
};

/**
 * Loads the texts, which have to be there before the connection is lost, and listens for the return to this tab.
 */
export const prepare = async() => {
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            const actions = [...waiting.values()];
            waiting.clear();
            actions.forEach((action) => action());
        }
    });
    const values = await getStrings(KEYS.map((key) => ({key, component: 'mod_studynote'})));
    texts = Object.fromEntries(KEYS.map((key, i) => [key, values[i]]));
};

/**
 * Makes an error with one of the codes above.
 *
 * @param {string} code
 * @returns {Error}
 */
const failure = (code) => Object.assign(new Error(texts[code] ?? code), {errorcode: code});

/**
 * Fetches an address, but not for ever.
 *
 * @param {string} url
 * @param {object} options
 * @param {Function} read Reads the body, which counts towards the limit as well
 * @param {number} limit Milliseconds
 * @returns {Promise<*>}
 */
const fetchInTime = async(url, options, read, limit = LIMIT) => {
    const control = new AbortController();
    let late = false;
    const timer = window.setTimeout(() => {
        late = true;
        control.abort();
    }, limit);
    try {
        return await read(await window.fetch(url, {credentials: 'same-origin', signal: control.signal, ...options}));
    } catch (error) {
        throw failure(late ? 'error:timeout' : 'error:connection');
    } finally {
        window.clearTimeout(timer);
    }
};

/**
 * Takes over the key of a new session after a login in another tab.
 *
 * Each page holds the key. The preferences are a small page that every person can open. The key only counts when the same
 * person has logged in: at a shared computer nothing may be sent in the name of the next person.
 *
 * @param {string} used Key of the request that has failed
 * @returns {Promise<boolean>} Whether there is a new key
 */
const renewKey = async(used) => {
    if (Config.sesskey !== used) {
        // Another request failed at the same time and was quicker.
        return true;
    }
    try {
        const html = await fetchInTime(`${Config.wwwroot}/user/preferences.php`, {}, (response) => response.text());
        const key = html.match(/"sesskey":"(\w+)"/)?.[1];
        const user = html.match(/"userId":(\d+)/)?.[1];
        if (!key || key === used || Number(user) !== Number(Config.userId)) {
            return false;
        }
        Config.sesskey = key;
        return true;
    } catch (error) {
        return false;
    }
};

/**
 * Sends one request.
 *
 * @param {string} methodname
 * @param {object} args
 * @returns {Promise<*>}
 */
const sendOnce = async(methodname, args) => {
    const url = `${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`;
    const answer = await fetchInTime(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify([{index: 0, methodname, args}]),
    }, (response) => response.json(), methodname === 'mod_studynote_run_ai_action' ? AI_LIMIT : LIMIT);
    const result = Array.isArray(answer) ? answer[0] : answer;
    const problem = result?.exception ?? (result?.errorcode ? result : null);
    if (problem) {
        throw Object.assign(new Error(problem.message ?? problem.error), {errorcode: problem.errorcode});
    }
    if (!result || !('data' in result)) {
        throw failure('error:connection');
    }
    return result.data;
};

/**
 * Calls a web service. After a new login in another tab the request is sent once more.
 *
 * @param {string} methodname
 * @param {object} args
 * @returns {Promise<*>}
 */
export const request = async(methodname, args) => {
    const used = Config.sesskey;
    try {
        const data = await sendOnce(methodname, args);
        isLoggedOut = false;
        return data;
    } catch (error) {
        if (!SESSION.includes(error.errorcode)) {
            throw error;
        }
        isLoggedOut = !await renewKey(used);
        if (isLoggedOut) {
            throw failure('error:session');
        }
        return sendOnce(methodname, args);
    }
};

/**
 * Loads a part of a page.
 *
 * @param {string} callback
 * @param {number} contextid
 * @param {object} params
 * @returns {Promise<{html: string, js: string}>}
 */
export const requestFragment = async(callback, contextid, params) => {
    const args = Object.entries(params).map(([name, value]) => ({name, value}));
    const data = await request('core_get_fragment', {component: 'mod_studynote', callback, contextid, args});
    return {html: data.html, js: processCollectedJavascript(data.javascript)};
};
