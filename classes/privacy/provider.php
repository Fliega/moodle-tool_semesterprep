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

namespace tool_semesterprep\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy.
 *
 * The plugin stores who has checked or changed a course and who was reminded. Audits and snapshots belong to the
 * course: when a person is erased, they stay without the name.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var array tables with a person: name of the table => columns to export */
    private const TABLES = [
        'audits' => ['score', 'minscore'],
        'snapshots' => ['actiontype', 'changecount', 'restored'],
        'nudges' => ['stage', 'startdate', 'score'],
    ];

    /**
     * What is stored and what is sent.
     *
     * @param collection $collection list
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        foreach (self::TABLES as $table => $columns) {
            $fields = [];
            foreach (['courseid', 'userid', ...$columns, 'timecreated'] as $column) {
                $fields[$column] = "privacy:metadata:$table:$column";
            }
            $collection->add_database_table("tool_semesterprep_$table", $fields, "privacy:metadata:$table");
        }
        $collection->add_external_location_link('webservers', [
            'url' => 'privacy:metadata:webservers:url',
        ], 'privacy:metadata:webservers');
        return $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
    }

    /**
     * Courses with data about a person.
     *
     * @param int $userid person
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (array_keys(self::TABLES) as $table) {
            $list->add_from_sql(
                "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {tool_semesterprep_$table} t ON t.courseid = ctx.instanceid
                  WHERE ctx.contextlevel = :level AND t.userid = :userid",
                ['level' => CONTEXT_COURSE, 'userid' => $userid]
            );
        }
        return $list;
    }

    /**
     * People with data in a course.
     *
     * @param userlist $userlist list to fill
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_course) {
            return;
        }
        foreach (array_keys(self::TABLES) as $table) {
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {tool_semesterprep_$table} WHERE courseid = :courseid AND userid <> 0",
                ['courseid' => $context->instanceid]
            );
        }
    }

    /**
     * Exports the data of a person.
     *
     * @param approved_contextlist $contextlist person and courses
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            foreach (self::TABLES as $table => $columns) {
                $conditions = ['courseid' => $context->instanceid, 'userid' => $contextlist->get_user()->id];
                $fields = 'id, ' . implode(', ', $columns) . ', timecreated';
                $rows = $DB->get_records("tool_semesterprep_$table", $conditions, 'id', $fields);
                if ($rows) {
                    $path = [get_string('pluginname', 'tool_semesterprep'), get_string("privacy:path:$table", 'tool_semesterprep')];
                    writer::with_context($context)->export_data($path, (object) ['entries' => array_map(
                        [self::class, 'readable'],
                        array_values($rows)
                    )]);
                }
            }
        }
    }

    /**
     * A row for the export, with readable times.
     *
     * @param \stdClass $row row
     * @return \stdClass
     */
    private static function readable(\stdClass $row): \stdClass {
        unset($row->id);
        foreach (['timecreated', 'startdate', 'restored'] as $field) {
            if (!empty($row->$field)) {
                $row->$field = transform::datetime($row->$field);
            }
        }
        return $row;
    }

    /**
     * Removes all people from a course.
     *
     * @param \context $context course
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        if ($context instanceof \context_course) {
            self::forget((int) $context->instanceid, 'userid <> 0', []);
        }
    }

    /**
     * Removes a person from courses.
     *
     * @param approved_contextlist $contextlist person and courses
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                self::forget((int) $context->instanceid, 'userid = :userid', ['userid' => $contextlist->get_user()->id]);
            }
        }
    }

    /**
     * Removes several people from a course.
     *
     * @param approved_userlist $userlist course and people
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        if ($context instanceof \context_course && $userlist->get_userids()) {
            [$in, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
            self::forget((int) $context->instanceid, "userid $in", $params);
        }
    }

    /**
     * Deletes reminders and takes the name out of audits and snapshots.
     *
     * @param int $courseid course
     * @param string $where condition for the people
     * @param array $params values of the condition
     */
    private static function forget(int $courseid, string $where, array $params): void {
        global $DB;
        $where = "courseid = :courseid AND $where";
        $params['courseid'] = $courseid;
        $DB->delete_records_select('tool_semesterprep_nudges', $where, $params);
        foreach (['audits', 'snapshots'] as $table) {
            $DB->set_field_select("tool_semesterprep_$table", 'userid', 0, $where, $params);
        }
    }
}
