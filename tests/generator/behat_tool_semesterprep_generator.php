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

/**
 * Test data for browser tests.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_semesterprep_generator extends behat_generator_base {
    /**
     * Kinds of data.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'calendars' => [
                'singular' => 'calendar',
                'datagenerator' => 'calendar',
                'required' => ['name', 'start', 'end'],
            ],
            'profiles' => [
                'singular' => 'profile',
                'datagenerator' => 'profile',
                'required' => ['name'],
            ],
        ];
    }
}
