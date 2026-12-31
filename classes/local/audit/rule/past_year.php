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
use tool_semesterprep\local\audit\term_scanner;

/**
 * No text speaks of a term that is over.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class past_year extends base_rule {
    #[\Override]
    public function get_area(): string {
        return 'dates';
    }

    #[\Override]
    public function check(course_content $content): rule_result {
        $result = new rule_result();
        $scanner = new term_scanner($content->course);
        $id = $content->course->id;
        $format = ['context' => $content->context, 'escape' => false];
        $titles = [
            [get_string('fullnamecourse'), format_string($content->course->fullname, true, $format), "/course/edit.php?id=$id"],
        ];
        foreach ($content->modinfo->get_section_info_all() as $section) {
            $name = $content->section_name($section);
            $titles[] = [$name, $name, "/course/editsection.php?id=$section->id"];
        }
        foreach ($content->modules() as $cm) {
            // The name of a label is made from its text, which is looked at below.
            if ($cm->url) {
                $name = $content->module_name($cm);
                $titles[] = [$name, $name, "/course/modedit.php?update=$cm->id"];
            }
        }
        foreach ($titles as [$place, $text, $path]) {
            $this->look($result, $scanner, $place, $text, $path);
        }
        foreach ($content->texts() as $item) {
            if (!$item->islink && $item->html !== '') {
                $this->look($result, $scanner, $item->place, term_scanner::plain_text($item->html), $item->path);
            }
        }
        return $result;
    }

    /**
     * Looks at one text.
     *
     * @param rule_result $result gets the findings
     * @param term_scanner $scanner scanner
     * @param string $place where the text is
     * @param string $text plain text
     * @param string $path where it can be edited
     */
    private function look(rule_result $result, term_scanner $scanner, string $place, string $text, string $path): void {
        $result->checked++;
        foreach ($scanner->find($text) as $found) {
            $result->add(new finding('pastyear', $place, ['text' => $found], $path));
        }
    }
}
