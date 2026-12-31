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

namespace tool_semesterprep\hook;

use tool_semesterprep\local\dates\date_fields;

/**
 * Lets an activity name its own columns with dates, so that they are moved to the new term as well.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Add date columns of an activity to the date shifting of Semester Prep')]
#[\core\attribute\tags('course')]
final class register_date_fields {
    /** @var array module => column => [kind, key of the text, component] */
    private array $fields = [];

    /**
     * Adds a column of the main table of an activity.
     *
     * @param string $modname module without "mod_", for example "attendance"
     * @param string $column column with a time stamp, 0 for "not set"
     * @param string $kind date_fields::OPEN, DUE or OTHER
     * @param string $stringid key of the label
     * @param string $component component of the label, by default the module
     */
    public function add_field(string $modname, string $column, string $kind, string $stringid, string $component = ''): void {
        if (!in_array($kind, [date_fields::OPEN, date_fields::DUE, date_fields::OTHER], true)) {
            throw new \coding_exception('Unknown kind of date: ' . $kind);
        }
        $this->fields[$modname][$column] = [$kind, $stringid, $component ?: 'mod_' . $modname];
    }

    /**
     * The columns added so far.
     *
     * @return array
     */
    public function get_fields(): array {
        return $this->fields;
    }
}
