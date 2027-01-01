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

use tool_semesterprep\local\dates\date_shifter;

/**
 * Moving dates across breaks.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\dates\date_shifter
 */
final class date_shifter_test extends \advanced_testcase {
    /** @var array two holidays, one of them a whole week */
    private const BREAKS = [
        ['name' => 'Day off', 'start' => '2027-02-15', 'end' => '2027-02-15'],
        ['name' => 'Spring break', 'start' => '2027-03-15', 'end' => '2027-03-19'],
    ];

    /**
     * Moves one date and returns it as text.
     *
     * @param string $date date in New York
     * @param int $days days
     * @param string $mode mode
     * @return string
     */
    private function shift(string $date, int $days, string $mode): string {
        $zone = new \DateTimeZone('America/New_York');
        $shifter = new date_shifter($zone, $days, self::BREAKS, $mode);
        $time = (new \DateTimeImmutable($date, $zone))->getTimestamp();
        return (new \DateTimeImmutable('@' . $shifter->shift_group([$time])[0]['time']))->setTimezone($zone)->format('Y-m-d H:i');
    }

    /**
     * Dates in 2026, 126 days before the new term.
     *
     * @return array[]
     */
    public static function dates(): array {
        return [
            'clock change' => ['2026-10-12 23:59', 'sameweekday', '2027-02-22 23:59'],
            'summer time' => ['2026-11-30 08:00', 'keep', '2027-04-05 08:00'],
            'day off, next day' => ['2026-10-12 23:59', 'nextday', '2027-02-16 23:59'],
            'day off, left there' => ['2026-10-12 23:59', 'keep', '2027-02-15 23:59'],
            'break, same weekday' => ['2026-11-11 12:00', 'sameweekday', '2027-03-24 12:00'],
            'break, next day' => ['2026-11-11 12:00', 'nextday', '2027-03-20 12:00'],
            'after the break' => ['2026-11-18 12:00', 'sameweekday', '2027-03-24 12:00'],
            'after the break, stretched' => ['2026-11-18 12:00', 'stretch', '2027-03-31 12:00'],
            'before the break, stretched' => ['2026-11-04 12:00', 'stretch', '2027-03-10 12:00'],
        ];
    }

    /**
     * Keeps the time of the day and treats breaks as chosen.
     *
     * @dataProvider dates
     * @param string $date old date
     * @param string $mode mode
     * @param string $expected new date
     */
    public function test_shift(string $date, string $mode, string $expected): void {
        $this->assertSame($expected, $this->shift($date, 126, $mode));
    }

    /**
     * Dates of one activity never change their order.
     */
    public function test_order_is_kept(): void {
        $zone = new \DateTimeZone('UTC');
        foreach (date_shifter::modes() as $mode) {
            $shifter = new date_shifter($zone, 0, self::BREAKS, $mode);
            for ($day = 1; $day <= 40; $day++) {
                $open = strtotime("2027-02-20 08:00 UTC +$day days");
                foreach ([0, 1, 3, 6, 9] as $length) {
                    $times = [$open, $open + $length * DAYSECS, $open + ($length + 1) * DAYSECS];
                    $new = array_column($shifter->shift_group($times), 'time');
                    $this->assertLessThanOrEqual($new[1], $new[0], "$mode, day $day, $length days");
                    $this->assertLessThanOrEqual($new[2], $new[1], "$mode, day $day, $length days");
                }
            }
        }
    }

    /**
     * Two dates at the same moment stay together, for example the end of a quiz and the release of its grades.
     */
    public function test_same_moment_stays_together(): void {
        $shifter = new date_shifter(new \DateTimeZone('UTC'), 0, self::BREAKS, date_shifter::SAMEWEEKDAY);
        $time = strtotime('2027-03-16 20:00 UTC');
        $new = $shifter->shift_group(['close' => $time, 'hidden' => $time]);
        $this->assertSame($new['close']['time'], $new['hidden']['time']);
        $this->assertSame('Spring break', $new['close']['break']);
    }

    /**
     * Counts calendar days, also over a leap day.
     */
    public function test_days_between(): void {
        $this->assertSame(126, date_shifter::days_between('2026-09-07', '2027-01-11'));
        $this->assertSame(-2, date_shifter::days_between('2028-03-01', '2028-02-28'));
    }

    /**
     * A date that does not move stays the same moment, also in the hour that exists twice.
     */
    public function test_hour_that_exists_twice(): void {
        $shifter = new date_shifter(new \DateTimeZone('Europe/Zurich'), 0);
        // On 25 October 2026, 02:30 in summer time is one hour before 02:30 in winter time.
        foreach (['2026-10-25 00:30 UTC', '2026-10-25 01:30 UTC'] as $moment) {
            $this->assertSame(strtotime($moment), $shifter->shift_plain(strtotime($moment)), $moment);
        }
    }

    /**
     * Some days later it is the same time of the day, also when the clocks change on the way.
     */
    public function test_add(): void {
        $this->resetAfterTest();
        $this->setTimezone('Europe/Zurich');
        $this->assertSame(strtotime('2027-03-29 21:59 UTC'), date_shifter::add(strtotime('2027-03-27 22:59 UTC'), 2));
        $this->assertSame(strtotime('2026-10-26 22:59 UTC'), date_shifter::add(strtotime('2026-10-24 21:59 UTC'), 2));
    }
}
