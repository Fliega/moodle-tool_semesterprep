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

use tool_semesterprep\local\audit\rule;

/**
 * Lets other plugins add rules to the audit, for example for the accreditation of an institution.
 *
 * A new rule appears in the form of the audit profiles. It is used once somebody has switched it on there.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Add rules to the course audit of Semester Prep')]
#[\core\attribute\tags('course')]
final class register_rules {
    /** @var rule[] rules by key */
    private array $rules = [];

    /**
     * Adds a rule.
     *
     * @param rule $rule rule
     */
    public function add_rule(rule $rule): void {
        if (!preg_match('/^[a-z][a-z0-9_]{1,60}$/D', $rule->get_key())) {
            throw new \coding_exception('Not a valid key for a rule: ' . $rule->get_key());
        }
        $this->rules[$rule->get_key()] = $rule;
    }

    /**
     * The rules added so far.
     *
     * @return rule[] by key
     */
    public function get_rules(): array {
        return $this->rules;
    }
}
