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

use tool_semesterprep\local\audit\auditor;
use tool_semesterprep\local\audit\course_content;
use tool_semesterprep\local\audit\link_checker;

/**
 * Finishes an audit: asks other servers about the addresses in the course, then applies all rules again.
 *
 * A course with many addresses is done in several runs, so that one course does not hold up the queue.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class async_link_audit_task extends \core\task\adhoc_task {
    /** @var int seconds for one run */
    private const SECONDS = 180;

    /** @var int most runs for one audit */
    private const MAX_RUNS = 60;

    /**
     * Puts an audit into the queue.
     *
     * @param int $auditid audit
     * @param int $run number of the run
     */
    public static function queue(int $auditid, int $run = 1): void {
        $task = new self();
        $task->set_component('tool_semesterprep');
        $task->set_custom_data(['auditid' => $auditid, 'run' => $run]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Name for the list of tasks.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_linkaudit', 'tool_semesterprep');
    }

    /**
     * Few tasks at once. The pause between two requests counts for one task, so many of them could flood another server.
     *
     * @return int
     */
    protected function get_default_concurrency_limit(): int {
        return 2;
    }

    /**
     * Does the work.
     */
    public function execute(): void {
        global $DB;
        $data = $this->get_custom_data();
        $audit = $DB->get_record('tool_semesterprep_audits', ['id' => $data->auditid]);
        // Replaced by a newer audit, or the course is gone.
        if (!$audit || (int) $audit->state !== auditor::WAITING) {
            mtrace('  Nothing to do for this audit.');
            return;
        }
        $course = $DB->get_record('course', ['id' => $audit->courseid]);
        $profile = $DB->get_record('tool_semesterprep_profiles', ['id' => $audit->profileid]);
        if (!$course || !$profile) {
            $DB->delete_records('tool_semesterprep_audits', ['id' => $audit->id]);
            mtrace('  The course or the profile was deleted.');
            return;
        }
        raise_memory_limit(MEMORY_EXTRA);
        $content = new course_content($course);
        $left = 0;
        // Without this rule in the profile no other server is asked.
        if (!empty(\tool_semesterprep\local\audit\profile::rules($profile)['brokenlinks']['enabled'])) {
            $left = (new link_checker($content))->check_waiting(self::SECONDS);
        }
        if ($left && $data->run < self::MAX_RUNS) {
            mtrace("  $left addresses are left for the next run.");
            self::queue((int) $audit->id, $data->run + 1);
            return;
        }
        auditor::evaluate($audit, $content, $profile);
        mtrace("  Course $course->id: score " . ($audit->score ?? '-'));
    }
}
