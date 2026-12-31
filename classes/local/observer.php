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

namespace tool_semesterprep\local;

/**
 * Tidies up after courses and categories.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Removes everything stored about a deleted course.
     *
     * @param \core\event\course_deleted $event event of Moodle
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        foreach (['audits', 'snapshots', 'nudges'] as $table) {
            $DB->delete_records('tool_semesterprep_' . $table, ['courseid' => $event->objectid]);
        }
    }

    /**
     * Keeps the profiles of a deleted category for the whole site, but no longer as a default.
     *
     * @param \core\event\course_category_deleted $event event of Moodle
     */
    public static function category_deleted(\core\event\course_category_deleted $event): void {
        global $DB;
        $DB->execute(
            'UPDATE {tool_semesterprep_profiles} SET categoryid = 0, isdefault = 0 WHERE categoryid = ?',
            [$event->objectid]
        );
    }
}
