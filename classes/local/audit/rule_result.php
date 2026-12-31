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
 * What a rule has found in a course.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_result {
    /** @var int findings kept for each rule, all of them are counted */
    public const MAX_FINDINGS = 200;

    /** @var array findings in their stored form */
    public array $findings = [];

    /** @var int number of findings */
    public int $total = 0;

    /** @var int number of things looked at; nothing to look at means that the rule does not apply */
    public int $checked = 0;

    /** @var int number of things that still have to be looked at in the background */
    public int $pending = 0;

    /** @var array remarks that do not count as faults, in the form of findings */
    public array $notes = [];

    /**
     * Adds a finding.
     *
     * @param finding $finding what was found
     */
    public function add(finding $finding): void {
        $this->total++;
        if (count($this->findings) < self::MAX_FINDINGS) {
            $this->findings[] = $finding->pack();
        }
    }

    /**
     * Adds a remark that does not change the result.
     *
     * @param finding $finding what was noticed
     */
    public function note(finding $finding): void {
        if (count($this->notes) < 50) {
            $this->notes[] = $finding->pack();
        }
    }
}
