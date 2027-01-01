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

use DateTimeImmutable;
use DateTimeZone;

/**
 * Works out new dates. Pure arithmetic, without database.
 *
 * Days are added on the calendar of the site and not as multiples of 86400 seconds. A task that is due at 23:59 stays
 * due at 23:59 when the clocks change between the two terms.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class date_shifter {
    /** @var string ignore breaks */
    public const KEEP = 'keep';

    /** @var string a date in a break moves to the first day after it */
    public const NEXTDAY = 'nextday';

    /** @var string a date in a break moves to the same day of the week after it */
    public const SAMEWEEKDAY = 'sameweekday';

    /** @var string everything from the start of a longer break on moves back by its length */
    public const STRETCH = 'stretch';

    /** @var int days from which a break is a week without teaching */
    private const LONG_BREAK = 5;

    /** @var array breaks in order */
    private array $breaks;

    /**
     * Constructor.
     *
     * @param DateTimeZone $zone time zone in which days are counted
     * @param int $days days to add, can be negative
     * @param array $breaks list of ['name', 'start', 'end'], days as Y-m-d
     * @param string $mode one of the constants
     */
    public function __construct(
        /** @var DateTimeZone time zone in which days are counted */
        private readonly DateTimeZone $zone,
        /** @var int days to add */
        private readonly int $days,
        array $breaks = [],
        /** @var string what happens with dates in breaks */
        private readonly string $mode = self::SAMEWEEKDAY,
    ) {
        usort($breaks, fn($a, $b) => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);
        $this->breaks = $mode === self::KEEP ? [] : $breaks;
    }

    /**
     * All ways to treat breaks.
     *
     * @return string[]
     */
    public static function modes(): array {
        return [self::SAMEWEEKDAY, self::NEXTDAY, self::STRETCH, self::KEEP];
    }

    /**
     * The same time of the day, some days later on the calendar of the site. A day is not always 86400 seconds long.
     *
     * @param int $time time
     * @param int $days days
     * @return int
     */
    public static function add(int $time, int $days): int {
        return (new self(\core_date::get_server_timezone_object(), $days))->shift_plain($time);
    }

    /**
     * Number of calendar days between two days.
     *
     * @param string $from day as Y-m-d
     * @param string $to day as Y-m-d
     * @return int negative if the second day is earlier
     */
    public static function days_between(string $from, string $to): int {
        $utc = new DateTimeZone('UTC');
        $seconds = (new DateTimeImmutable($to, $utc))->getTimestamp() - (new DateTimeImmutable($from, $utc))->getTimestamp();
        return intdiv($seconds, DAYSECS);
    }

    /**
     * Moves one date without looking at breaks.
     *
     * @param int $time date
     * @return int
     */
    public function shift_plain(int $time): int {
        return $this->add_days($time, $this->days);
    }

    /**
     * Moves the dates that belong to one activity.
     *
     * They are moved together, because a break must not turn their order around: if "open" leaves a break and lands
     * behind "close", then "close" has to give way by the same number of days.
     *
     * @param int[] $times dates by any key
     * @return array the same keys, each with ['time' => new date, 'break' => name of the break that moved it, or null]
     */
    public function shift_group(array $times): array {
        asort($times);
        $result = [];
        $latest = null;
        $bump = 0;
        foreach ($times as $key => $time) {
            $plain = $this->shift_plain($time);
            [$new, $break] = $this->leave_breaks($plain);
            if ($latest !== null && $new < $latest) {
                [$new, $again] = $this->leave_breaks($this->add_days($plain, $bump));
                $break ??= $again ?? '';
            }
            if ($latest === null || $new >= $latest) {
                $latest = $new;
                $bump = self::days_between($this->day($plain), $this->day($new));
            }
            $result[$key] = ['time' => $new, 'break' => $break];
        }
        return $result;
    }

    /**
     * Moves a date out of all breaks it meets.
     *
     * @param int $time date
     * @return array new date, and the name of the first break or null
     */
    private function leave_breaks(int $time): array {
        $name = null;
        foreach ($this->breaks as $break) {
            $length = self::days_between($break['start'], $break['end']) + 1;
            $day = $this->day($time);
            if ($this->mode === self::STRETCH && $length >= self::LONG_BREAK) {
                if ($day >= $break['start']) {
                    // Nine days from Saturday to Sunday are one week of teaching, sixteen days are two.
                    $time = $this->add_days($time, 7 * max(1, (int) round($length / 7)));
                    $name ??= $break['name'];
                }
                $day = $this->day($time);
            }
            if ($day < $break['start'] || $day > $break['end']) {
                continue;
            }
            $days = self::days_between($day, $break['end']) + 1;
            if ($this->mode !== self::NEXTDAY) {
                $days = 7 * (int) ceil($days / 7);
            }
            $time = $this->add_days($time, $days);
            $name ??= $break['name'];
        }
        return [$time, $name];
    }

    /**
     * Adds days and keeps the time of the day.
     *
     * @param int $time date
     * @param int $days number of days
     * @return int
     */
    private function add_days(int $time, int $days): int {
        return $this->local($time)->modify(sprintf('%+d days', $days))->getTimestamp();
    }

    /**
     * Day of a date.
     *
     * @param int $time date
     * @return string Y-m-d
     */
    public function day(int $time): string {
        return $this->local($time)->format('Y-m-d');
    }

    /**
     * Date in the time zone of the site.
     *
     * @param int $time date
     * @return DateTimeImmutable
     */
    private function local(int $time): DateTimeImmutable {
        return (new DateTimeImmutable('@' . $time))->setTimezone($this->zone);
    }
}
