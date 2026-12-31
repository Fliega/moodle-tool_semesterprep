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
 * Overview of a course: starts a check and waits for its result.
 *
 * @module     tool_semesterprep/audit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {leave, request, run, show, showError, start, text} from 'tool_semesterprep/common';

/** Milliseconds between two questions for the result. */
const INTERVAL = 5000;

/** Failed questions in a row after which the page gives up. */
const MAX_FAILURES = 5;

/**
 * Asks for the result until the background task is done.
 *
 * @param {HTMLElement} root
 * @param {Number} courseid
 */
const watch = (root, courseid) => {
    let failures = 0;
    const ask = async() => {
        if (document.hidden) {
            // Nobody is looking. Goes on when the page is visible again.
            document.addEventListener('visibilitychange', ask, {once: true});
            return;
        }
        try {
            const audit = await request('get_audit', {courseid}, 20000);
            failures = 0;
            if (!audit.running) {
                leave(await text(audit.finished ? 'js_checked' : 'lost'));
                return;
            }
        } catch (error) {
            failures++;
            if (error?.errorcode || failures >= MAX_FAILURES) {
                await showError(root, error).catch(() => null);
                return;
            }
        }
        window.setTimeout(ask, INTERVAL * (failures + 1));
    };
    window.setTimeout(ask, INTERVAL);
};

/**
 * Opens the rule named in the address.
 */
const openRule = () => {
    const rule = window.location.hash.startsWith('#semprep-rule-') && document.getElementById(window.location.hash.slice(1));
    if (rule) {
        rule.open = true;
        rule.scrollIntoView();
    }
};

/**
 * Starts the page.
 */
export const init = () => {
    const root = start('semprep-audit');
    const courseid = Number(root.dataset.courseid);
    const form = root.querySelector('[data-region="semprep-audit-form"]');
    form?.addEventListener('submit', (event) => {
        event.preventDefault();
        run(root, form.querySelector('button'), async() => {
            show(root, await text('js_checking'));
            const audit = await request('run_audit', {
                courseid,
                profileid: Number(form.querySelector('select').value),
                again: form.querySelector('input[type="checkbox"]')?.checked ?? false,
            });
            return leave(await text(audit.running ? 'js_background' : 'js_checked'));
        });
    });
    window.addEventListener('hashchange', openRule);
    root.addEventListener('click', (event) => {
        // A second click on the same link does not change the address.
        if (event.target.closest('a[href^="#semprep-rule-"]')?.hash === window.location.hash) {
            openRule();
        }
    });
    openRule();
    if (root.dataset.running) {
        watch(root, courseid);
    }
};
