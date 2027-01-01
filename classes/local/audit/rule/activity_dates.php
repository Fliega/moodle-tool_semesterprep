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
 * Dates lie between the first and the last day of the course.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_dates extends base_rule {
    #[\Override]
    public function get_area(): string {
        return 'dates';
    }

    #[\Override]
    public function check(course_content $content): rule_result {
        $result = new rule_result();
        [$start, $end] = [(int) $content->course->startdate, (int) $content->course->enddate];
        $dayafter = \tool_semesterprep\local\dates\date_shifter::add($end, 1);
        $modules = $content->modules();
        $sections = [];
        foreach ($content->modinfo->get_section_info_all() as $section) {
            $sections['section:' . $section->id] = $section;
        }
        foreach ($content->dates() as $date) {
            if ($date->table === 'course' || !$start) {
                continue;
            }
            $result->checked++;
            // Grading goes on after the last day.
            $late = $end && $date->time >= $dayafter && $date->kind !== date_fields::OTHER;
            // Things may open some weeks before the course, for example a questionnaire.
            $early = $date->time < $start - ($date->kind === date_fields::OPEN ? 4 * WEEKSECS : 0);
            if (!$late && !$early) {
                continue;
            }
            $cm = $modules[$date->cmid] ?? null;
            $place = $cm ? $content->module_name($cm) : '';
            $path = "/course/modedit.php?update=$date->cmid";
            if (isset($sections[$date->group])) {
                $place = $content->section_name($sections[$date->group]);
                $path = "/course/editsection.php?id=$date->id";
            }
            if ($place !== '') {
                $values = ['label' => implode(',', $date->text), 'date' => $date->time];
                $result->add(new finding($early ? 'datebefore' : 'dateafter', $place, $values, $path));
            }
        }
        return $result;
    }
}
