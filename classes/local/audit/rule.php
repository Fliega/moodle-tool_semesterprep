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
 * A rule of an audit. Other plugins can add rules with the hook \tool_semesterprep\hook\register_rules.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface rule {
    /**
     * Unique key, stored in profiles and audits. Use the name of the plugin in front for rules of other plugins.
     *
     * @return string lower case letters, digits and underscores
     */
    public function get_key(): string;

    /**
     * Group in which the rule is shown: links, accessibility, structure, dates or other.
     *
     * @return string
     */
    public function get_area(): string;

    /**
     * Name of the rule, for example "Pictures have a description".
     *
     * @return string
     */
    public function get_name(): string;

    /**
     * What is checked and how a fault is repaired.
     *
     * @return string
     */
    public function get_description(): string;

    /**
     * Checks a course. Must not change anything and must not call other servers.
     *
     * @param course_content $content the course
     * @return rule_result
     */
    public function check(course_content $content): rule_result;
}
