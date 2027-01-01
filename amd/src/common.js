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
 * Parts that all pages use: requests, messages, and buttons that work once.
 *
 * @module     tool_semesterprep/common
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {saveCancel} from 'core/notification';
import Pending from 'core/pending';
import {prefetchStrings} from 'core/prefetch';
import {getString} from 'core/str';
import {prepare, request as fetchOne} from 'tool_semesterprep/request';

const COMPONENT = 'tool_semesterprep';

/** Key under which a message waits for the next page. */
const WAITING = `${COMPONENT}/message`;

/** Texts that are needed after the page was loaded, when the connection may be gone. */
const TEXTS = [
    'dates_apply', 'js_background', 'js_checked', 'js_checking', 'js_datesconfirm', 'js_datesconflicts',
    'js_datesdone', 'js_delete', 'js_edits', 'js_filled', 'js_norows', 'js_novalue', 'js_refused', 'js_saved',
    'js_savedconflicts', 'js_undoconfirm', 'js_undone', 'js_undoneconflicts', 'lost', 'nothingselected', 'undo',
];

/** Whether a question is open. A double click would ask twice. */
let asking = false;

/**
 * Text of this plugin.
 *
 * @param {String} key
 * @param {*} values
 * @return {Promise<String>}
 */
export const text = (key, values = null) => getString(key, COMPONENT, values);

/**
 * Calls a web service of this plugin.
 *
 * @param {String} name Name without the component
 * @param {Object} args
 * @param {Number} timeout Milliseconds
 * @return {Promise<Object>}
 */
export const request = (name, args, timeout) => fetchOne(`${COMPONENT}_${name}`, args, timeout);

/**
 * Shows a message at the top of the page and brings it into view.
 *
 * @param {HTMLElement} root
 * @param {String} message Plain text
 * @param {Boolean} error
 */
export const show = (root, message, error = false) => {
    const region = root.querySelector('[data-region="semprep-message"]');
    region.textContent = message;
    region.classList.toggle('semprep-error', error);
    if (message) {
        region.scrollIntoView({block: 'nearest'});
    }
};

/**
 * Does something after a click. The button is blocked meanwhile, and errors are shown.
 *
 * @param {HTMLElement} root
 * @param {HTMLButtonElement} button
 * @param {Function} callback Returns true if the page is about to change
 * @return {Promise<void>}
 */
export const run = async(root, button, callback) => {
    if (button.disabled) {
        return;
    }
    const pending = new Pending(`${COMPONENT}/run`);
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    let leaving = false;
    try {
        show(root, '');
        leaving = await callback();
    } catch (error) {
        show(root, String(error?.message ?? error), true);
    }
    if (!leaving) {
        button.disabled = false;
        button.removeAttribute('aria-busy');
        pending.resolve();
    }
};

/**
 * Asks before something is done.
 *
 * @param {String} title Key of a text, also used for the button
 * @param {String} question Plain text
 * @return {Promise<Boolean>}
 */
export const confirm = async(title, question) => {
    if (asking) {
        return false;
    }
    asking = true;
    try {
        const heading = await text(title);
        const safe = document.createElement('span');
        safe.textContent = question;
        return await new Promise((resolve, reject) => {
            // Not until the answer: closing the dialogue with the Escape key gives none in Moodle 4.5.
            saveCancel(heading, safe.innerHTML, heading, () => resolve(true), () => resolve(false)).then(() => {
                asking = false;
                return asking;
            }).catch(reject);
        });
    } catch {
        asking = false;
        return false;
    }
};

/**
 * Opens a page and shows a message there.
 *
 * @param {String} message Plain text
 * @param {String} tab Tab of the course page, empty for the present one
 * @return {Boolean} true, for run()
 */
export const leave = (message, tab = '') => {
    try {
        window.sessionStorage.setItem(WAITING, message);
    } catch {
        // Without storage the page changes, only the message is missing.
    }
    const url = new URL(window.location.href);
    url.hash = '';
    if (tab) {
        const id = url.searchParams.get('id');
        url.search = '';
        url.searchParams.set('id', id);
        url.searchParams.set('tab', tab);
    }
    if (url.href === window.location.href) {
        window.location.reload();
    } else {
        window.location.assign(url.href);
    }
    return true;
};

/**
 * Finds the part of the page, shows a message left by the page before, and releases the buttons.
 *
 * @param {String} region
 * @return {HTMLElement}
 */
export const start = (region) => {
    const root = document.querySelector(`[data-region="${region}"]`);
    prepare();
    prefetchStrings(COMPONENT, TEXTS);
    try {
        const message = window.sessionStorage.getItem(WAITING);
        if (message) {
            window.sessionStorage.removeItem(WAITING);
            show(root, message);
        }
    } catch {
        // See leave().
    }
    // Before this, a click would do nothing, and nobody would know why.
    root.querySelectorAll('[data-ready]').forEach((button) => {
        button.disabled = false;
    });
    return root;
};

/**
 * One box that ticks all others.
 *
 * @param {HTMLElement} root
 * @param {String} selector The other boxes
 */
export const tickAll = (root, selector) => {
    const all = root.querySelector('[data-action="semprep-all"]');
    const boxes = () => [...root.querySelectorAll(selector)].filter((box) => !box.closest('[hidden]'));
    all?.addEventListener('change', () => boxes().forEach((box) => {
        box.checked = all.checked;
    }));
    root.addEventListener('change', (event) => {
        if (all && event.target.matches(selector)) {
            const ticked = boxes().filter((box) => box.checked).length;
            all.checked = ticked === boxes().length;
            all.indeterminate = ticked > 0 && !all.checked;
        }
    });
};
