<?php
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

namespace tool_semesterprep\task;

use tool_semesterprep\local\nudge;

/**
 * Reminds teachers of courses that start soon and are not ready.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preterm_nudge_task extends \core\task\scheduled_task {
    /**
     * Name for the list of tasks.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_nudge', 'tool_semesterprep');
    }

    /**
     * Does the work.
     */
    public function execute(): void {
        if (!get_config('tool_semesterprep', 'nudgesenabled')) {
            mtrace('  Reminders are switched off in the settings.');
            return;
        }
        $sent = (new nudge(\core\di::get(\core\clock::class)->time()))->run();
        mtrace("  Reminders sent: $sent");
    }
}
