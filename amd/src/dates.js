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
 * New dates: helps with the form and applies the preview.
 *
 * @module     tool_semesterprep/dates
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {confirm, leave, request, run, show, start, text, tickAll} from 'tool_semesterprep/common';

/**
 * Makes the form easier: a calendar suggests its first day, and typing selects the way it belongs to.
 *
 * @param {HTMLFormElement} form
 */
const helpWithForm = (form) => {
    const newstart = form.elements.newstart;
    const choose = (value) => {
        form.querySelector(`[name="by"][value="${value}"]`).checked = true;
    };
    newstart.addEventListener('input', () => choose('start'));
    form.elements.days.addEventListener('input', () => choose('offset'));
    form.elements.calendarid.addEventListener('change', (event) => {
        const day = event.target.selectedOptions[0].dataset.start;
        if (day && !newstart.value && !form.elements.days.value) {
            newstart.value = day;
        }
    });
};

/**
 * Starts the page.
 */
export const init = () => {
    const root = start('semprep-dates');
    helpWithForm(root.querySelector('[data-region="semprep-dates-form"]'));
    const preview = root.querySelector('[data-region="semprep-preview"]');
    if (!preview) {
        return;
    }
    tickAll(preview, '[data-key]');
    preview.scrollIntoView({block: 'start'});
    const button = preview.querySelector('[data-action="semprep-apply"]');
    button?.addEventListener('click', async() => {
        const boxes = [...preview.querySelectorAll('[data-key]')];
        const skip = boxes.filter((box) => !box.checked).map((box) => box.dataset.key);
        if (!await confirm('dates_apply', await text('js_datesconfirm', boxes.length - skip.length))) {
            return;
        }
        run(root, button, async() => {
            if (skip.length === boxes.length) {
                show(root, await text('nothingselected'), true);
                return false;
            }
            const result = await request('apply_date_shift', {
                courseid: Number(root.dataset.courseid),
                newstart: preview.dataset.newstart,
                days: Number(preview.dataset.days),
                calendarid: Number(preview.dataset.calendarid),
                mode: preview.dataset.mode,
                hash: preview.dataset.hash,
                skip,
            });
            return leave(await text(result.conflicts ? 'js_datesconflicts' : 'js_datesdone', result), 'history');
        });
    });
};
