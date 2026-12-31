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

/**
 * Deletes old audits, snapshots, reminders and results of addresses.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_task extends \core\task\scheduled_task {
    /**
     * Name for the list of tasks.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_cleanup', 'tool_semesterprep');
    }

    /**
     * Does the work.
     */
    public function execute(): void {
        global $DB;
        $keep = (int) get_config('tool_semesterprep', 'keepdays');
        if ($keep > 0) {
            $before = time() - $keep * DAYSECS;
            // The newest audit of a course stays, else its state in the lists would be unknown.
            $newest = $DB->get_fieldset_sql('SELECT MAX(id) FROM {tool_semesterprep_audits} GROUP BY courseid');
            $newest = array_flip($newest);
            $old = $DB->get_fieldset_select('tool_semesterprep_audits', 'id', 'timecreated < ?', [$before]);
            $old = array_filter($old, fn($id) => !isset($newest[$id]));
            foreach (array_chunk($old, 1000) as $ids) {
                $DB->delete_records_list('tool_semesterprep_audits', 'id', $ids);
            }
            $DB->delete_records_select('tool_semesterprep_snapshots', 'timecreated < ?', [$before]);
            mtrace('  Audits deleted: ' . count($old));
        }
        $DB->delete_records_select('tool_semesterprep_nudges', 'timecreated < ?', [time() - YEARSECS]);
        $days = max(1, (int) get_config('tool_semesterprep', 'linkcachedays'));
        $DB->delete_records_select('tool_semesterprep_links', 'timechecked < ?', [time() - 2 * $days * DAYSECS]);
    }
}
