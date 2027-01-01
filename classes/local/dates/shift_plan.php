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
use tool_semesterprep\local\change\change;

/**
 * Preview of moved dates, and the changes that make it real.
 *
 * The preview is worked out again when it is applied. Its hash tells whether the course is still the one the person
 * has looked at.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class shift_plan {
    /** @var int largest distance in days, a bit more than ten years */
    public const MAX_DAYS = 3700;

    /** @var date_item[] dates of the course */
    private array $items;

    /** @var array new dates by key, see date_shifter::shift_group() */
    private array $new = [];

    /** @var int days the dates move */
    public readonly int $days;

    /** @var stdClass|null calendar */
    public readonly ?stdClass $calendar;

    /**
     * Constructor.
     *
     * @param stdClass $course course record
     * @param int $days days to add
     * @param int $calendarid academic calendar, 0 for none
     * @param string $mode what happens with dates in breaks, a constant of date_shifter
     */
    public function __construct(
        /** @var stdClass course record */
        private readonly stdClass $course,
        int $days,
        int $calendarid = 0,
        string $mode = date_shifter::SAMEWEEKDAY,
    ) {
        if (abs($days) > self::MAX_DAYS) {
            throw new \moodle_exception('error_days', 'tool_semesterprep');
        }
        if (!in_array($mode, date_shifter::modes(), true)) {
            throw new \invalid_parameter_exception('mode');
        }
        $this->days = $days;
        $this->calendar = $calendarid ? calendar::get($calendarid) : null;
        $this->items = (new date_collector($course))->get_items();
        $breaks = $this->calendar ? calendar::breaks($this->calendar) : [];
        $shifter = new date_shifter(\core_date::get_server_timezone_object(), $days, $breaks, $mode);
        foreach ($this->groups() as $group => $keys) {
            $times = array_map(fn($key) => $this->items[$key]->time, array_combine($keys, $keys));
            if ($group === 'course') {
                // Start and end of the course are given by the term, also when they touch a holiday.
                $this->new += array_map(fn($time) => ['time' => $shifter->shift_plain($time), 'break' => null], $times);
            } else {
                $this->new += $shifter->shift_group($times);
            }
        }
    }

    /**
     * Days between the start of the course and a new start.
     *
     * @param stdClass $course course record
     * @param string $newstart first day of the new term as Y-m-d
     * @return int
     */
    public static function days_to(stdClass $course, string $newstart): int {
        if (!calendar::is_day($newstart)) {
            throw new \moodle_exception('error_day', 'tool_semesterprep');
        }
        return date_shifter::days_between(self::start_day($course), $newstart);
    }

    /**
     * First day of the course.
     *
     * @param stdClass $course course record
     * @return string Y-m-d
     */
    public static function start_day(stdClass $course): string {
        $shifter = new date_shifter(\core_date::get_server_timezone_object(), 0);
        return $shifter->day((int) $course->startdate);
    }

    /**
     * Dates by activity, in the order of the course page.
     *
     * @return array group => keys of its dates
     */
    public function groups(): array {
        $groups = [];
        foreach ($this->items as $key => $item) {
            $groups[$item->group][] = $key;
        }
        return $groups;
    }

    /**
     * A date with its new value.
     *
     * @param string $key date
     * @return array [date_item, new time, name of the break that moved it or null]
     */
    public function get(string $key): array {
        return [$this->items[$key], $this->new[$key]['time'], $this->new[$key]['break']];
    }

    /**
     * Number of dates.
     *
     * @return int
     */
    public function count(): int {
        return count($this->items);
    }

    /**
     * Fingerprint of the preview.
     *
     * @return string
     */
    public function hash(): string {
        $lines = [];
        foreach ($this->items as $key => $item) {
            $lines[] = $key . ' ' . $item->time . ' ' . $this->new[$key]['time'];
        }
        return sha1(implode("\n", $lines));
    }

    /**
     * Does a new date lie behind the last day of the term?
     *
     * @param string $key date
     * @return bool
     */
    public function is_after_term(string $key): bool {
        return $this->calendar && $this->new[$key]['time'] >= date_shifter::add((int) $this->calendar->termend, 1);
    }

    /**
     * Things the person should know before moving the dates.
     *
     * @return string[]
     */
    public function warnings(): array {
        global $DB;
        $warnings = [];
        $id = $this->course->id;
        $attempts = $DB->record_exists_sql(
            "SELECT 1 FROM {quiz_attempts} qa JOIN {quiz} q ON q.id = qa.quiz WHERE q.course = ? AND qa.preview = 0",
            [$id]
        );
        $work = $attempts || $DB->record_exists_sql(
            "SELECT 1 FROM {assign_submission} s JOIN {assign} a ON a.id = s.assignment WHERE a.course = ? AND s.status = ?",
            [$id, 'submitted']
        );
        if ($work) {
            $warnings[] = get_string('dates_warnwork', 'tool_semesterprep');
        }
        $overrides = 0;
        foreach (['assign' => 'assignid', 'quiz' => 'quiz', 'lesson' => 'lessonid'] as $modname => $column) {
            $overrides += $DB->count_records_sql(
                "SELECT COUNT(1) FROM {{$modname}_overrides} o JOIN {{$modname}} m ON m.id = o.$column WHERE m.course = ?",
                [$id]
            );
        }
        if ($overrides) {
            $warnings[] = get_string('dates_warnoverrides', 'tool_semesterprep', $overrides);
        }
        return $warnings;
    }

    /**
     * The changes for the applier.
     *
     * @param string[] $skip keys of dates that stay as they are
     * @return change[]
     */
    public function changes(array $skip = []): array {
        global $DB;
        $skip = array_flip($skip);
        $changes = $positions = $cmids = [];
        foreach ($this->items as $key => $item) {
            if (isset($skip[$key])) {
                continue;
            }
            $time = $this->new[$key]['time'];
            if ($item->position < 0) {
                $changes[] = new change($item->table, $item->id, $item->field, (string) $item->time, (string) $time, $item->cmid);
            } else {
                // All dates in one tree of restrictions are one value of the database.
                $positions[$item->table][$item->id][$item->position] = $time;
                $cmids[$item->table][$item->id] = $item->cmid;
            }
        }
        foreach ($positions as $table => $rows) {
            $trees = $DB->get_records_list($table, 'id', array_keys($rows), '', 'id, availability');
            foreach ($rows as $id => $times) {
                $old = $trees[$id]->availability;
                $new = availability_dates::replace($old, $times);
                $changes[] = new change($table, $id, 'availability', $old, $new, $cmids[$table][$id]);
            }
        }
        return array_values(array_filter($changes, fn($change) => !$change->is_empty()));
    }
}
