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

namespace tool_semesterprep\event;

/**
 * An audit of a course is finished, web addresses included.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit_completed extends \core\event\base {
    /**
     * Basic data.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'tool_semesterprep_audits';
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_audit', 'tool_semesterprep');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description() {
        $score = $this->other['score'] ?? '-';
        return "The audit with id '$this->objectid' of the course with id '$this->courseid' ended with a score of $score.";
    }

    /**
     * Page of the event.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/admin/tool/semesterprep/course.php', ['id' => $this->courseid]);
    }

    /**
     * Audits are not part of a backup.
     *
     * @return int
     */
    public static function get_objectid_mapping() {
        return \core\event\base::NOT_MAPPED;
    }

    /**
     * Nothing to map.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
