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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.
require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Pages of the plugin for browser tests.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_semesterprep extends behat_base {
    /**
     * Pages that belong to nothing.
     *
     * @param string $page Courses, Audit profiles, Academic calendars or Support
     * @return moodle_url
     */
    protected function resolve_page_url(string $page): moodle_url {
        $file = match (strtolower($page)) {
            'courses' => 'index',
            'audit profiles' => 'profiles',
            'academic calendars' => 'calendars',
            'support' => 'support',
            default => throw new Exception("Unknown page: $page"),
        };
        return new moodle_url("/admin/tool/semesterprep/$file.php");
    }

    /**
     * Pages of a course.
     *
     * @param string $type Overview, Dates, Course matrix or History
     * @param string $identifier short name of the course
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $tab = match (strtolower($type)) {
            'overview' => 'overview',
            'dates' => 'dates',
            'course matrix' => 'matrix',
            'history' => 'history',
            default => throw new Exception("Unknown page: $type"),
        };
        $id = $this->get_course_id($identifier);
        return new moodle_url('/admin/tool/semesterprep/course.php', ['id' => $id, 'tab' => $tab]);
    }

    /**
     * Parts of the pages that can be named in steps.
     *
     * @return behat_component_named_selector[]
     */
    public static function get_partial_named_selectors(): array {
        $box = "contains(concat(' ', normalize-space(@class), ' '), ' semprep-%s ') and contains(normalize-space(.), %%locator%%)";
        return [
            new behat_component_named_selector('rule', ['.//details[' . sprintf($box, 'rule') . ']']),
            new behat_component_named_selector('entry', ['.//section[' . sprintf($box, 'entry') . ']']),
        ];
    }

    /**
     * Ends the session of a person while a page is open in the browser.
     *
     * @Given the session of :username ends beside Semester Prep
     * @param string $username user name
     */
    public function the_session_ends(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }
}
