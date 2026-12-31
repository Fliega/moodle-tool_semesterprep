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
 * No files are left behind that no text shows any more.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class orphaned_files extends base_rule {
    #[\Override]
    public function get_area(): string {
        return 'structure';
    }

    #[\Override]
    public function check(course_content $content): rule_result {
        $result = new rule_result();
        $files = $content->files();
        foreach ($content->texts() as $item) {
            // The missing end of a long text could use any of the files.
            if ($item->iscut || empty($files[$item->file_key()])) {
                continue;
            }
            // Editors write names with percent signs or entities, depending on where the text came from.
            $html = rawurldecode(html_entity_decode($item->html, ENT_QUOTES | ENT_HTML5));
            foreach ($files[$item->file_key()] as [$name, $size]) {
                $result->checked++;
                if (!str_contains($html, '@@PLUGINFILE@@' . $name)) {
                    $values = ['file' => ltrim($name, '/'), 'size' => display_size($size)];
                    $result->add(new finding('orphanedfile', $item->place, $values, $item->path));
                }
            }
        }
        return $result;
    }
}
