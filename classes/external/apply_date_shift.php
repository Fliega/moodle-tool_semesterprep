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
use tool_semesterprep\local\change\snapshot;
use tool_semesterprep\local\dates\shift_plan;

/**
 * Moves dates.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class apply_date_shift extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'newstart' => new external_value(
                PARAM_RAW,
                'New first day of the course, for example 2027-01-11; empty to use the number of days',
                VALUE_DEFAULT,
                ''
            ),
            'days' => new external_value(PARAM_INT, 'Days to add, if there is no new first day', VALUE_DEFAULT, 0),
            'calendarid' => new external_value(PARAM_INT, 'Academic calendar, 0 for none', VALUE_DEFAULT, 0),
            'mode' => new external_value(
                PARAM_ALPHA,
                'Dates in breaks: sameweekday, nextday, stretch or keep',
                VALUE_DEFAULT,
                'sameweekday'
            ),
            'hash' => new external_value(PARAM_ALPHANUM, 'Fingerprint of the preview', VALUE_DEFAULT, ''),
            'skip' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Name of a date that stays as it is'),
                'Dates to leave out',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Moves the dates of a course as shown in the preview.
     *
     * @param int $courseid course
     * @param string $newstart new first day of the course
     * @param int $days days to add
     * @param int $calendarid academic calendar
     * @param string $mode what happens with dates in breaks
     * @param string $hash fingerprint of the preview
     * @param string[] $skip dates to leave out
     * @return array
     */
    public static function execute(
        int $courseid,
        string $newstart = '',
        int $days = 0,
        int $calendarid = 0,
        string $mode = 'sameweekday',
        string $hash = '',
        array $skip = []
    ): array {
        global $USER;
        $params = compact('courseid', 'newstart', 'days', 'calendarid', 'mode', 'hash', 'skip');
        $params = self::validate_parameters(self::execute_parameters(), $params);
        [$course, $context] = access::course_for_service($params['courseid'], 'edit');
        $days = $params['newstart'] === '' ? $params['days'] : shift_plan::days_to($course, $params['newstart']);
        $plan = new shift_plan($course, $days, $params['calendarid'], $params['mode']);
        if ($plan->hash() !== $params['hash']) {
            throw new \moodle_exception('error_previewold', 'tool_semesterprep');
        }
        $changes = $plan->changes($params['skip']);
        access::require_for_changes($context, $changes);
        $result = (new applier($params['courseid'], (int) $USER->id))->apply($changes, snapshot::DATES);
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
