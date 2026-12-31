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
use core_external\external_single_structure;
use core_external\external_value;
use tool_semesterprep\local\access;
use tool_semesterprep\local\change\snapshot;

/**
 * Undoes a change.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_snapshot extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'snapshotid' => new external_value(PARAM_INT, 'Snapshot'),
        ]);
    }

    /**
     * Undoes one change.
     *
     * @param int $snapshotid snapshot
     * @return array
     */
    public static function execute(int $snapshotid): array {
        global $DB, $USER;
        ['snapshotid' => $snapshotid] = self::validate_parameters(self::execute_parameters(), ['snapshotid' => $snapshotid]);
        $record = $DB->get_record('tool_semesterprep_snapshots', ['id' => $snapshotid], '*', MUST_EXIST);
        [, $context] = access::course_for_service((int) $record->courseid, 'rollback');
        access::require_for_changes($context, snapshot::changes($record));
        $result = snapshot::restore($record, (int) $USER->id);
        return [
            'snapshotid' => $result->snapshotid,
            'changed' => count($result->changes),
            'conflicts' => count($result->conflicts),
        ];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'snapshotid' => new external_value(PARAM_INT, 'Snapshot that can undo this, 0 if nothing was changed'),
            'changed' => new external_value(PARAM_INT, 'Values changed'),
            'conflicts' => new external_value(PARAM_INT, 'Values left alone, because somebody else has changed them'),
        ]);
    }
}
