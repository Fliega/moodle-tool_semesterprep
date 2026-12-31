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
 * History: undoes a change.
 *
 * @module     tool_semesterprep/history
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {confirm, leave, request, run, start, text} from 'tool_semesterprep/common';

/**
 * Starts the page.
 */
export const init = () => {
    const root = start('semprep-history');
    root.addEventListener('click', async(event) => {
        const button = event.target.closest('[data-action="semprep-undo"]');
        if (!button || !await confirm('undo', await text('js_undoconfirm'))) {
            return;
        }
        run(root, button, async() => {
            const result = await request('restore_snapshot', {snapshotid: Number(button.dataset.id)});
            return leave(await text(result.conflicts ? 'js_undoneconflicts' : 'js_undone', result));
        });
    });
};
