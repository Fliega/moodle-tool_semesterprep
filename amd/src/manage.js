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
 * Lists of courses, profiles and calendars: ticks all rows, and asks before something is deleted.
 *
 * @module     tool_semesterprep/manage
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {confirm, start, tickAll} from 'tool_semesterprep/common';

/**
 * Starts the page.
 */
export const init = () => {
    const root = start('semprep-manage');
    tickAll(root, 'tbody input[type="checkbox"]');
    root.querySelectorAll('form[data-confirm]').forEach((form) => form.addEventListener('submit', async(event) => {
        event.preventDefault();
        if (await confirm('js_delete', form.dataset.confirm)) {
            form.submit();
        }
    }));
};
