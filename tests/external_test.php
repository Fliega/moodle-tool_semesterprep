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

use core_external\external_api;

/**
 * Web services and their rights.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\external\apply_bulk_update
 * @covers     \tool_semesterprep\external\apply_date_shift
 * @covers     \tool_semesterprep\external\audit_result
 * @covers     \tool_semesterprep\external\get_audit
 * @covers     \tool_semesterprep\external\list_calendars
 * @covers     \tool_semesterprep\external\list_profiles
 * @covers     \tool_semesterprep\external\list_snapshots
 * @covers     \tool_semesterprep\external\preview_date_shift
 * @covers     \tool_semesterprep\external\restore_snapshot
 * @covers     \tool_semesterprep\external\run_audit
 * @covers     \tool_semesterprep\external\save_calendar
 * @covers     \tool_semesterprep\local\access
 */
final class external_test extends \advanced_testcase {
    /** @var \stdClass course */
    private \stdClass $course;

    /** @var \stdClass assignment */
    private \stdClass $assign;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['startdate' => strtotime('2026-09-07')]);
        $this->assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id,
            'duedate' => strtotime('2026-10-12 23:59')]);
    }

    /**
     * Calls a function in the way the server does.
     *
     * @param string $name name without prefix
     * @param array $args arguments by name
     * @return array|string result, or the code of the error
     */
    private function call_service(string $name, array $args = []) {
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function("tool_semesterprep_$name", $args, false);
        return $result['error'] ? $result['exception']->errorcode : $result['data'];
    }

    /**
     * Whole way of a teacher: audit, preview, change, matrix, history, undo.
     */
    public function test_teacher(): void {
        global $DB;
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $id = ['courseid' => $this->course->id];
        $this->assertSame('error_noaudit', $this->call_service('get_audit', $id));
        $audit = $this->call_service('run_audit', $id);
        $this->assertTrue($audit['finished']);
        $this->assertSame($audit, $this->call_service('get_audit', $id));
        $profiles = $this->call_service('list_profiles', $id);
        $this->assertCount(1, array_filter(array_column($profiles, 'assigned')));
        $this->assertSame('error_noprofile', $this->call_service('run_audit', $id + ['profileid' => 999999]));

        $shift = $id + ['newstart' => '2027-01-11'];
        $preview = $this->call_service('preview_date_shift', $shift);
        $this->assertSame(126, $preview['days']);
        $due = "assign.{$this->assign->id}.duedate";
        $this->assertContains($due, array_column($preview['dates'], 'key'));
        $this->assertSame('error_previewold', $this->call_service('apply_date_shift', $shift + ['hash' => 'x']));
        $this->assertSame('error_day', $this->call_service('preview_date_shift', $id + ['newstart' => '2027-02-30']));
        $result = $this->call_service('apply_date_shift', $shift + ['hash' => $preview['hash']]);
        $this->assertSame(count($preview['dates']), $result['changed']);

        $edit = ['target' => 'cm', 'id' => $this->assign->cmid, 'field' => 'visible', 'value' => 'hide', 'old' => 'show'];
        $changed = $this->call_service('apply_bulk_update', $id + ['edits' => [$edit]]);
        $this->assertGreaterThan(0, $changed['snapshotid']);
        $again = $this->call_service('apply_bulk_update', $id + ['edits' => [$edit]]);
        $this->assertSame('changedmeanwhile', $again['problems'][0]['reason']);
        $this->assertNotEmpty($again['problems'][0]['message']);

        $history = $this->call_service('list_snapshots', $id);
        $this->assertSame(['matrix', 'dates'], array_column($history, 'action'));
        $this->assertGreaterThan(0, $this->call_service('restore_snapshot', ['snapshotid' => $result['snapshotid']])['changed']);
        $this->assertEquals($this->assign->duedate, $DB->get_field('assign', 'duedate', ['id' => $this->assign->id]));
    }

    /**
     * Calls that change or show something, with arguments that would work for a teacher.
     *
     * @return array[]
     */
    private function calls(): array {
        global $DB;
        $snapshot = $DB->insert_record('tool_semesterprep_snapshots', ['courseid' => $this->course->id, 'userid' => 2,
            'actiontype' => 'dates', 'changecount' => 0, 'payloadjson' => base64_encode(gzcompress('[]')),
                'restored' => 0, 'timecreated' => time()]);
        $id = ['courseid' => $this->course->id];
        return [
            'run_audit' => $id, 'get_audit' => $id, 'list_profiles' => $id, 'list_snapshots' => $id,
            'preview_date_shift' => $id + ['days' => 7], 'apply_date_shift' => $id + ['days' => 7, 'hash' => 'x'],
            'apply_bulk_update' => $id + ['edits' => []], 'restore_snapshot' => ['snapshotid' => $snapshot],
        ];
    }

    /**
     * Students, non-editing teachers and strangers are refused everywhere.
     */
    public function test_refused(): void {
        $calls = $this->calls();
        foreach (['student', 'teacher'] as $role) {
            $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, $role));
            foreach ($calls as $name => $args) {
                if ($role === 'teacher' && in_array($name, ['run_audit', 'get_audit', 'list_profiles'])) {
                    continue;
                }
                $this->assertSame('nopermissions', $this->call_service($name, $args), "$role $name");
            }
            $this->assertSame('nopermissions', $this->call_service('list_calendars'));
            $this->assertSame('nopermissions', $this->call_service(
                'save_calendar',
                ['name' => 'X', 'start' => '2027-01-11', 'end' => '2027-04-30']
            ));
        }
        $this->setUser($this->getDataGenerator()->create_user());
        foreach ($calls as $name => $args) {
            $this->assertSame('requireloginerror', $this->call_service($name, $args), $name);
        }
    }

    /**
     * Rights of Moodle that were taken away count here as well.
     */
    public function test_rights_of_moodle_count(): void {
        global $DB;
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $module = \context_module::instance($this->assign->cmid);
        $course = \context_course::instance($this->course->id);
        $id = ['courseid' => $this->course->id];
        $edit = fn($field, $value) => $id + ['edits' => [['target' => 'cm', 'id' => $this->assign->cmid, 'field' => $field,
            'value' => $value]]];
        role_change_permission($role, $module, 'moodle/course:activityvisibility', CAP_PROHIBIT);
        $this->setUser($teacher);
        $this->assertSame('nopermissions', $this->call_service('apply_bulk_update', $edit('visible', 'hide')));
        role_change_permission($role, $module, 'moodle/course:manageactivities', CAP_PROHIBIT);
        $this->assertSame('nopermissions', $this->call_service('apply_bulk_update', $edit('late', 'never')));
        $preview = $this->call_service('preview_date_shift', $id + ['days' => 7]);
        $apply = $id + ['days' => 7, 'hash' => $preview['hash']];
        $this->assertSame('nopermissions', $this->call_service('apply_date_shift', $apply));
        role_change_permission($role, $course, 'moodle/course:viewhiddenactivities', CAP_PROHIBIT);
        $this->assertSame('nopermissions', $this->call_service('run_audit', $id));
        $this->assertEquals($this->assign->duedate, $DB->get_field('assign', 'duedate', ['id' => $this->assign->id]));
    }

    /**
     * Calendars from another system.
     */
    public function test_calendars(): void {
        $this->setAdminUser();
        $breaks = [['name' => 'A & B', 'start' => '2027-03-15', 'end' => '2027-03-19']];
        $new = $this->call_service('save_calendar', ['name' => 'Spring', 'start' => '2027-01-11', 'end' => '2027-04-30',
            'breaks' => $breaks]);
        $this->assertSame([['id' => $new['id'], 'name' => 'Spring', 'start' => '2027-01-11', 'end' => '2027-04-30',
            'breaks' => $breaks]], $this->call_service('list_calendars'));
        $this->assertSame('error_term', $this->call_service('save_calendar', ['name' => 'S', 'start' => 'x', 'end' => 'y']));
        $this->assertSame('error_frontpage', $this->call_service('run_audit', ['courseid' => SITEID]));
    }
}
