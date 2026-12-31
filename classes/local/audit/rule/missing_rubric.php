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
 * Work graded by a person has a rubric or a marking guide.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class missing_rubric extends base_rule {
    #[\Override]
    public function get_area(): string {
        return 'structure';
    }

    #[\Override]
    public function check(course_content $content): rule_result {
        global $DB;
        $result = new rule_result();
        $gradable = $DB->get_records_menu('assign', ['course' => $content->course->id], '', 'id, grade');
        $forums = $DB->get_records_menu('forum', ['course' => $content->course->id], '', 'id, grade_forum');
        $ready = $this->ready_areas($content);
        foreach ($content->modules() as $cm) {
            $grade = match ($cm->modname) {
                'assign' => $gradable[$cm->instance] ?? 0,
                'forum' => $forums[$cm->instance] ?? 0,
                default => 0,
            };
            if (!$grade) {
                continue;
            }
            $result->checked++;
            $area = $ready[$cm->context->id] ?? null;
            if (!$area || !$area->activemethod || !$area->definitions) {
                $path = "/grade/grading/manage.php?contextid={$cm->context->id}&component=mod_$cm->modname&area="
                    . ($cm->modname === 'assign' ? 'submissions' : 'forum');
                $code = $area && $area->activemethod ? 'rubricnotready' : 'norubric';
                $result->add(new finding($code, $content->module_name($cm), [], $path));
            }
        }
        return $result;
    }

    /**
     * Grading areas of the course with the chosen method and the number of finished forms.
     *
     * @param course_content $content the course
     * @return \stdClass[] by context
     */
    private function ready_areas(course_content $content): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT a.contextid, MAX(a.activemethod) AS activemethod, COUNT(d.id) AS definitions
               FROM {grading_areas} a
               JOIN {context} ctx ON ctx.id = a.contextid
          LEFT JOIN {grading_definitions} d ON d.areaid = a.id AND d.method = a.activemethod AND d.status = 20
              WHERE a.component IN ('mod_assign', 'mod_forum') AND " . $DB->sql_like('ctx.path', ':path') . "
           GROUP BY a.contextid",
            ['path' => $content->context->path . '/%']
        );
    }
}
