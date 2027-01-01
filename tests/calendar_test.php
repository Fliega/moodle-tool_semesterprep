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

use tool_semesterprep\local\dates\calendar;
use tool_semesterprep\local\dates\shift_plan;

/**
 * Academic calendars.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\dates\calendar
 * @covers     \tool_semesterprep\local\dates\shift_plan
 */
final class calendar_test extends \advanced_testcase {
    /**
     * Mistakes in the form.
     *
     * @return array[]
     */
    public static function mistakes(): array {
        $break = fn($start, $end) => [['name' => 'B', 'start' => $start, 'end' => $end]];
        return [
            ['Spring', '2027-01-11', '2027-04-30', [], ''],
            [' ', '2027-01-11', '2027-04-30', [], 'error_name'],
            ['Spring', '2027-04-30', '2027-01-11', [], 'error_term'],
            ['Spring', '2027-02-30', '2027-04-30', [], 'error_term'],
            ['Spring', 'tomorrow', '2027-04-30', [], 'error_term'],
            ['Spring', '2027-01-11', '2027-04-30', $break('2027-03-19', '2027-03-15'), 'error_break'],
            ['Spring', '2027-01-11', '2027-04-30', $break('2027-03-15', '2027-03-15'), ''],
            ['Spring', '2027-01-11', '2027-04-30', array_fill(0, 61, $break('2027-03-15', '2027-03-15')[0]), 'error_breaks'],
        ];
    }

    /**
     * Names the mistake.
     *
     * @dataProvider mistakes
     * @param string $name name
     * @param string $start first day
     * @param string $end last day
     * @param array $breaks breaks
     * @param string $expected key of the message
     */
    public function test_check(string $name, string $start, string $end, array $breaks, string $expected): void {
        $this->assertSame($expected, calendar::check($name, $start, $end, $breaks));
    }

    /**
     * Saves, changes, lists and deletes.
     */
    public function test_save(): void {
        $this->resetAfterTest();
        $breaks = [['name' => 'Spring break', 'start' => '2027-03-15', 'end' => '2027-03-19']];
        $id = calendar::save(0, 'Spring 2027', '2027-01-11', '2027-04-30', $breaks);
        $this->assertSame($breaks, calendar::breaks(calendar::get($id)));
        calendar::save($id, 'Spring term', '2027-01-11', '2027-04-30', []);
        $this->assertSame('Spring term', calendar::get($id)->name);
        $this->assertCount(1, calendar::all());
        calendar::delete($id);
        $this->assertCount(0, calendar::all());
        $this->expectException(\moodle_exception::class);
        calendar::save(0, '', '2027-01-11', '2027-04-30', []);
    }

    /**
     * The last evening of a term is not "after the term", also when the clocks go back on that day.
     */
    public function test_last_day_with_a_clock_change(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/Zurich');
        $moment = fn(string $time): int => strtotime("$time Europe/Zurich");
        $id = calendar::save(0, 'Autumn', '2026-09-07', '2026-10-25', []);
        $course = $this->getDataGenerator()->create_course(['startdate' => $moment('2026-09-07 00:00'), 'enddate' => 0]);
        foreach (['2026-10-25 23:30' => false, '2026-10-26 00:00' => true] as $due => $expected) {
            $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'duedate' => $moment($due)]);
            $plan = new shift_plan($course, 0, $id);
            $this->assertSame($expected, $plan->is_after_term("assign.$assign->id.duedate"), $due);
        }
    }
}
