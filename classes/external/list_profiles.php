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
use tool_semesterprep\local\audit\profile;

/**
 * Lists audit profiles.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_profiles extends external_api {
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
     * Returns the profiles that can be used for a course.
     *
     * @param int $courseid course
     * @return array
     */
    public static function execute(int $courseid): array {
        ['courseid' => $courseid] = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);
        [$course] = access::course_for_service($courseid, 'audit');
        $assigned = profile::assigned($course);
        return array_values(array_map(fn($profile) => [
            'id' => (int) $profile->id,
            'name' => $profile->name,
            'categoryid' => (int) $profile->categoryid,
            'minpassscore' => (int) $profile->minpassscore,
            'assigned' => $assigned && $assigned->id === $profile->id,
        ], profile::for_course($course)));
    }

    /**
     * Result.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Profile'),
            'name' => new external_value(PARAM_RAW, 'Name, plain text'),
            'categoryid' => new external_value(PARAM_INT, 'Category, 0 for the whole site'),
            'minpassscore' => new external_value(PARAM_INT, 'Score a course has to reach'),
            'assigned' => new external_value(PARAM_BOOL, 'This profile counts for the course'),
        ]));
    }
}
