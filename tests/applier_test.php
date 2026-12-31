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

use tool_semesterprep\local\change\applied;
use tool_semesterprep\local\change\applier;
use tool_semesterprep\local\change\change;
use tool_semesterprep\local\change\snapshot;
use tool_semesterprep\local\dates\shift_plan;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Writing changes and undoing them.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\change\applier
 * @covers     \tool_semesterprep\local\change\snapshot
 * @covers     \tool_semesterprep\local\change\change
 * @covers     \tool_semesterprep\local\dates\shift_plan
 * @covers     \tool_semesterprep\local\dates\date_collector
 * @covers     \tool_semesterprep\local\dates\availability_dates
 */
final class applier_test extends \advanced_testcase {
    /** @var \stdClass course of the test */
    private \stdClass $course;

    /** @var \stdClass[] activities by name */
    private array $modules = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $day = fn($text) => strtotime($text);
        $this->course = $generator->create_course(['startdate' => $day('2026-09-07 00:00'), 'enddate' => $day('2026-12-18 23:59'),
            'numsections' => 2, 'enablecompletion' => 1], ['createsections' => true]);
        $condition = fn($time) => json_encode(['op' => '&', 'showc' => [true, true], 'c' => [
            ['type' => 'date', 'd' => '>=', 't' => $day($time)],
            ['op' => '|', 'c' => [['type' => 'date', 'd' => '<', 't' => $day($time) + WEEKSECS], ['type' => 'profile',
                'sf' => 'email', 'op' => 'contains', 'v' => '1790000000']]],
        ]]);
        $create = fn($type, $data) => $generator->create_module($type, $data + ['course' => $this->course->id, 'section' => 1]);
        $this->modules = [
            'assign' => $create('assign', ['name' => 'Essay', 'allowsubmissionsfromdate' => $day('2026-09-14 08:00'),
                'duedate' => $day('2026-10-12 23:59'), 'cutoffdate' => $day('2026-10-14 23:59'), 'gradingduedate' =>
                $day('2026-10-26 23:59'), 'completion' => 2, 'completionview' => 1,
                    'completionexpected' => $day('2026-10-12 23:59')]),
            'quiz' => $create('quiz', ['timeopen' => $day('2026-10-05 09:00'), 'timeclose' => $day('2026-10-09 20:00')]),
            'forum' => $create('forum', ['duedate' => $day('2026-11-02 12:00'), 'cutoffdate' => $day('2026-11-03 12:00')]),
            'lesson' => $create('lesson', ['available' => $day('2026-10-05 09:00'), 'deadline' => $day('2026-10-19 09:00')]),
            'workshop' => $create('workshop', ['submissionstart' => $day('2026-10-05 09:00'),
                'submissionend' => $day('2026-10-19 09:00')]),
            'page' => $create('page', ['availability' => $condition('2026-09-21 08:00')]),
        ];
    }

    /**
     * Everything an undo has to bring back.
     *
     * @return array table => rows
     */
    private function state(): array {
        global $DB;
        grade_regrade_final_grades($this->course->id);
        $state = ['course' => $DB->get_records('course', ['id' => $this->course->id], '', 'id, startdate, enddate')];
        foreach (['assign', 'quiz', 'forum', 'lesson', 'workshop', 'course_modules', 'course_sections'] as $table) {
            $state[$table] = $DB->get_records($table, ['course' => $this->course->id], 'id');
        }
        $state['grade_items'] = $DB->get_records('grade_items', ['courseid' => $this->course->id], 'id');
        $state['grade_categories'] = $DB->get_records('grade_categories', ['courseid' => $this->course->id], 'id');
        $state['event'] = $DB->get_records(
            'event',
            ['courseid' => $this->course->id],
            'modulename, instance, eventtype',
            'id, modulename, instance, eventtype, timestart, visible'
        );
        foreach ($state as $table => $rows) {
            foreach ($rows as $row) {
                unset($row->timemodified, $row->needsupdate);
                if ($table === 'event') {
                    unset($row->id);
                }
            }
            $state[$table] = array_values($rows);
        }
        return json_decode(json_encode($state), true);
    }

    /**
     * Applies a plan to the new start 11 January 2027.
     *
     * @param array $skip dates to leave out
     * @return applied
     */
    private function shift(array $skip = []): applied {
        $calendar = $this->getDataGenerator()->get_plugin_generator('tool_semesterprep')->create_calendar(['name' => 'Spring',
            'start' => '2027-01-11', 'end' => '2027-04-30', 'breaks' => 'Presidents Day:2027-02-15:2027-02-15']);
        $course = get_course($this->course->id);
        $plan = new shift_plan($course, shift_plan::days_to($course, '2027-01-11'), $calendar);
        return (new applier($this->course->id, 2))->apply($plan->changes($skip), snapshot::DATES);
    }

    /**
     * All dates move, those on a holiday move further, and the calendar follows.
     */
    public function test_shift(): void {
        global $DB;
        $result = $this->shift();
        $this->assertSame([], $result->conflicts);
        $date = fn($table, $id, $field) => date('Y-m-d H:i', $DB->get_field($table, $field, ['id' => $id]));
        $this->assertSame('2027-01-11 00:00', $date('course', $this->course->id, 'startdate'));
        $this->assertSame('2027-04-23 23:59', $date('course', $this->course->id, 'enddate'));
        $assign = $this->modules['assign'];
        $this->assertSame('2027-01-18 08:00', $date('assign', $assign->id, 'allowsubmissionsfromdate'));
        $this->assertSame('2027-02-22 23:59', $date('assign', $assign->id, 'duedate'));
        $this->assertSame('2027-02-22 23:59', $date('course_modules', $assign->cmid, 'completionexpected'));
        $this->assertGreaterThanOrEqual(
            $DB->get_field('assign', 'duedate', ['id' => $assign->id]),
            $DB->get_field('assign', 'cutoffdate', ['id' => $assign->id])
        );
        $this->assertSame('2027-02-08 09:00', $date('quiz', $this->modules['quiz']->id, 'timeopen'));
        $event = $DB->get_field('event', 'timestart', ['modulename' => 'assign', 'instance' => $assign->id, 'eventtype' => 'due']);
        $this->assertSame('2027-02-22 23:59', date('Y-m-d H:i', $event));
        $json = $DB->get_field('course_modules', 'availability', ['id' => $this->modules['page']->cmid]);
        $this->assertStringContainsString('"t":' . strtotime('2027-01-25 08:00'), $json);
        $this->assertStringContainsString('"t":' . strtotime('2027-02-01 08:00'), $json);
        $this->assertStringContainsString('"v":"1790000000"', $json);
    }

    /**
     * An undo brings back exactly the state of before, and can itself be undone.
     */
    public function test_undo(): void {
        global $DB;
        $before = $this->state();
        $first = $this->shift();
        $after = $this->state();
        $this->assertNotEquals($before, $after);
        $record = fn($id) => $DB->get_record('tool_semesterprep_snapshots', ['id' => $id]);
        $undone = snapshot::restore($record($first->snapshotid), 2);
        $this->assertEquals($before, $this->state());
        $this->assertGreaterThan(0, $record($first->snapshotid)->restored);
        snapshot::restore($record($undone->snapshotid), 2);
        $this->assertEquals($after, $this->state());
        $this->expectExceptionMessage(get_string('error_restored', 'tool_semesterprep'));
        snapshot::restore($record($first->snapshotid), 2);
    }

    /**
     * Dates without a tick stay.
     */
    public function test_skip(): void {
        global $DB;
        $id = $this->modules['assign']->id;
        $this->shift(["assign.$id.duedate"]);
        $this->assertEquals($this->modules['assign']->duedate, $DB->get_field('assign', 'duedate', ['id' => $id]));
        $this->assertNotEquals($this->modules['assign']->cutoffdate, $DB->get_field('assign', 'cutoffdate', ['id' => $id]));
    }

    /**
     * What somebody has changed since then is not overwritten by an undo.
     */
    public function test_conflict(): void {
        global $DB;
        $result = $this->shift();
        $new = strtotime('2027-03-01 12:00');
        $DB->set_field('assign', 'duedate', $new, ['id' => $this->modules['assign']->id]);
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $this->modules['forum']->cmid]);
        $record = $DB->get_record('tool_semesterprep_snapshots', ['id' => $result->snapshotid]);
        $undone = snapshot::restore($record, 2);
        $this->assertCount(3, $undone->conflicts);
        $this->assertEquals($new, $DB->get_field('assign', 'duedate', ['id' => $this->modules['assign']->id]));
    }

    /**
     * Grades that are hidden until a quiz closes must not appear earlier, so this date moves as well.
     */
    public function test_grades_hidden_until(): void {
        global $DB;
        $quiz = $this->modules['quiz'];
        $where = ['itemmodule' => 'quiz', 'iteminstance' => $quiz->id];
        $DB->set_field('grade_items', 'hidden', $quiz->timeclose, $where);
        $course = \grade_item::fetch_course_item($this->course->id);
        $DB->set_field('grade_items', 'locktime', strtotime('2046-12-20'), ['id' => $course->id]);
        $before = $this->state();
        $result = $this->shift();
        $close = $DB->get_field('quiz', 'timeclose', ['id' => $quiz->id]);
        $this->assertNotEquals($quiz->timeclose, $close);
        $this->assertEquals($close, $DB->get_field('grade_items', 'hidden', $where));
        $this->assertSame('2047-04-25', date('Y-m-d', $DB->get_field('grade_items', 'locktime', ['id' => $course->id])));
        snapshot::restore($DB->get_record('tool_semesterprep_snapshots', ['id' => $result->snapshotid]), 2);
        $this->assertEquals($before, $this->state());
    }

    /**
     * Rows of other courses and other columns cannot be written, whatever a snapshot says.
     */
    public function test_foreign_rows(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_module('assign', ['course' => $this->getDataGenerator()->create_course()->id]);
        $applier = new applier($this->course->id, 2);
        foreach (
            [['assign', $other->id, 'duedate', '0'], ['user', 2, 'username', 'admin'],
                ['course', $this->course->id, 'visible', '1']] as [$table, $id, $field, $old]
        ) {
            try {
                $applier->apply([new change($table, $id, $field, $old, '5')], snapshot::DATES);
                $this->fail("$table.$field was accepted");
            } catch (\coding_exception $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $this->assertSame(0, $DB->count_records('tool_semesterprep_snapshots'));
        $this->assertEquals('admin', $DB->get_field('user', 'username', ['id' => 2]));
    }

    /**
     * A failure in the middle leaves nothing behind, and the course can be changed again afterwards.
     */
    public function test_all_or_nothing(): void {
        // A real rollback is needed, not one inside of the transaction around a test.
        $this->preventResetByRollback();
        $before = $this->state();
        $assign = $this->modules['assign'];
        $changes = [new change('assign', $assign->id, 'duedate', (string) $assign->duedate, '1800000000', $assign->cmid)];
        try {
            (new applier($this->course->id, 2))->apply($changes, snapshot::DATES, function () {
                throw new \moodle_exception('error_restored', 'tool_semesterprep');
            });
            $this->fail('No exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_restored', $e->errorcode);
        }
        $this->assertEquals($before, $this->state());
        $this->assertCount(1, (new applier($this->course->id, 2))->apply($changes, snapshot::DATES)->changes);
    }

    /**
     * Events for the log.
     */
    public function test_events(): void {
        global $DB;
        $sink = $this->redirectEvents();
        $result = $this->shift();
        snapshot::restore($DB->get_record('tool_semesterprep_snapshots', ['id' => $result->snapshotid]), 2);
        $names = array_count_values(array_map(fn($event) => $event::class, $sink->get_events()));
        $this->assertSame(1, $names[event\snapshot_restored::class]);
        $this->assertGreaterThanOrEqual(1, $names[event\bulk_update_executed::class]);
        $this->assertGreaterThanOrEqual(6, $names[\core\event\course_module_updated::class]);
        foreach ($sink->get_events() as $event) {
            if (str_starts_with($event::class, 'tool_semesterprep')) {
                $this->assertNotEmpty($event->get_description());
                $this->assertStringContainsString("id=" . $this->course->id, $event->get_url()->out(false));
            }
        }
    }

    /**
     * Problems with the input are named.
     */
    public function test_wrong_input(): void {
        foreach (['2026-09-07', '2027-02-30', '', '3000-01-01'] as $day) {
            try {
                new shift_plan($this->course, shift_plan::days_to($this->course, $day));
                $this->assertSame('2026-09-07', $day);
            } catch (\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['error_day', 'error_days']);
            }
        }
    }
}
