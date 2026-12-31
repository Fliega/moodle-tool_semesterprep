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
use tool_semesterprep\local\dates\shift_plan;

/**
 * Previews moved dates.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview_date_shift extends external_api {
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
        ]);
    }

    /**
     * Returns old and new dates.
     *
     * @param int $courseid course
     * @param string $newstart new first day of the course
     * @param int $days days to add
     * @param int $calendarid academic calendar
     * @param string $mode what happens with dates in breaks
     * @return array
     */
    public static function execute(
        int $courseid,
        string $newstart = '',
        int $days = 0,
        int $calendarid = 0,
        string $mode = 'sameweekday'
    ): array {
        $params = compact('courseid', 'newstart', 'days', 'calendarid', 'mode');
        $params = self::validate_parameters(self::execute_parameters(), $params);
        [$course] = access::course_for_service($params['courseid'], 'edit');
        $days = $params['newstart'] === '' ? $params['days'] : shift_plan::days_to($course, $params['newstart']);
        $plan = new shift_plan($course, $days, $params['calendarid'], $params['mode']);
        $dates = [];
        foreach (array_merge(...array_values($plan->groups())) as $key) {
            [$item, $time, $break] = $plan->get($key);
            $dates[] = [
                'key' => $key,
                'cmid' => $item->cmid,
                'label' => $item->get_label(),
                'old' => $item->time,
                'new' => $time,
                'break' => (string) $break,
                'afterterm' => $plan->is_after_term($key),
            ];
        }
        return ['hash' => $plan->hash(), 'days' => $days, 'dates' => $dates, 'warnings' => $plan->warnings()];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'hash' => new external_value(PARAM_ALPHANUM, 'Fingerprint, needed to apply the preview'),
            'days' => new external_value(PARAM_INT, 'Days the dates move'),
            'dates' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_RAW, 'Name of the date'),
                'cmid' => new external_value(PARAM_INT, 'Activity, 0 for the course or a section'),
                'label' => new external_value(PARAM_RAW, 'What the date means'),
                'old' => new external_value(PARAM_INT, 'Present date'),
                'new' => new external_value(PARAM_INT, 'New date'),
                'break' => new external_value(PARAM_RAW, 'Break the date was moved out of'),
                'afterterm' => new external_value(PARAM_BOOL, 'The new date lies behind the end of the term'),
            ])),
            'warnings' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Something to know before the dates are moved')
            ),
        ]);
    }
}
