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

namespace tool_semesterprep;

/**
 * Deleting old data.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\task\cleanup_task
 */
final class cleanup_test extends \advanced_testcase {
    /**
     * Old rows go, but the newest audit of a course stays.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        $old = time() - 400 * DAYSECS;
        $audit = ['courseid' => 5, 'profileid' => 1, 'userid' => 2, 'state' => 1,
            'score' => 50, 'minscore' => 80, 'results' => '[]',
            'timecreated' => $old, 'timemodified' => $old];
        $DB->insert_record('tool_semesterprep_audits', $audit);
        $newest = $DB->insert_record('tool_semesterprep_audits', $audit);
        $snapshot = ['courseid' => 5, 'userid' => 2, 'actiontype' => 'dates', 'changecount' => 1,
            'payloadjson' => 'x', 'restored' => 0];
        $DB->insert_record('tool_semesterprep_snapshots', $snapshot + ['timecreated' => $old]);
        $DB->insert_record('tool_semesterprep_snapshots', $snapshot + ['timecreated' => time()]);
        $DB->insert_record('tool_semesterprep_links', ['urlhash' => sha1('a'), 'state' => 'ok', 'httpcode' => 200, 'target' => '',
            'timechecked' => $old]);
        $task = new task\cleanup_task();
        $this->assertNotEmpty($task->get_name());
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertEquals([$newest], $DB->get_fieldset_select('tool_semesterprep_audits', 'id', ''));
        $this->assertSame(1, $DB->count_records('tool_semesterprep_snapshots'));
        $this->assertSame(0, $DB->count_records('tool_semesterprep_links'));
    }
}
