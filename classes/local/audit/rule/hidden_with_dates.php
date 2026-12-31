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

namespace tool_semesterprep\local\audit\rule;

use tool_semesterprep\local\audit\base_rule;
use tool_semesterprep\local\audit\course_content;
use tool_semesterprep\local\audit\finding;
use tool_semesterprep\local\audit\rule_result;
use tool_semesterprep\local\dates\date_fields;

/**
 * Nothing is hidden that learners have to hand in.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hidden_with_dates extends base_rule {
    #[\Override]
    public function get_area(): string {
        return 'structure';
    }

    #[\Override]
    public function check(course_content $content): rule_result {
        $result = new rule_result();
        $modules = $content->modules();
        $seen = [];
        foreach ($content->dates() as $date) {
            $cm = $modules[$date->cmid] ?? null;
            if (!$cm || $date->kind !== date_fields::DUE || $date->time < time()) {
                continue;
            }
            $result->checked++;
            if (!$cm->visible && !isset($seen[$cm->id])) {
                $seen[$cm->id] = true;
                $values = ['label' => implode(',', $date->text), 'date' => $date->time];
                $path = "/course/modedit.php?update=$cm->id";
                $result->add(new finding('hiddenwithdates', $content->module_name($cm), $values, $path));
            }
        }
        return $result;
    }
}
