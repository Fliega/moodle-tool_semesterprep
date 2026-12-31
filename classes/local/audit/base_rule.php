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

namespace tool_semesterprep\local\audit;

/**
 * Common part of the rules of this plugin: key and texts follow from the name of the class.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base_rule implements rule {
    #[\Override]
    public function get_key(): string {
        return str_replace('_', '', substr(strrchr(static::class, '\\'), 1));
    }

    #[\Override]
    public function get_name(): string {
        return get_string('rule_' . $this->get_key(), 'tool_semesterprep');
    }

    #[\Override]
    public function get_description(): string {
        return get_string('rule_' . $this->get_key() . '_desc', 'tool_semesterprep');
    }
}
