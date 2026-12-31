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
use tool_semesterprep\local\change\applier;
use tool_semesterprep\local\change\matrix;
use tool_semesterprep\local\change\snapshot;

/**
 * Changes settings of many activities.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class apply_bulk_update extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'edits' => new external_multiple_structure(new external_single_structure([
                'target' => new external_value(PARAM_ALPHA, 'cm for an activity, weight for a grade category'),
                'id' => new external_value(PARAM_INT, 'Course module, or grade item of the category'),
                'field' => new external_value(PARAM_ALPHA, 'visible, completion, late, maxgrade or weight'),
                'value' => new external_value(PARAM_RAW, 'New value'),
                'old' => new external_value(
                    PARAM_RAW,
                    'Value before, to notice changes by others',
                    VALUE_DEFAULT,
                    null,
                    NULL_ALLOWED
                ),
            ])),
        ]);
    }

    /**
     * Changes cells of the course matrix.
     *
     * @param int $courseid course
     * @param array $edits changed cells
     * @return array
     */
    public static function execute(int $courseid, array $edits): array {
        global $USER;
        [
            'courseid' => $courseid,
            'edits' => $edits,
        ] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid, 'edits' => $edits]);
        [$course, $context] = access::course_for_service($courseid, 'edit');
        [$changes, $problems] = (new matrix($course))->to_changes($edits);
        // All or nothing: with half of a selection changed, nobody knows where they are.
        if ($problems) {
            return ['snapshotid' => 0, 'changed' => 0, 'conflicts' => 0, 'problems' => array_map(fn($problem) => $problem + [
                'message' => get_string('lock_' . $problem['reason'], 'tool_semesterprep'),
            ], $problems)];
        }
        access::require_for_changes($context, $changes);
        $result = (new applier($courseid, (int) $USER->id))->apply($changes, snapshot::MATRIX);
        return [
            'snapshotid' => $result->snapshotid,
            'changed' => count($result->changes),
            'conflicts' => count($result->conflicts),
            'problems' => [],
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
            'problems' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Course module or grade item'),
                'field' => new external_value(PARAM_ALPHA, 'Column'),
                'reason' => new external_value(PARAM_ALPHANUM, 'Key of the reason'),
                'message' => new external_value(PARAM_RAW, 'Reason'),
            ]), 'Cells that cannot be changed; if there are any, nothing was changed'),
        ]);
    }
}
