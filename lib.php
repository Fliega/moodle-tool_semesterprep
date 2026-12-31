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

/**
 * Entries in the menus of courses and categories.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the page to the menu of a course.
 *
 * @param navigation_node $navigation menu of the course
 * @param stdClass $course course record
 * @param context_course $context context of the course
 */
function tool_semesterprep_extend_navigation_course(navigation_node $navigation, stdClass $course, context_course $context): void {
    if ((int) $course->id !== (int) SITEID && \tool_semesterprep\local\access::can_audit($context)) {
        $navigation->add(
            get_string('pluginname', 'tool_semesterprep'),
            new moodle_url('/admin/tool/semesterprep/course.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'tool_semesterprep',
            new pix_icon('i/calendar', '')
        );
    }
}

/**
 * Adds the page to the menu of a category.
 *
 * @param navigation_node $navigation menu of the category
 * @param context_coursecat $context context of the category
 */
function tool_semesterprep_extend_navigation_category_settings(navigation_node $navigation, context_coursecat $context): void {
    if (has_capability('tool/semesterprep:audit', $context)) {
        $navigation->add(
            get_string('pluginname', 'tool_semesterprep'),
            new moodle_url('/admin/tool/semesterprep/index.php', ['categoryid' => $context->instanceid]),
            navigation_node::TYPE_SETTING,
            null,
            'tool_semesterprep',
            new pix_icon('i/calendar', '')
        );
    }
}
