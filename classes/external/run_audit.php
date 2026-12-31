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
use tool_semesterprep\local\audit\auditor;
use tool_semesterprep\local\audit\profile;

/**
 * Starts an audit.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_audit extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'profileid' => new external_value(PARAM_INT, 'Audit profile, 0 for the default of the course', VALUE_DEFAULT, 0),
            'again' => new external_value(PARAM_BOOL, 'Ask again for addresses that did not work', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Audits a course.
     *
     * @param int $courseid course
     * @param int $profileid audit profile
     * @param bool $again ask again for addresses that did not work
     * @return array
     */
    public static function execute(int $courseid, int $profileid = 0, bool $again = false): array {
        global $USER;
        [
            'courseid' => $courseid,
            'profileid' => $profileid,
            'again' => $again,
        ] = self::validate_parameters(self::execute_parameters(), compact('courseid', 'profileid', 'again'));
        [$course] = access::course_for_service($courseid, 'audit');
        // Only profiles of the own categories: names and rules of others are none of their business.
        $profile = $profileid ? (profile::for_course($course)[$profileid] ?? null) : profile::assigned($course);
        if (!$profile) {
            throw new \moodle_exception('error_noprofile', 'tool_semesterprep');
        }
        return audit_result::export(auditor::run($course, $profile, (int) $USER->id, $again));
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return audit_result::structure();
    }
}
