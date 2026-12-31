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
 * Learners can see what they have done.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completion_tracking extends base_rule {
    #[\Override]
    public function get_area(): string {
        return 'structure';
    }

    #[\Override]
    public function check(course_content $content): rule_result {
        $result = new rule_result();
        if (!\completion_info::is_enabled_for_site()) {
            return $result;
        }
        if (!$content->course->enablecompletion) {
            $result->checked = 1;
            $path = "/course/edit.php?id={$content->course->id}";
            $result->add(new finding('completionoff', get_string('course'), [], $path));
            return $result;
        }
        foreach ($content->modules() as $cm) {
            // Labels and subsections have no page of their own, so there is nothing to complete.
            if (!$cm->url || !$cm->visible) {
                continue;
            }
            $result->checked++;
            if ($cm->completion == COMPLETION_TRACKING_NONE) {
                $result->add(new finding('nocompletion', $content->module_name($cm), [], "/course/modedit.php?update=$cm->id"));
            }
        }
        return $result;
    }
}
