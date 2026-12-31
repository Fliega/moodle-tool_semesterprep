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

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use stdClass;
use tool_semesterprep\local\audit\auditor;
use tool_semesterprep\local\audit\finding;
use tool_semesterprep\local\audit\rule_registry;

/**
 * Form in which web services return an audit.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit_result {
    /**
     * Values of an audit.
     *
     * @param stdClass $audit row
     * @return array
     */
    public static function export(stdClass $audit): array {
        $rules = rule_registry::all();
        $result = [];
        foreach (auditor::results($audit) as $row) {
            $result[] = [
                'key' => $row['key'],
                'name' => isset($rules[$row['key']]) ? $rules[$row['key']]->get_name() : $row['key'],
                'area' => $row['area'],
                'status' => $row['status'],
                'weight' => $row['weight'],
                'checked' => $row['checked'],
                'pending' => $row['pending'],
                'total' => $row['total'],
                'findings' => array_map([finding::class, 'describe'], $row['findings']),
            ];
        }
        return [
            'id' => (int) $audit->id,
            'courseid' => (int) $audit->courseid,
            'profileid' => (int) $audit->profileid,
            'finished' => (int) $audit->state === auditor::DONE,
            'running' => auditor::is_running($audit),
            'score' => $audit->score === null ? null : (float) $audit->score,
            'minscore' => (int) $audit->minscore,
            'ready' => (int) $audit->state === auditor::DONE && auditor::is_ready($audit),
            'timecreated' => (int) $audit->timecreated,
            'rules' => $result,
        ];
    }

    /**
     * Description of these values.
     *
     * @return external_single_structure
     */
    public static function structure(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Audit'),
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'profileid' => new external_value(PARAM_INT, 'Audit profile'),
            'finished' => new external_value(PARAM_BOOL, 'All rules are done'),
            'running' => new external_value(PARAM_BOOL, 'Addresses are still being checked in the background'),
            'score' => new external_value(PARAM_FLOAT, 'Per cent', VALUE_REQUIRED, null, NULL_ALLOWED),
            'minscore' => new external_value(PARAM_INT, 'Per cent the course has to reach'),
            'ready' => new external_value(PARAM_BOOL, 'Finished, and the score is high enough'),
            'timecreated' => new external_value(PARAM_INT, 'Time of the audit'),
            'rules' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Rule'),
                'name' => new external_value(PARAM_RAW, 'Name of the rule'),
                'area' => new external_value(PARAM_ALPHA, 'links, accessibility, structure, dates or other'),
                'status' => new external_value(PARAM_ALPHA, 'pass, fail, pending or none'),
                'weight' => new external_value(PARAM_INT, 'Weight in the score'),
                'checked' => new external_value(PARAM_INT, 'Things looked at'),
                'pending' => new external_value(PARAM_INT, 'Things still to look at'),
                'total' => new external_value(PARAM_INT, 'Number of findings'),
                'findings' => new external_multiple_structure(new external_single_structure([
                    'place' => new external_value(PARAM_RAW, 'Activity or section, plain text'),
                    'text' => new external_value(PARAM_RAW, 'What was found, plain text'),
                    'url' => new external_value(PARAM_RAW, 'Page on which it can be repaired'),
                ]), 'At most 200 findings'),
            ])),
        ]);
    }
}
