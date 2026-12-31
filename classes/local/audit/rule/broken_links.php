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
use tool_semesterprep\local\audit\link_checker;
use tool_semesterprep\local\audit\rule_result;

/**
 * Addresses in texts work, and do not lead back to the course of last term.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class broken_links extends base_rule {
    #[\Override]
    public function get_area(): string {
        return 'links';
    }

    #[\Override]
    public function check(course_content $content): rule_result {
        $result = new rule_result();
        foreach ((new link_checker($content))->check_known() as $link) {
            $result->checked++;
            if ($link['state'] === null) {
                $result->pending++;
                continue;
            }
            $values = ['url' => $link['url'], 'code' => $link['code'], 'target' => $link['target']];
            foreach ($link['items'] as $item) {
                $finding = new finding('link_' . $link['state'], $item->place, $values, $item->path);
                if (in_array($link['state'], link_checker::BAD, true)) {
                    $result->add($finding);
                } else if ($link['state'] !== link_checker::OK) {
                    $result->note($finding);
                }
            }
        }
        return $result;
    }
}
