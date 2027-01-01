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
 * Requests that end: with the data, or with a sentence for people.
 *
 * core/ajax keeps the session key of the page. After a login in another tab each further attempt would be refused with it,
 * and the changes on this page could not be saved any more.
 *
 * @module     tool_semesterprep/request
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import {getStrings} from 'core/str';

/** @type {number} Longest wait in milliseconds. A large course needs some seconds, a server that hangs would never answer. */
const TIMEOUT = 120000;

/** @type {number} Longest wait for the new session key. */
const KEY_TIMEOUT = 20000;

/** @type {string[]} Codes of Moodle for a session that has ended or been replaced. */
const SESSION = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'];

/** @type {string[]} Texts for a request without a usable answer. They are also the codes of these errors. */
const KEYS = ['js_offline', 'js_session'];

let texts = {};

/**
 * Load the messages. They have to be there before the connection is lost.
 *
 * @returns {Promise<void>}
 */
export const prepare = async() => {
    try {
        const values = await getStrings(KEYS.map((key) => ({key, component: 'tool_semesterprep'})));
        texts = Object.fromEntries(KEYS.map((key, index) => [key, values[index]]));
    } catch (error) {
        // The page works without them, and the next one tries again.
        window.console.warn(error);
    }
};

/**
 * Error with one of the codes of KEYS.
 *
 * @param {string} code
 * @returns {Error}
 */
const failure = (code) => Object.assign(new Error(texts[code] ?? code), {errorcode: code});

/**
 * Fetch an address and read the reply, but not for ever.
 *
 * @param {string} url
 * @param {Object} options
 * @param {number} timeout Milliseconds.
 * @param {Function} read Reads the body. Its time counts as well.
 * @returns {Promise<*>}
 */
const load = async(url, options, timeout, read) => {
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), timeout);
    try {
        return await read(await fetch(url, {...options, signal: abort.signal}));
    } catch (error) {
        throw failure('js_offline');
    } finally {
        clearTimeout(timer);
    }
};

/**
 * Take over the session key after a login in another tab.
 *
 * It counts only when the same person has logged in: on a shared computer nothing may be sent in the name of the next one.
 *
 * @param {string} used Key of the request that has failed.
 * @returns {Promise<boolean>} Whether there is a new key.
 */
const renewKey = async(used) => {
    if (Config.sesskey !== used) {
        // Another request failed at the same moment and was quicker.
        return true;
    }
    try {
        const page = await load(window.location.href, {}, KEY_TIMEOUT, (response) => response.text());
        const key = page.match(/"sesskey":"(\w+)"/)?.[1];
        const user = page.match(/"userId":(\d+)/)?.[1];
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
 * Send one request.
 *
 * @param {string} methodname
 * @param {Object} args
 * @param {number} timeout
 * @returns {Promise<Object>}
 */
const send = async(methodname, args, timeout) => {
    // Without the last part, a page that waits for the background check would keep the login alive for ever.
    const url = `${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}&nosessionupdate=true`;
    const reply = await load(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify([{index: 0, methodname, args}]),
    }, timeout, (response) => response.json());
    const result = Array.isArray(reply) ? reply[0] : reply;
    const problem = result?.exception ?? (result?.errorcode ? result : null);
    if (problem) {
        throw Object.assign(new Error(problem.message ?? problem.error), {errorcode: problem.errorcode});
    }
    if (!result || !('data' in result)) {
        throw failure('js_offline');
    }
    return result.data;
};

/**
 * Call a web service. Every failure rejects the promise with a message for people.
 *
 * @param {string} methodname Web service name.
 * @param {Object} args Its parameters.
 * @param {number} [timeout] Longest wait in milliseconds.
 * @returns {Promise<Object>}
 */
export const request = async(methodname, args, timeout = TIMEOUT) => {
    const used = Config.sesskey;
    try {
        return await send(methodname, args, timeout);
    } catch (error) {
        if (!SESSION.includes(error.errorcode)) {
            throw error;
        }
        if (!await renewKey(used)) {
            throw failure('js_session');
        }
        return send(methodname, args, timeout);
    }
};
