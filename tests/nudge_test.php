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

use tool_semesterprep\local\nudge;

/**
 * Reminders before the term.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\nudge
 * @covers     \tool_semesterprep\task\preterm_nudge_task
 */
final class nudge_test extends \advanced_testcase {
    /** @var int present time of the tests */
    private const NOW = 1800000000;

    /**
     * Course that starts in some days and is not ready.
     *
     * @param int $days days until the start
     * @return \stdClass
     */
    private function course(int $days): \stdClass {
        $course = $this->getDataGenerator()->create_course([
            'startdate' => self::NOW + $days * DAYSECS,
            'fullname' => 'A & B <i>1</i>',
        ]);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'content' => '<img src="x.png">']);
        return $course;
    }

    /**
     * The stage of a course.
     */
    public function test_stage(): void {
        global $DB;
        $this->resetAfterTest();
        $expected = [0 => false, 1 => 3, 3 => 3, 4 => 7, 7 => 7, 8 => 14, 14 => 14, 15 => false];
        $courses = array_map(fn($days) => $this->course($days), array_combine(array_keys($expected), array_keys($expected)));
        (new nudge(self::NOW))->run();
        foreach ($expected as $days => $stage) {
            $found = $DB->get_field('tool_semesterprep_nudges', 'stage', ['courseid' => $courses[$days]->id]);
            $this->assertSame($stage, $found === false ? false : (int) $found, "$days days");
        }
        set_config('nudgedays', '5; 5, x, -3, 400 10', 'tool_semesterprep');
        $this->assertSame([5, 10], nudge::stages());
    }

    /**
     * Each stage is sent once to those who can do something about it.
     */
    public function test_run(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $generator = $this->getDataGenerator();
        $course = $this->course(14);
        $this->course(30);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->create_and_enrol($course, 'teacher');
        $generator->create_and_enrol($course, 'student');
        $generator->create_and_enrol($course, 'editingteacher', ['suspended' => 1]);
        $sink = $this->redirectMessages();
        $this->assertSame(1, (new nudge(self::NOW))->run());
        $message = $sink->get_messages()[0];
        $this->assertEquals($teacher->id, $message->useridto);
        $this->assertStringContainsString('A & B', $message->subject);
        $this->assertStringContainsString('14', $message->fullmessage);
        $this->assertStringContainsString("course.php?id=$course->id", $message->fullmessage);
        $this->assertStringContainsString('A &amp; B', $message->fullmessagehtml);
        $this->assertStringNotContainsString('&amp;amp;', $message->fullmessagehtml);
        $this->assertStringNotContainsString('{$a', $message->fullmessage);
        // The same day and the days up to the next stage are quiet.
        $this->assertSame(0, (new nudge(self::NOW))->run());
        $this->assertSame(0, (new nudge(self::NOW + 5 * DAYSECS))->run());
        $this->assertSame(1, (new nudge(self::NOW + 8 * DAYSECS))->run());
        $this->assertSame(1, (new nudge(self::NOW + 11 * DAYSECS))->run());
        $this->assertSame(0, (new nudge(self::NOW + 15 * DAYSECS))->run());
        $this->assertSame(3, $DB->count_records('tool_semesterprep_nudges', ['userid' => $teacher->id]));
    }

    /**
     * No reminder for a course that is ready.
     */
    public function test_ready_course(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $course = $this->course(7);
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->getDataGenerator()->get_plugin_generator('tool_semesterprep')
            ->create_profile(['isdefault' => 1, 'rules' => 'headingorder,contrast']);
        $sink = $this->redirectMessages();
        $this->assertSame(0, (new nudge(self::NOW))->run());
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * The task does nothing until it is switched on.
     */
    public function test_task(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->mock_clock_with_frozen(self::NOW);
        $this->getDataGenerator()->create_and_enrol($this->course(7), 'editingteacher');
        $sink = $this->redirectMessages();
        $task = new task\preterm_nudge_task();
        $this->assertNotEmpty($task->get_name());
        ob_start();
        $task->execute();
        $this->assertCount(0, $sink->get_messages());
        set_config('nudgesenabled', 1, 'tool_semesterprep');
        $task->execute();
        ob_end_clean();
        $this->assertCount(1, $sink->get_messages());
    }

    /**
     * With more courses than one run can take, the next run goes on with the others.
     */
    public function test_many_courses(): void {
        global $DB;
        $this->resetAfterTest();
        foreach ([2, 2, 6, 6, 13] as $days) {
            $this->course($days);
        }
        foreach ([2, 4, 5, 5] as $handled) {
            (new nudge(self::NOW, 2))->run();
            $this->assertSame($handled, $DB->count_records('tool_semesterprep_nudges'));
        }
    }

    /**
     * The days until the start are counted on the calendar, also when the clocks go back before it.
     */
    public function test_days_left_over_a_clock_change(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/Zurich');
        $nudge = new nudge(strtotime('2026-10-20 00:05 Europe/Zurich'));
        $days = fn(string $start): int => (new \ReflectionMethod($nudge, 'days_left'))
            ->invoke($nudge, (object) ['startdate' => strtotime("$start Europe/Zurich")]);
        $this->assertSame(13, $days('2026-11-02 00:00'));
        $this->assertSame(1, $days('2026-10-21 00:00'));
        $this->assertSame(1, $days('2026-10-20 08:00'));
    }
}
