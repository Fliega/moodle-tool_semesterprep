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

use tool_semesterprep\local\audit\profile;
use tool_semesterprep\local\audit\rule_registry;
use tool_semesterprep\local\dates\calendar;

/**
 * Test data.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_semesterprep_generator extends component_generator_base {
    /**
     * Creates an academic calendar.
     *
     * @param array $data name, start, end, breaks as "name:first day:last day" separated by commas
     * @return int id
     */
    public function create_calendar(array $data): int {
        $breaks = [];
        foreach (array_filter(explode(',', $data['breaks'] ?? '')) as $text) {
            [$name, $start, $end] = array_map('trim', explode(':', $text));
            $breaks[] = ['name' => $name, 'start' => $start, 'end' => $end];
        }
        return calendar::save(0, $data['name'], $data['start'], $data['end'], $breaks);
    }

    /**
     * Creates an audit profile.
     *
     * @param array $data name, categoryid, minpassscore, isdefault, rules (keys separated by commas, empty for all)
     * @return stdClass
     */
    public function create_profile(array $data): stdClass {
        $only = array_filter(array_map('trim', explode(',', $data['rules'] ?? '')));
        $rules = [];
        foreach (array_keys(rule_registry::all()) as $key) {
            $rules[$key] = ['enabled' => !$only || in_array($key, $only), 'weight' => 1, 'tolerance' => 0];
        }
        return profile::get(profile::save((object) ($data + [
            'name' => 'Test profile', 'description' => '', 'categoryid' => 0, 'minpassscore' => 80, 'isdefault' => 0,
        ]), $rules));
    }
}
