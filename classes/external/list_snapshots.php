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

namespace tool_semesterprep\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use tool_semesterprep\local\access;

/**
 * Lists changes that can be undone.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_snapshots extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
        ]);
    }

    /**
     * Returns the changes of a course, the newest first.
     *
     * @param int $courseid course
     * @return array
     */
    public static function execute(int $courseid): array {
        global $DB;
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        access::course_for_service($courseid, 'rollback');
        $fields = 'id, userid, actiontype, changecount, restored, timecreated';
        $rows = $DB->get_records('tool_semesterprep_snapshots', ['courseid' => $courseid], 'id DESC', $fields, 0, 200);
        return array_values(array_map(fn($row) => [
            'id' => (int) $row->id,
            'userid' => (int) $row->userid,
            'action' => $row->actiontype,
            'changes' => (int) $row->changecount,
            'restored' => (int) $row->restored,
            'timecreated' => (int) $row->timecreated,
        ], $rows));
    }

    /**
     * Result.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Snapshot'),
            'userid' => new external_value(PARAM_INT, 'Who made the change'),
            'action' => new external_value(PARAM_ALPHA, 'dates, matrix or rollback'),
            'changes' => new external_value(PARAM_INT, 'Number of values'),
            'restored' => new external_value(PARAM_INT, 'Time at which it was undone, 0 if it was not'),
            'timecreated' => new external_value(PARAM_INT, 'Time of the change'),
        ]));
    }
}
