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

namespace tool_semesterprep\local;

use stdClass;
use tool_semesterprep\local\audit\auditor;
use tool_semesterprep\local\audit\profile;
use tool_semesterprep\local\audit\rule_registry;
use tool_semesterprep\local\dates\date_shifter;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Reminders before the term: 14, 7 and 3 days before the start, or as set by the administrator.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class nudge {
    /** @var int most courses in one run; the rest follows on the next day, or when the task is started by hand */
    private const MAX_COURSES = 1000;

    /**
     * Constructor.
     *
     * @param int $now present time
     * @param int $limit most courses in one run, the others follow in the next one
     */
    public function __construct(
        /** @var int present time */
        private readonly int $now,
        /** @var int most courses in one run */
        private readonly int $limit = self::MAX_COURSES,
    ) {
    }

    /**
     * Days before the start on which reminders go out.
     *
     * @return int[] smallest first
     */
    public static function stages(): array {
        $days = array_map('intval', preg_split('/[\s,;]+/', (string) get_config('tool_semesterprep', 'nudgedays')));
        $days = array_unique(array_filter($days, fn($day) => $day > 0 && $day <= 90));
        sort($days);
        return $days;
    }

    /**
     * Checks all courses that start soon and sends the reminders.
     *
     * @return int number of messages
     */
    public function run(): int {
        global $DB;
        $stages = self::stages();
        if (!$stages) {
            return 0;
        }
        // If cron did not run on the exact day, the reminder goes out on the next one instead of being lost.
        $sent = $before = 0;
        $left = $this->limit;
        foreach ($stages as $stage) {
            $courses = $left > 0 ? $this->courses($stage, $before, $left) : [];
            $before = $stage;
            $left -= count($courses);
            foreach ($courses as $course) {
                try {
                    $sent += $this->remind($course, $stage);
                } catch (\Throwable $e) {
                    // One damaged course must not keep the teachers of all others from their reminder.
                    mtrace("  Course $course->id: " . $e->getMessage());
                }
            }
        }
        return $sent;
    }

    /**
     * Courses that have reached a stage and were not handled yet.
     *
     * @param int $stage days before the start
     * @param int $before the next smaller stage, 0 for none
     * @param int $limit most courses
     * @return stdClass[]
     */
    private function courses(int $stage, int $before, int $limit): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT c.*
               FROM {course} c
              WHERE c.startdate > ? AND c.startdate <= ? AND c.id <> ?
                    AND NOT EXISTS (SELECT 1
                                      FROM {tool_semesterprep_nudges} n
                                     WHERE n.courseid = c.id AND n.startdate = c.startdate AND n.stage = ?)
           ORDER BY c.startdate, c.id",
            [$this->now + $before * DAYSECS, $this->now + $stage * DAYSECS, SITEID, $stage],
            0,
            $limit
        );
    }

    /**
     * Audits one course and tells its teachers if it is not ready.
     *
     * @param stdClass $course course record
     * @param int $stage days before the start
     * @return int number of messages
     */
    private function remind(stdClass $course, int $stage): int {
        // Noted first and for the course as a whole, so that a stage is never repeated, whatever happens below.
        $this->note($course, $stage, 0, null);
        $profile = profile::assigned($course);
        if (!$profile) {
            return 0;
        }
        // Known results of addresses are used at once. Unknown ones are asked in the background, for the next stage.
        $audit = auditor::run($course, $profile, 0);
        if ($audit->score === null || auditor::is_ready($audit)) {
            return 0;
        }
        $sent = 0;
        foreach ($this->recipients($course) as $user) {
            if ($this->send($course, $user, $audit)) {
                $this->note($course, $stage, (int) $user->id, (float) $audit->score);
                $sent++;
            }
        }
        return $sent;
    }

    /**
     * Remembers that a stage of a course was handled, or that a person was reminded.
     *
     * @param stdClass $course course record
     * @param int $stage days before the start
     * @param int $userid person, 0 for the course as a whole
     * @param float|null $score score of the course
     */
    private function note(stdClass $course, int $stage, int $userid, ?float $score): void {
        global $DB;
        $DB->insert_record('tool_semesterprep_nudges', (object) [
            'courseid' => $course->id,
            'userid' => $userid,
            'stage' => $stage,
            'startdate' => $course->startdate,
            'score' => $score,
            'timecreated' => time(),
        ]);
    }

    /**
     * Teachers with an active enrolment who can do something about it.
     *
     * @param stdClass $course course record
     * @return stdClass[]
     */
    private function recipients(stdClass $course): array {
        $context = \context_course::instance($course->id);
        $users = get_enrolled_users($context, 'tool/semesterprep:bulkedit', 0, 'u.*', 'u.id', 0, 0, true);
        return array_filter($users, fn($user) => !$user->suspended && has_all_capabilities(
            ['tool/semesterprep:audit', 'moodle/course:viewhiddenactivities', 'moodle/course:viewhiddensections'],
            $context,
            $user
        ));
    }

    /**
     * Sends the reminder in the language of the person.
     *
     * @param stdClass $course course record
     * @param stdClass $user recipient
     * @param stdClass $audit result
     * @return bool
     */
    private function send(stdClass $course, stdClass $user, stdClass $audit): bool {
        $before = force_current_language($user->lang);
        try {
            $context = \context_course::instance($course->id);
            $url = new \moodle_url('/admin/tool/semesterprep/course.php', ['id' => $course->id]);
            $a = (object) [
                'course' => format_string($course->fullname, true, ['context' => $context, 'escape' => false]),
                'firstname' => $user->firstname,
                'date' => userdate($course->startdate, get_string('strftimedate', 'langconfig'), $user->timezone),
                'days' => $this->days_left($course),
                'score' => format_float((float) $audit->score, 1, true, true),
                'minscore' => $audit->minscore,
                'url' => $url->out(false),
            ];
            $points = $this->points($audit);
            $text = get_string('nudge_body', 'tool_semesterprep', $a) . "\n\n- " . implode("\n- ", $points)
                . "\n\n" . get_string('nudge_link', 'tool_semesterprep') . "\n" . $a->url;
            $html = text_to_html(s(get_string('nudge_body', 'tool_semesterprep', $a)), false, false, true)
                . \html_writer::alist(array_map('s', $points))
                . \html_writer::tag('p', \html_writer::link($url, get_string('nudge_link', 'tool_semesterprep')));
            $message = new \core\message\message();
            $message->component = 'tool_semesterprep';
            $message->name = 'pretermnudge';
            $message->courseid = $course->id;
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->subject = get_string('nudge_subject', 'tool_semesterprep', $a);
            $message->fullmessage = $text;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = $html;
            $message->smallmessage = $message->subject;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $a->course;
            return (bool) message_send($message);
        } finally {
            force_current_language($before);
        }
    }

    /**
     * Days on the calendar until the course starts. Seconds would count one too many when the clocks go back before it.
     *
     * @param stdClass $course course
     * @return int
     */
    private function days_left(stdClass $course): int {
        $shifter = new date_shifter(\core_date::get_server_timezone_object(), 0);
        return max(1, date_shifter::days_between($shifter->day($this->now), $shifter->day((int) $course->startdate)));
    }

    /**
     * What is missing, the heaviest rules first.
     *
     * @param stdClass $audit result
     * @return string[] at most six lines
     */
    private function points(stdClass $audit): array {
        $rules = rule_registry::all();
        $failed = array_filter(auditor::results($audit), fn($row) => $row['status'] === 'fail' && isset($rules[$row['key']]));
        usort($failed, fn($a, $b) => [$b['weight'], $b['total']] <=> [$a['weight'], $a['total']]);
        return array_map(
            fn($row) => $rules[$row['key']]->get_name() . ' (' . $row['total'] . ')',
            array_slice($failed, 0, 6)
        );
    }
}
