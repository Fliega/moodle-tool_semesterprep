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
 * Dates inside of the restrictions of an activity or a section.
 *
 * Restrictions are a tree in JSON. The dates are numbered in the order in which they appear, so that a single one can
 * be changed without touching the others.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class availability_dates {
    /**
     * Finds the dates.
     *
     * @param string|null $json column "availability"
     * @return array position => ['time' => int, 'from' => bool]
     */
    public static function find(?string $json): array {
        $found = [];
        self::walk(self::decode($json), function (stdClass $condition, int $position) use (&$found): void {
            $found[$position] = ['time' => (int) $condition->t, 'from' => ($condition->d ?? '') !== '<'];
        });
        return $found;
    }

    /**
     * Sets new times.
     *
     * @param string $json column "availability"
     * @param int[] $times new times by position
     * @return string
     */
    public static function replace(string $json, array $times): string {
        $tree = self::decode($json);
        self::walk($tree, function (stdClass $condition, int $position) use ($times): void {
            if (isset($times[$position])) {
                $condition->t = $times[$position];
            }
        });
        return $tree ? json_encode($tree) : $json;
    }

    /**
     * Reads the tree.
     *
     * @param string|null $json column "availability"
     * @return stdClass|null
     */
    private static function decode(?string $json): ?stdClass {
        $tree = $json ? json_decode($json) : null;
        return $tree instanceof stdClass ? $tree : null;
    }

    /**
     * Calls a function for each date.
     *
     * @param stdClass|null $node part of the tree
     * @param callable $callback gets the condition and its position
     * @param int $position number of the next date
     * @return int number of the next date
     */
    private static function walk(?stdClass $node, callable $callback, int $position = 0): int {
        if (!$node) {
            return $position;
        }
        if (($node->type ?? '') === 'date' && isset($node->t)) {
            $callback($node, $position);
            return $position + 1;
        }
        foreach ((array) ($node->c ?? []) as $child) {
            if ($child instanceof stdClass) {
                $position = self::walk($child, $callback, $position);
            }
        }
        return $position;
    }
}
