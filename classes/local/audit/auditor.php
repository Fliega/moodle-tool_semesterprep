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

use stdClass;

/**
 * Runs audits.
 *
 * Everything that can be read from the database is checked at once. If the course has addresses whose state is not
 * known yet, the audit waits for the background task, which asks the other servers and then finishes it.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auditor {
    /** @var int the background task has not finished yet */
    public const WAITING = 0;

    /** @var int finished */
    public const DONE = 1;

    /** @var int seconds after which a waiting audit counts as lost */
    private const LOST = 2 * HOURSECS;

    /**
     * Audits a course now.
     *
     * @param stdClass $course course record
     * @param stdClass $profile profile
     * @param int $userid who asked for it, 0 for the system
     * @param bool $again ask again for addresses that did not work
     * @return stdClass row of the audit
     */
    public static function run(stdClass $course, stdClass $profile, int $userid, bool $again = false): stdClass {
        \core_php_time_limit::raise(300);
        raise_memory_limit(MEMORY_EXTRA);
        $content = new course_content($course);
        if ($again) {
            (new link_checker($content))->forget_faults();
        }
        $audit = self::prepare((int) $course->id, $profile, $userid);
        self::evaluate($audit, $content, $profile);
        if ($audit->state === self::WAITING) {
            \tool_semesterprep\task\async_link_audit_task::queue((int) $audit->id);
        }
        return $audit;
    }

    /**
     * Notes an audit that is done completely in the background, for lists of many courses.
     *
     * @param int $courseid course
     * @param stdClass $profile profile
     * @param int $userid who asked for it
     */
    public static function schedule(int $courseid, stdClass $profile, int $userid): void {
        $audit = self::prepare($courseid, $profile, $userid);
        \tool_semesterprep\task\async_link_audit_task::queue((int) $audit->id);
    }

    /**
     * Row for a new audit. One that is still waiting for the same course is replaced.
     *
     * @param int $courseid course
     * @param stdClass $profile profile
     * @param int $userid who asked for it
     * @return stdClass
     */
    private static function prepare(int $courseid, stdClass $profile, int $userid): stdClass {
        global $DB;
        $DB->delete_records('tool_semesterprep_audits', ['courseid' => $courseid, 'state' => self::WAITING]);
        $audit = (object) [
            'courseid' => $courseid,
            'profileid' => $profile->id,
            'userid' => $userid,
            'state' => self::WAITING,
            'score' => null,
            'minscore' => $profile->minpassscore,
            'summaryjson' => null,
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $audit->id = $DB->insert_record('tool_semesterprep_audits', $audit);
        return $audit;
    }

    /**
     * Applies all rules of the profile and stores the result.
     *
     * @param stdClass $audit row of the audit, is changed
     * @param course_content $content the course
     * @param stdClass $profile profile
     */
    public static function evaluate(stdClass $audit, course_content $content, stdClass $profile): void {
        global $DB;
        $settings = profile::rules($profile);
        $rows = [];
        $waiting = false;
        foreach (rule_registry::all() as $key => $rule) {
            $setting = $settings[$key] ?? null;
            if (empty($setting['enabled'])) {
                continue;
            }
            $result = $rule->check($content);
            $status = self::status($result, (int) $setting['tolerance']);
            $waiting = $waiting || $status === 'pending';
            $rows[] = [
                'key' => $key,
                'area' => rule_registry::area($rule),
                'status' => $status,
                'weight' => (int) $setting['weight'],
                'tolerance' => (int) $setting['tolerance'],
                'checked' => $result->checked,
                'pending' => $result->pending,
                'total' => $result->total,
                'findings' => $result->findings,
                'notes' => $result->notes,
            ];
        }
        $audit->state = $waiting ? self::WAITING : self::DONE;
        $audit->score = self::score($rows);
        $audit->minscore = (int) $profile->minpassscore;
        $audit->summaryjson = json_encode(['v' => 1, 'rules' => $rows], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        $audit->timemodified = time();
        // The row may be gone, if somebody has started another audit in the meantime.
        if (!$DB->record_exists('tool_semesterprep_audits', ['id' => $audit->id])) {
            return;
        }
        $DB->update_record('tool_semesterprep_audits', $audit);
        if ($audit->state === self::DONE) {
            \tool_semesterprep\event\audit_completed::create([
                'context' => $content->context,
                'objectid' => $audit->id,
                'userid' => $audit->userid,
                'other' => ['score' => $audit->score, 'minscore' => $audit->minscore],
            ])->trigger();
        }
    }

    /**
     * Outcome of one rule.
     *
     * @param rule_result $result what was found
     * @param int $tolerance number of findings that are accepted
     * @return string pass, fail, pending or none (nothing to check)
     */
    private static function status(rule_result $result, int $tolerance): string {
        if (!$result->checked) {
            return 'none';
        }
        if ($result->total > $tolerance) {
            // More addresses cannot make this better, but the list of findings is not complete yet.
            return $result->pending ? 'pending' : 'fail';
        }
        return $result->pending ? 'pending' : 'pass';
    }

    /**
     * Share of the weights that were passed.
     *
     * Rules without anything to check are left out: a course without pictures is not better for it.
     *
     * @param array $rows results of the rules
     * @return float|null per cent, null if nothing could be judged
     */
    public static function score(array $rows): ?float {
        $passed = $all = 0;
        foreach ($rows as $row) {
            if ($row['status'] === 'pass' || $row['status'] === 'fail') {
                $all += $row['weight'];
                $passed += $row['status'] === 'pass' ? $row['weight'] : 0;
            }
        }
        return $all ? round(100 * $passed / $all, 2) : null;
    }

    /**
     * Newest audit of a course.
     *
     * @param int $courseid course
     * @param bool $done finished ones only
     * @return stdClass|null
     */
    public static function latest(int $courseid, bool $done = false): ?stdClass {
        global $DB;
        $conditions = ['courseid' => $courseid] + ($done ? ['state' => self::DONE] : []);
        $rows = $DB->get_records('tool_semesterprep_audits', $conditions, 'id DESC', '*', 0, 1);
        return $rows ? reset($rows) : null;
    }

    /**
     * Did the course reach the score of its profile?
     *
     * @param stdClass $audit row of the audit
     * @return bool
     */
    public static function is_ready(stdClass $audit): bool {
        // A score of 79.996 must not read "80" and count as too low, so both use the same rounding.
        return $audit->score !== null && round((float) $audit->score, 1) >= (int) $audit->minscore;
    }

    /**
     * Is the audit still being worked on? After two hours it is taken as lost, for example because cron does not run.
     *
     * @param stdClass $audit row of the audit
     * @return bool
     */
    public static function is_running(stdClass $audit): bool {
        return (int) $audit->state === self::WAITING && $audit->timecreated > time() - self::LOST;
    }

    /**
     * Results by rule.
     *
     * @param stdClass $audit row of the audit
     * @return array
     */
    public static function results(stdClass $audit): array {
        $data = json_decode((string) $audit->summaryjson, true);
        return $data['rules'] ?? [];
    }
}
