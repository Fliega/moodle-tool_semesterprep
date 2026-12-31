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

namespace tool_semesterprep\task;

/**
 * Works out the completion of learners again, after the conditions of activities were changed.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completion_task extends \core\task\adhoc_task {
    /** @var int activities for one task */
    private const PORTION = 20;

    /**
     * Puts activities into the queue.
     *
     * @param int $courseid course
     * @param int[] $cmids activities
     */
    public static function queue(int $courseid, array $cmids): void {
        foreach (array_chunk($cmids, self::PORTION) as $chunk) {
            $task = new self();
            $task->set_component('tool_semesterprep');
            $task->set_custom_data(['courseid' => $courseid, 'cmids' => $chunk]);
            \core\task\manager::queue_adhoc_task($task);
        }
    }

    /**
     * Name for the list of tasks.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_completion', 'tool_semesterprep');
    }

    /**
     * Does the work.
     */
    public function execute(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        $data = $this->get_custom_data();
        $course = $DB->get_record('course', ['id' => $data->courseid]);
        if (!$course) {
            return;
        }
        $completion = new \completion_info($course);
        if (!$completion->is_enabled()) {
            return;
        }
        $cms = get_fast_modinfo($course)->cms;
        foreach ($data->cmids as $cmid) {
            // Ticks of learners must stay if the activity was changed once more in the meantime.
            if (isset($cms[$cmid]) && $cms[$cmid]->completion == COMPLETION_TRACKING_AUTOMATIC) {
                $completion->reset_all_state($cms[$cmid]);
            }
        }
        mtrace('  Activities: ' . count($data->cmids));
    }
}
