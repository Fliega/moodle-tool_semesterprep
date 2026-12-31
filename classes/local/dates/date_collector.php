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

namespace tool_semesterprep\local\dates;

use stdClass;

/**
 * Finds all dates of a course that belong to its term.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class date_collector {
    /** @var date_item[]|null result */
    private ?array $items = null;

    /**
     * Constructor.
     *
     * @param stdClass $course course record
     */
    public function __construct(
        /** @var stdClass course record */
        private readonly stdClass $course,
    ) {
    }

    /**
     * The dates, in the order of the course page.
     *
     * @return date_item[] by key
     */
    public function get_items(): array {
        if ($this->items === null) {
            $this->items = [];
            $this->add_course();
            $modinfo = get_fast_modinfo($this->course);
            $instances = $this->load_instances($modinfo);
            $grades = $this->load_grade_items();
            foreach ($modinfo->get_section_info_all() as $section) {
                $this->add_availability('course_sections', (int) $section->id, $section->availability, "section:$section->id", 0);
                foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                    $cm = $modinfo->cms[$cmid];
                    if (!$cm->deletioninprogress) {
                        $this->add_module($cm, $instances[$cm->modname][$cm->instance] ?? null);
                        foreach ($grades["$cm->modname $cm->instance"] ?? [] as $item) {
                            $this->add_grade_item($item, "cm:$cmid", (int) $cmid);
                        }
                    }
                }
            }
            foreach ($grades[''] ?? [] as $item) {
                $this->add_grade_item($item, "grade:$item->id", 0);
            }
        }
        return $this->items;
    }

    /**
     * Rows of the activities, one query for each kind of activity.
     *
     * @param \course_modinfo $modinfo activities of the course
     * @return array module => instance => row
     */
    private function load_instances(\course_modinfo $modinfo): array {
        global $DB;
        $rows = [];
        foreach ($modinfo->instances as $modname => $cms) {
            $columns = date_fields::columns($modname);
            if ($columns) {
                $rows[$modname] = $DB->get_records($modname, ['course' => $this->course->id], '', 'id, ' . implode(', ', $columns));
            }
        }
        return $rows;
    }

    /**
     * Grade items with a date.
     *
     * A quiz that shows its marks only after it has closed notes this date in the gradebook too. If only the closing
     * time moved, the old date would publish the grades while the quiz is still open.
     *
     * @return array "module instance" => rows, everything that is no activity below an empty key
     */
    private function load_grade_items(): array {
        global $DB;
        $rows = [];
        // The numbers 0 and 1 stand for "shown" and "hidden", everything above is a time.
        $items = $DB->get_records_select(
            'grade_items',
            'courseid = ? AND (hidden > 1 OR locktime > 0)',
            [$this->course->id],
            'sortorder, id',
            'id, itemtype, itemmodule, iteminstance, hidden, locktime'
        );
        foreach ($items as $item) {
            $rows[$item->itemtype === 'mod' ? "$item->itemmodule $item->iteminstance" : ''][] = $item;
        }
        return $rows;
    }

    /**
     * Dates of one grade item.
     *
     * @param stdClass $item row of the grade item
     * @param string $group what the dates belong to
     * @param int $cmid activity, 0 for none
     */
    private function add_grade_item(stdClass $item, string $group, int $cmid): void {
        $id = (int) $item->id;
        $hidden = $item->hidden > 1 ? (int) $item->hidden : 0;
        $text = ['date_gradeshidden', 'tool_semesterprep'];
        $this->add('grade_items', $id, 'hidden', $hidden, date_fields::OTHER, $text, $group, $cmid);
        $text = ['date_gradeslocked', 'tool_semesterprep'];
        $this->add('grade_items', $id, 'locktime', (int) $item->locktime, date_fields::OTHER, $text, $group, $cmid);
    }

    /**
     * Start and end of the course.
     */
    private function add_course(): void {
        $id = (int) $this->course->id;
        $start = (int) $this->course->startdate;
        $this->add('course', $id, 'startdate', $start, date_fields::OTHER, ['startdate', 'moodle'], 'course');
        // With this setting the weekly format works out the end by itself.
        $options = course_get_format($this->course)->get_format_options();
        if (empty($options['automaticenddate'])) {
            $this->add('course', $id, 'enddate', (int) $this->course->enddate, date_fields::OTHER, ['enddate', 'moodle'], 'course');
        }
    }

    /**
     * Dates of one activity.
     *
     * @param \cm_info $cm activity
     * @param stdClass|null $instance its row, null if it has no dates of its own
     */
    private function add_module(\cm_info $cm, ?stdClass $instance): void {
        $id = (int) $cm->id;
        $group = "cm:$id";
        if ($instance) {
            foreach (date_fields::all()[$cm->modname] as $column => [$kind, $stringid, $component]) {
                $text = [$stringid, $component];
                $this->add($cm->modname, (int) $instance->id, $column, (int) $instance->$column, $kind, $text, $group, $id);
            }
        }
        $text = ['completionexpected', 'completion'];
        $expected = (int) $cm->completionexpected;
        $this->add('course_modules', $id, 'completionexpected', $expected, date_fields::DUE, $text, $group, $id);
        $this->add_availability('course_modules', $id, $cm->availability, $group, $id);
    }

    /**
     * Adds a date if it is set.
     *
     * @param string $table table
     * @param int $id row
     * @param string $field column
     * @param int $time date, 0 for "not set"
     * @param string $kind kind of date
     * @param string[] $text key and component of the label
     * @param string $group what the date belongs to
     * @param int $cmid activity
     */
    private function add(
        string $table,
        int $id,
        string $field,
        int $time,
        string $kind,
        array $text,
        string $group,
        int $cmid = 0
    ): void {
        if ($time > 0) {
            $key = "$table.$id.$field";
            $this->items[$key] = new date_item($key, $group, $table, $id, $field, $time, $kind, $text, $cmid);
        }
    }

    /**
     * Dates in the restrictions.
     *
     * @param string $table table
     * @param int $id row
     * @param string|null $json restrictions
     * @param string $group what the dates belong to
     * @param int $cmid activity
     */
    private function add_availability(string $table, int $id, ?string $json, string $group, int $cmid): void {
        foreach (availability_dates::find($json) as $position => $date) {
            $key = "$table.$id.availability.$position";
            $text = [$date['from'] ? 'date_restrictfrom' : 'date_restrictuntil', 'tool_semesterprep'];
            $kind = $date['from'] ? date_fields::OPEN : date_fields::DUE;
            $this->items[$key] = new date_item(
                $key,
                $group,
                $table,
                $id,
                'availability',
                $date['time'],
                $kind,
                $text,
                $cmid,
                $position
            );
        }
    }
}
