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
use tool_semesterprep\local\dates\calendar;
use tool_semesterprep\local\dates\date_shifter;

/**
 * Lists academic calendars.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_calendars extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Returns all calendars.
     *
     * @return array
     */
    public static function execute(): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('tool/semesterprep:manageprofiles', $context);
        $shifter = new date_shifter(\core_date::get_server_timezone_object(), 0);
        return array_values(array_map(fn($calendar) => [
            'id' => (int) $calendar->id,
            'name' => $calendar->name,
            'start' => $shifter->day((int) $calendar->termstart),
            'end' => $shifter->day((int) $calendar->termend),
            'breaks' => calendar::breaks($calendar),
        ], calendar::all()));
    }

    /**
     * Result.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Calendar'),
            'name' => new external_value(PARAM_RAW, 'Name, plain text'),
            'start' => new external_value(PARAM_RAW, 'First day of the term, for example 2027-01-11'),
            'end' => new external_value(PARAM_RAW, 'Last day of the term'),
            'breaks' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Name, plain text'),
                'start' => new external_value(PARAM_RAW, 'First day, for example 2027-03-15'),
                'end' => new external_value(PARAM_RAW, 'Last day'),
            ])),
        ]));
    }
}
