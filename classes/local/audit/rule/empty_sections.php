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

/**
 * Sections learners can open are not empty.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class empty_sections extends base_rule {
    #[\Override]
    public function get_area(): string {
        return 'structure';
    }

    #[\Override]
    public function check(course_content $content): rule_result {
        $result = new rule_result();
        $modules = $content->modules();
        foreach ($content->modinfo->get_section_info_all() as $section) {
            // Section 0 has no title of its own and may be empty. Hidden sections are work in progress.
            if (!$section->section || !$section->visible) {
                continue;
            }
            $result->checked++;
            $cmids = $content->modinfo->sections[$section->section] ?? [];
            $shown = array_filter($cmids, fn($cmid) => isset($modules[$cmid]) && $modules[$cmid]->visible);
            if (!$shown && trim(strip_tags((string) $section->summary, '<img><iframe><video><audio>')) === '') {
                $result->add(new finding(
                    $cmids ? 'sectionallhidden' : 'sectionempty',
                    $content->section_name($section),
                    [],
                    "/course/section.php?id=$section->id"
                ));
            }
        }
        return $result;
    }
}
