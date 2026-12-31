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
 * Web services.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'tool_semesterprep_run_audit' => [
        'classname' => 'tool_semesterprep\external\run_audit',
        'description' => 'Check the readiness of a course and return the result.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tool/semesterprep:audit',
    ],
    'tool_semesterprep_get_audit' => [
        'classname' => 'tool_semesterprep\external\get_audit',
        'description' => 'Return the newest audit of a course.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tool/semesterprep:audit',
    ],
    'tool_semesterprep_list_profiles' => [
        'classname' => 'tool_semesterprep\external\list_profiles',
        'description' => 'Return the audit profiles that can be used for a course.',
        'type' => 'read',
        'capabilities' => 'tool/semesterprep:audit',
    ],
    'tool_semesterprep_list_calendars' => [
        'classname' => 'tool_semesterprep\external\list_calendars',
        'description' => 'Return the academic calendars.',
        'type' => 'read',
        'capabilities' => 'tool/semesterprep:manageprofiles',
    ],
    'tool_semesterprep_save_calendar' => [
        'classname' => 'tool_semesterprep\external\save_calendar',
        'description' => 'Create or change an academic calendar, for example from a student information system.',
        'type' => 'write',
        'capabilities' => 'tool/semesterprep:manageprofiles',
    ],
    'tool_semesterprep_preview_date_shift' => [
        'classname' => 'tool_semesterprep\external\preview_date_shift',
        'description' => 'Return the old and the new dates of a course without changing anything.',
        'type' => 'read',
        'capabilities' => 'tool/semesterprep:bulkedit',
    ],
    'tool_semesterprep_apply_date_shift' => [
        'classname' => 'tool_semesterprep\external\apply_date_shift',
        'description' => 'Move the dates of a course as shown in the preview.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tool/semesterprep:bulkedit',
    ],
    'tool_semesterprep_apply_bulk_update' => [
        'classname' => 'tool_semesterprep\external\apply_bulk_update',
        'description' => 'Change settings of several activities and grade categories at once.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tool/semesterprep:bulkedit',
    ],
    'tool_semesterprep_list_snapshots' => [
        'classname' => 'tool_semesterprep\external\list_snapshots',
        'description' => 'Return the changes of a course that can be undone.',
        'type' => 'read',
        'capabilities' => 'tool/semesterprep:rollback',
    ],
    'tool_semesterprep_restore_snapshot' => [
        'classname' => 'tool_semesterprep\external\restore_snapshot',
        'description' => 'Undo one change.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'tool/semesterprep:rollback',
    ],
];

// Off until an administrator switches it on and names the users who may use it.
$services = [
    'Semester Prep' => [
        'functions' => array_keys($functions),
        'restrictedusers' => 1,
        'enabled' => 0,
        'shortname' => 'tool_semesterprep',
    ],
];
