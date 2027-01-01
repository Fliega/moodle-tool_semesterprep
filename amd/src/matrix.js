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
 * Course matrix: collects edits and saves them together.
 *
 * @module     tool_semesterprep/matrix
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {leave, request, run, show, start, text, tickAll} from 'tool_semesterprep/common';

/** Cells that can be edited. */
const CELLS = '[data-field], [data-weight]';

/**
 * Cells with another value than the saved one.
 *
 * @param {HTMLElement} root
 * @return {HTMLInputElement[]}
 */
const changed = (root) => [...root.querySelectorAll(CELLS)].filter((cell) => cell.value !== cell.dataset.old);

/**
 * Shows which cells are changed and how many.
 *
 * @param {HTMLElement} root
 * @return {Promise<void>}
 */
const update = async(root) => {
    const cells = changed(root);
    root.querySelectorAll('.semprep-changed').forEach((cell) => cell.classList.remove('semprep-changed'));
    cells.forEach((cell) => cell.classList.add('semprep-changed'));
    root.querySelector('[data-region="semprep-save"]').hidden = !cells.length;
    if (cells.length) {
        const label = await text('js_edits', cells.length);
        // Another edit may have come while the text was loading.
        root.querySelector('[data-region="semprep-count"]').textContent = changed(root).length === cells.length ? label : '';
    }
};

/**
 * Removes the messages below the cells.
 *
 * @param {HTMLElement} root
 */
const forgetProblems = (root) => {
    root.querySelectorAll('.semprep-problem').forEach((note) => note.remove());
    root.querySelectorAll('.semprep-refused').forEach((cell) => {
        cell.classList.remove('semprep-refused');
        cell.removeAttribute('aria-describedby');
    });
};

/**
 * Shows below the cells why they were refused.
 *
 * @param {HTMLElement} root
 * @param {Object[]} problems
 */
const showProblems = (root, problems) => {
    let first = null;
    problems.forEach((problem) => {
        const cell = document.getElementById(`semprep-${problem.field}-${problem.id}`);
        if (!cell || cell.classList.contains('semprep-refused')) {
            return;
        }
        const note = document.createElement('span');
        note.className = 'semprep-problem';
        note.id = `${cell.id}-problem`;
        note.textContent = problem.message;
        cell.after(note);
        cell.classList.add('semprep-refused');
        cell.setAttribute('aria-describedby', note.id);
        first = first || cell;
    });
    first?.focus();
};

/**
 * Makes the tables usable again after a saving that did not work.
 *
 * @param {NodeList} tables
 */
const release = (tables) => tables.forEach((table) => {
    table.inert = false;
});

/**
 * Sends the edits.
 *
 * @param {HTMLElement} root
 * @param {Function} saved Called before the page changes
 * @return {Promise<Boolean>}
 */
const save = async(root, saved) => {
    forgetProblems(root);
    const cells = changed(root);
    const wrong = cells.find((cell) => !cell.checkValidity());
    if (wrong) {
        wrong.reportValidity();
        return false;
    }
    const edits = cells.map((cell) => ({
        target: cell.dataset.weight ? 'weight' : 'cm',
        id: Number(cell.dataset.weight ?? cell.closest('tr').dataset.cmid),
        field: cell.dataset.weight ? 'weight' : cell.dataset.field,
        value: cell.value,
        old: cell.dataset.old,
    }));
    // The page is loaded again afterwards. What somebody typed in the meantime would be gone without a word.
    const tables = root.querySelectorAll('table');
    tables.forEach((table) => {
        table.inert = true;
    });
    let result;
    try {
        result = await request('apply_bulk_update', {courseid: Number(root.dataset.courseid), edits});
    } catch (error) {
        release(tables);
        throw error;
    }
    if (result.problems.length) {
        release(tables);
        show(root, await text('js_refused', result.problems.length), true);
        showProblems(root, result.problems);
        return false;
    }
    const message = await text(result.conflicts ? 'js_savedconflicts' : 'js_saved', result);
    saved();
    return leave(message);
};

/**
 * Sets one value in all ticked rows.
 *
 * @param {HTMLElement} root
 * @return {Promise<Boolean>}
 */
const fill = async(root) => {
    const rows = [...root.querySelectorAll('[data-action="semprep-row"]:checked')].map((box) => box.closest('tr'));
    let [field, value] = root.querySelector('#semprep-fill').value.split(':');
    if (field === 'maxgrade') {
        value = root.querySelector('#semprep-fill-value').value;
    }
    if (!rows.length || !field || !value) {
        show(root, await text(rows.length ? 'js_novalue' : 'js_norows'), true);
        return false;
    }
    let done = 0;
    rows.forEach((row) => {
        const cell = row.querySelector(`[data-field="${field}"]`);
        if (cell && (cell.type === 'number' || [...cell.options].some((option) => option.value === value))) {
            cell.value = value;
            done++;
        }
    });
    await update(root);
    show(root, await text('js_filled', {done, left: rows.length - done}));
    return false;
};

/**
 * Hides rows that do not contain the words.
 *
 * @param {HTMLElement} root
 * @param {String} words
 */
const filter = (root, words) => {
    const search = words.trim().toLocaleLowerCase();
    root.querySelectorAll('tr[data-cmid]').forEach((row) => {
        row.hidden = !row.querySelector('th span span').textContent.toLocaleLowerCase().includes(search);
        if (row.hidden) {
            // What nobody sees must not be changed by accident.
            row.querySelector('[data-action="semprep-row"]').checked = false;
        }
    });
};

/**
 * Starts the page.
 */
export const init = () => {
    const root = start('semprep-matrix');
    const warn = (event) => {
        if (changed(root).length) {
            event.preventDefault();
        }
    };
    window.addEventListener('beforeunload', warn);
    tickAll(root, '[data-action="semprep-row"]');
    // With the keyboard, a field or link can get the focus behind the bar for saving: the browser takes it as visible already.
    root.addEventListener('focusin', ({target}) => {
        if (target.closest('tbody tr') && target.matches(':focus-visible')) {
            target.scrollIntoView({block: 'nearest'});
        }
    });
    root.addEventListener('change', (event) => event.target.matches(CELLS) && update(root));
    root.addEventListener('input', (event) => event.target.matches(CELLS) && update(root));
    root.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        switch (button?.dataset.action) {
            case 'semprep-save':
                run(root, button, () => save(root, () => window.removeEventListener('beforeunload', warn)));
                break;
            case 'semprep-discard':
                root.querySelectorAll(CELLS).forEach((cell) => {
                    cell.value = cell.dataset.old;
                });
                forgetProblems(root);
                update(root);
                break;
            case 'semprep-fill':
                run(root, button, () => fill(root));
                break;
        }
    });
    const choice = root.querySelector('#semprep-fill');
    choice?.addEventListener('change', () => {
        root.querySelector('[data-region="semprep-fill-number"]').hidden = choice.value !== 'maxgrade';
    });
    const search = root.querySelector('#semprep-search');
    search?.addEventListener('input', () => filter(root, search.value));
    // Browsers keep typed values when a page is loaded again.
    root.querySelectorAll(CELLS).forEach((cell) => {
        cell.value = cell.dataset.old;
    });
};
