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

namespace tool_semesterprep\local\change;

use stdClass;

/**
 * Snapshots: the old and new values of everything one action has changed.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snapshot {
    /** @var string dates were moved */
    public const DATES = 'dates';

    /** @var string settings were changed in the course matrix */
    public const MATRIX = 'matrix';

    /** @var string an earlier change was undone */
    public const ROLLBACK = 'rollback';

    /**
     * Stores the changes of one action.
     *
     * @param int $courseid course
     * @param int $userid who did it
     * @param string $action one of the constants
     * @param change[] $changes what was changed
     * @return int id of the snapshot
     */
    public static function store(int $courseid, int $userid, string $action, array $changes): int {
        global $DB;
        $json = json_encode(
            ['v' => 1, 'changes' => array_map(fn($change) => $change->pack(), array_values($changes))],
            JSON_THROW_ON_ERROR
        );
        return $DB->insert_record('tool_semesterprep_snapshots', (object) [
            'courseid' => $courseid,
            'userid' => $userid,
            'actiontype' => $action,
            'changecount' => count($changes),
            // Compressed JSON is binary, and text columns take text only.
            'payloadjson' => base64_encode(gzcompress($json, 9)),
            'restored' => 0,
            'timecreated' => time(),
        ]);
    }

    /**
     * Reads the changes of a snapshot.
     *
     * @param stdClass $record row of the table
     * @return change[]
     */
    public static function changes(stdClass $record): array {
        $binary = base64_decode($record->payloadjson, true);
        // The limit stops a damaged or prepared row from filling the memory.
        $json = $binary === false ? false : @gzuncompress($binary, 64 * 1024 * 1024);
        $data = $json === false ? null : json_decode($json, true);
        if (!is_array($data) || !isset($data['changes'])) {
            throw new \moodle_exception('error_snapshot', 'tool_semesterprep');
        }
        return array_map(fn($row) => change::unpack($row), $data['changes']);
    }

    /**
     * Undoes one action. Values somebody has changed since then stay as they are.
     *
     * @param stdClass $record snapshot
     * @param int $userid who undoes it
     * @return applied
     */
    public static function restore(stdClass $record, int $userid): applied {
        global $DB;
        if ($record->restored) {
            throw new \moodle_exception('error_restored', 'tool_semesterprep');
        }
        // Same order as before: hidden grades were noted after the activity that hid them, and are put back after it.
        $changes = array_map(fn($change) => $change->reversed(), self::changes($record));
        $applier = new applier((int) $record->courseid, $userid);
        $result = $applier->apply($changes, self::ROLLBACK, function () use ($DB, $record): void {
            // Asked again inside of the lock: two people may press the button at the same moment.
            if ($DB->get_field('tool_semesterprep_snapshots', 'restored', ['id' => $record->id], MUST_EXIST)) {
                throw new \moodle_exception('error_restored', 'tool_semesterprep');
            }
            $DB->set_field('tool_semesterprep_snapshots', 'restored', time(), ['id' => $record->id]);
        });
        \tool_semesterprep\event\snapshot_restored::create([
            'context' => \context_course::instance($record->courseid),
            'objectid' => $record->id,
            'userid' => $userid,
            'other' => ['restored' => count($result->changes), 'kept' => count($result->conflicts)],
        ])->trigger();
        return $result;
    }
}
