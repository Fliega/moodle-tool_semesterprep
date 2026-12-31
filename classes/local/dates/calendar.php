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
 * Academic calendars: first and last day of a term, and the days without teaching.
 *
 * Breaks are stored as plain days (2027-03-15), because a holiday is a day and not a moment.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar {
    /** @var int breaks in one calendar */
    public const MAX_BREAKS = 60;

    /**
     * All calendars, the latest term first.
     *
     * @return stdClass[] rows by id
     */
    public static function all(): array {
        global $DB;
        return $DB->get_records('tool_semesterprep_calendars', null, 'termstart DESC, name, id');
    }

    /**
     * One calendar.
     *
     * @param int $id calendar
     * @return stdClass
     */
    public static function get(int $id): stdClass {
        global $DB;
        return $DB->get_record('tool_semesterprep_calendars', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Breaks of a calendar, in order.
     *
     * @param stdClass $calendar row
     * @return array list of ['name', 'start', 'end'], days as Y-m-d
     */
    public static function breaks(stdClass $calendar): array {
        $breaks = json_decode((string) $calendar->blackoutdatesjson, true);
        return is_array($breaks) ? $breaks : [];
    }

    /**
     * Creates or changes a calendar.
     *
     * @param int $id calendar, 0 for a new one
     * @param string $name name
     * @param string $start first day of the term as Y-m-d
     * @param string $end last day of the term as Y-m-d
     * @param array $breaks list of ['name', 'start', 'end']
     * @return int id
     */
    public static function save(int $id, string $name, string $start, string $end, array $breaks): int {
        global $DB;
        $error = self::check($name, $start, $end, $breaks);
        if ($error) {
            throw new \moodle_exception($error, 'tool_semesterprep');
        }
        $zone = \core_date::get_server_timezone_object();
        $clean = [];
        foreach ($breaks as $break) {
            $clean[] = [
                'name' => \core_text::substr(trim($break['name']), 0, 100),
                'start' => $break['start'],
                'end' => $break['end'],
            ];
        }
        usort($clean, fn($a, $b) => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);
        $record = (object) [
            'name' => trim($name),
            'termstart' => (new \DateTimeImmutable($start, $zone))->getTimestamp(),
            'termend' => (new \DateTimeImmutable($end, $zone))->getTimestamp(),
            'blackoutdatesjson' => json_encode($clean, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ];
        if ($id) {
            $record->id = self::get($id)->id;
            $DB->update_record('tool_semesterprep_calendars', $record);
            return $id;
        }
        $record->timecreated = $record->timemodified;
        return $DB->insert_record('tool_semesterprep_calendars', $record);
    }

    /**
     * Finds the first mistake in the data of a calendar.
     *
     * @param string $name name
     * @param string $start first day
     * @param string $end last day
     * @param array $breaks breaks
     * @return string key of the message, empty if all is well
     */
    public static function check(string $name, string $start, string $end, array $breaks): string {
        if (trim($name) === '' || \core_text::strlen(trim($name)) > 255) {
            return 'error_name';
        }
        if (!self::is_day($start) || !self::is_day($end) || $end <= $start) {
            return 'error_term';
        }
        if (count($breaks) > self::MAX_BREAKS) {
            return 'error_breaks';
        }
        foreach ($breaks as $break) {
            if (!self::is_day($break['start']) || !self::is_day($break['end']) || $break['end'] < $break['start']) {
                return 'error_break';
            }
            // A break of more than a hundred days is a slip of the pen, and it would push dates into the next year.
            if ((new \DateTime($break['start']))->diff(new \DateTime($break['end']))->days > 100) {
                return 'error_break';
            }
        }
        return '';
    }

    /**
     * Is this a real day in the form 2027-03-15?
     *
     * @param string $day text
     * @return bool
     */
    public static function is_day(string $day): bool {
        return preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D', $day, $part) && checkdate((int) $part[2], (int) $part[3], (int) $part[1]);
    }

    /**
     * Deletes a calendar.
     *
     * @param int $id calendar
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records('tool_semesterprep_calendars', ['id' => $id]);
    }
}
