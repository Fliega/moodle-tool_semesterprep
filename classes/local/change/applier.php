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

namespace tool_semesterprep\local\change;

use core_courseformat\formatactions;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Writes changes into a course: all or nothing, with a snapshot, and with everything Moodle derives from the values.
 *
 * This is the only place where the plugin changes a course. It trusts neither the caller nor a stored snapshot: each
 * row must belong to the course and each column must be on the list below. The rights of the person are not checked
 * here, callers do that with access::require_for_changes().
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class applier {
    /** @var string[] columns for the weight of a grade category */
    private const WEIGHTS = ['aggregationcoef', 'aggregationcoef2', 'weightoverride'];

    /** @var string[] conditions for completion; the expected day is a date and not one of them */
    private const COMPLETION = ['completion', 'completionview', 'completiongradeitemnumber', 'completionpassgrade'];

    /** @var array columns outside of the tables of activities that may be changed */
    private const COLUMNS = [
        'course' => ['startdate', 'enddate'],
        'course_sections' => ['availability'],
        'course_modules' => [
            'visible', 'visibleoncoursepage', 'availability', 'completion', 'completionview', 'completionexpected',
            'completiongradeitemnumber', 'completionpassgrade',
        ],
        'grade_items' => ['aggregationcoef', 'aggregationcoef2', 'weightoverride', 'hidden', 'locktime'],
    ];

    /** @var int[] activities touched by this action, id => id */
    private array $touched = [];

    /** @var array state of grade items before their activity was hidden or shown, id => [hidden, activity] */
    private array $hiddenbefore = [];

    /** @var array instances whose closing time has changed, quiz id => true */
    private array $closing = [];

    /**
     * Constructor.
     *
     * @param int $courseid course
     * @param int $userid who does it, 0 for the system
     */
    public function __construct(
        /** @var int course */
        private readonly int $courseid,
        /** @var int who does it */
        private readonly int $userid,
    ) {
    }

    /**
     * Writes the changes.
     *
     * A value that is no longer the expected old one was changed by somebody else in the meantime. It is left alone
     * and reported as a conflict.
     *
     * @param change[] $changes what to write
     * @param string $action kind of action, a constant of snapshot
     * @param callable|null $first called inside of the lock and the transaction, before anything is written
     * @return applied
     */
    public function apply(array $changes, string $action, ?callable $first = null): applied {
        global $DB;
        \core_php_time_limit::raise(300);
        $lock = \core\lock\lock_config::get_lock_factory('tool_semesterprep')->get_lock('course' . $this->courseid, 10);
        if (!$lock) {
            throw new \moodle_exception('error_locked', 'tool_semesterprep');
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            try {
                if ($first) {
                    $first();
                }
                [$valid, $conflicts] = $this->sort_out($changes);
                $extra = $this->write($valid);
                $done = array_merge($valid, $extra);
                $snapshotid = $done ? snapshot::store($this->courseid, $this->userid, $action, $done) : 0;
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                if ($transaction->is_disposed()) {
                    // The commit itself has failed. A second rollback would hide the reason.
                    throw $e;
                }
                $transaction->rollback($e);
            }
        } finally {
            $lock->release();
        }
        if ($done) {
            $this->follow_up($done, $action, $snapshotid);
        }
        return new applied($snapshotid, $done, $conflicts);
    }

    /**
     * Separates changes that can be written from those whose value is not the expected one any more.
     *
     * @param change[] $changes what to write
     * @return array two lists of changes: to write, in conflict
     */
    private function sort_out(array $changes): array {
        global $DB;
        $ids = [];
        foreach ($changes as $change) {
            if (!$this->is_allowed($change->table, $change->field)) {
                throw new \coding_exception('Not a column this plugin may change: ' . $change->table . '.' . $change->field);
            }
            $ids[$change->table][$change->id] = $change->id;
        }
        $rows = [];
        foreach ($ids as $table => $list) {
            $rows[$table] = $DB->get_records_list($table, 'id', $list);
        }
        $modules = $this->module_ids($changes);
        $valid = $conflicts = [];
        foreach ($changes as $change) {
            $row = $rows[$change->table][$change->id] ?? null;
            if ($row && (int) $row->{$this->course_column($change->table)} !== $this->courseid) {
                throw new \coding_exception('This row belongs to another course: ' . $change->table . ' ' . $change->id);
            }
            if (!$row || ($change->cmid && !isset($modules[$change->cmid]))) {
                $conflicts[] = $change;
            } else if (!change::same($row->{$change->field}, $change->old)) {
                $conflicts[] = $change;
            } else if (!$change->is_empty() || $change->field === 'hidden') {
                // Hidden grades that stay hidden are no change, but this has to be written again after an undo, see below.
                $valid[] = $change;
            }
        }
        [$valid, $blocked] = $this->sort_out_blocked($valid);
        return [$valid, array_merge($conflicts, $blocked)];
    }

    /**
     * Separates changes that would do harm in the present state of the course.
     *
     * The matrix locks such cells before anybody edits them. An undo comes later: meanwhile learners may have grades, or
     * the section may be hidden.
     *
     * @param change[] $changes what to write
     * @return array two lists of changes: to write, blocked
     */
    private function sort_out_blocked(array $changes): array {
        $states = $this->module_states($changes);
        $grades = $this->grade_states($changes);
        // Shown in a hidden section, an activity could be opened by its address. Its grades have to stay hidden as well.
        $hidden = [];
        foreach ($changes as $change) {
            if ($change->field === 'visible' && $change->new === '1' && empty($states[$change->cmid]->sectionvisible)) {
                $hidden[$change->cmid] = true;
            }
        }
        $valid = $blocked = [];
        foreach ($changes as $change) {
            $state = $states[$change->cmid] ?? null;
            $stop = match (true) {
                in_array($change->field, ['visible', 'visibleoncoursepage', 'hidden']) => isset($hidden[$change->cmid]),
                // Learners tick these activities themselves, and nothing could calculate that again.
                in_array($change->field, self::COMPLETION) =>
                    $state && $state->completion == COMPLETION_TRACKING_MANUAL && $state->done,
                $change->field === 'grade' => $this->is_grade_blocked($grades["$change->table $change->id"] ?? null, $change),
                in_array($change->field, self::WEIGHTS) => !empty($grades[$change->id]->locked),
                default => false,
            };
            if ($stop) {
                $blocked[] = $change;
            } else {
                $valid[] = $change;
            }
        }
        return [$valid, $blocked];
    }

    /**
     * Must this maximum grade stay as it is?
     *
     * @param stdClass|null $item grade item, null for none
     * @param change $change new maximum grade
     * @return bool
     */
    private function is_grade_blocked(?stdClass $item, change $change): bool {
        return $item && ($item->grades > 0 || $item->locked || $change->new < $item->gradepass);
    }

    /**
     * Section and completion of the activities in the list.
     *
     * @param change[] $changes what to write
     * @return stdClass[] by id of the activity: sectionvisible, completion, done
     */
    private function module_states(array $changes): array {
        global $DB;
        $ids = [];
        foreach ($changes as $change) {
            if ($change->table === 'course_modules') {
                $ids[$change->id] = $change->id;
            }
        }
        if (!$ids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($ids);
        return $DB->get_records_sql(
            "SELECT cm.id, cm.completion, cs.visible AS sectionvisible,
                    (SELECT COUNT(1)
                       FROM {course_modules_completion} c
                      WHERE c.coursemoduleid = cm.id AND c.completionstate <> 0) AS done
               FROM {course_modules} cm
               JOIN {course_sections} cs ON cs.id = cm.section
              WHERE cm.id $in",
            $params
        );
    }

    /**
     * Grade items of the course, if a maximum grade or a weight is in the list.
     *
     * @param change[] $changes what to write
     * @return stdClass[] by id, and those of activities also by "module instance": locked, gradepass, grades
     */
    private function grade_states(array $changes): array {
        global $DB;
        if (!array_filter($changes, fn($change) => $change->field === 'grade' || in_array($change->field, self::WEIGHTS))) {
            return [];
        }
        $items = $DB->get_records_sql(
            "SELECT gi.id, gi.itemtype, gi.itemmodule, gi.iteminstance, gi.itemnumber, gi.locked, gi.gradepass,
                    (SELECT COUNT(1)
                       FROM {grade_grades} gg
                      WHERE gg.itemid = gi.id AND (gg.finalgrade IS NOT NULL OR gg.rawgrade IS NOT NULL)) AS grades
               FROM {grade_items} gi
              WHERE gi.courseid = ?",
            [$this->courseid]
        );
        foreach ($items as $item) {
            if ($item->itemtype === 'mod' && !$item->itemnumber) {
                $items["$item->itemmodule $item->iteminstance"] = $item;
            }
        }
        return $items;
    }

    /**
     * Which of the activities named by the changes still exist in this course?
     *
     * @param change[] $changes list of changes
     * @return array id => id
     */
    private function module_ids(array $changes): array {
        global $DB;
        $ids = array_filter(array_unique(array_map(fn($change) => $change->cmid, $changes)));
        if (!$ids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        return $DB->get_records_select_menu(
            'course_modules',
            "course = :course AND deletioninprogress = 0 AND id $in",
            ['course' => $this->courseid] + $params,
            '',
            'id, id AS sameid'
        );
    }

    /**
     * May this column be changed at all?
     *
     * @param string $table table
     * @param string $field column
     * @return bool
     */
    private function is_allowed(string $table, string $field): bool {
        if (isset(self::COLUMNS[$table])) {
            return in_array($field, self::COLUMNS[$table], true);
        }
        if (in_array($field, \tool_semesterprep\local\dates\date_fields::columns($table), true)) {
            return true;
        }
        return $field === 'grade' && in_array($table, matrix::GRADED, true);
    }

    /**
     * Name of the column that holds the course.
     *
     * @param string $table table
     * @return string
     */
    private function course_column(string $table): string {
        return match ($table) {
            'course' => 'id',
            'grade_items' => 'courseid',
            default => 'course',
        };
    }

    /**
     * Writes the values, row by row.
     *
     * @param change[] $changes checked changes
     * @return change[] further values that Moodle changed along with them
     */
    private function write(array $changes): array {
        $rows = [];
        $categories = $this->category_states($changes);
        foreach ($changes as $change) {
            $rows[$change->table . ' ' . $change->id][] = $change;
            if ($change->cmid) {
                $this->touched[$change->cmid] = $change->cmid;
            }
        }
        foreach ($rows as $list) {
            $values = [];
            foreach ($list as $change) {
                $values[$change->field] = $change->new;
            }
            [$table, $id] = [$list[0]->table, $list[0]->id];
            if ($table === 'course') {
                // The check of Moodle for "end before start" needs both dates.
                $course = get_course($id, false);
                update_course((object) ($values + ['id' => $id, 'startdate' => $course->startdate, 'enddate' => $course->enddate]));
            } else if ($table === 'grade_items') {
                $this->write_grade_item($id, $values);
            } else if ($table === 'course_modules') {
                $this->write_course_module($id, $values);
            } else if ($table === 'course_sections') {
                $this->write_row($table, $id, $values);
            } else {
                $this->write_instance($table, $id, $values);
            }
        }
        $this->keep_category_states($categories);
        return $this->hidden_changes($rows);
    }

    /**
     * Which grade categories are hidden, if this action shows or hides activities.
     *
     * Moodle shows the whole category when one of its activities is shown. For a teacher who has hidden the category by
     * hand, that would publish grades of other activities.
     *
     * @param change[] $changes checked changes
     * @return array table => id => hidden
     */
    private function category_states(array $changes): array {
        global $DB;
        if (!array_filter($changes, fn($change) => in_array($change->field, ['visible', 'visibleoncoursepage']))) {
            return [];
        }
        $select = "courseid = ? AND itemtype IN ('category', 'course') AND hidden <> 0";
        return [
            'grade_categories' => $DB->get_records_select_menu(
                'grade_categories',
                'courseid = ? AND hidden <> 0',
                [$this->courseid],
                '',
                'id, hidden'
            ),
            'grade_items' => $DB->get_records_select_menu('grade_items', $select, [$this->courseid], '', 'id, hidden'),
        ];
    }

    /**
     * Puts the noted states back.
     *
     * @param array $states result of category_states()
     */
    private function keep_category_states(array $states): void {
        global $DB;
        foreach ($states as $table => $rows) {
            foreach ($rows as $id => $hidden) {
                $DB->set_field_select($table, 'hidden', $hidden, 'id = ? AND hidden <> ?', [$id, $hidden]);
            }
        }
    }

    /**
     * Updates a row and its time of change.
     *
     * @param string $table table
     * @param int $id row
     * @param array $values new values by column
     */
    private function write_row(string $table, int $id, array $values): void {
        global $DB;
        if (isset($DB->get_columns($table)['timemodified'])) {
            $values['timemodified'] = time();
        }
        $DB->update_record($table, (object) (['id' => $id] + $values));
    }

    /**
     * Updates an activity. A maximum grade also changes the gradebook.
     *
     * @param string $modname name of the module, which is also its table
     * @param int $id instance
     * @param array $values new values by column
     */
    private function write_instance(string $modname, int $id, array $values): void {
        global $CFG, $DB;
        if ($modname === 'quiz' && isset($values['timeclose'])) {
            $this->closing[$id] = true;
        }
        $grade = $values['grade'] ?? null;
        if ($modname === 'quiz' && $grade !== null) {
            unset($values['grade']);
        }
        if ($values) {
            $this->write_row($modname, $id, $values);
        }
        if ($grade === null) {
            return;
        }
        require_once($CFG->dirroot . '/mod/' . $modname . '/lib.php');
        if ($modname === 'quiz') {
            $this->write_quiz_grade($id, (float) $grade);
            return;
        }
        $cm = get_coursemodule_from_instance($modname, $id, $this->courseid, false, MUST_EXIST);
        $instance = $DB->get_record($modname, ['id' => $id], '*', MUST_EXIST);
        // Both are expected by the grade functions of several activities.
        $instance->cmidnumber = $cm->idnumber;
        $instance->courseid = $this->courseid;
        component_callback('mod_' . $modname, 'grade_item_update', [$instance]);
    }

    /**
     * Updates the maximum grade of a quiz.
     *
     * @param int $id quiz
     * @param float $grade new maximum
     */
    private function write_quiz_grade(int $id, float $grade): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $quizobj = \mod_quiz\quiz_settings::create($id);
        $quiz = $quizobj->get_quiz();
        if ($quiz->grade <= 0 || $DB->record_exists('quiz_grades', ['quiz' => $id])) {
            $quizobj->get_grade_calculator()->update_quiz_maximum_grade($grade);
            return;
        }
        // Without grades there is nothing to calculate. The function above works out the whole gradebook for each quiz,
        // which takes minutes in a large course, and it shows grades that the teacher has hidden by hand.
        $factor = $grade / $quiz->grade;
        $this->write_row('quiz', $id, ['grade' => $grade]);
        $DB->execute(
            'UPDATE {quiz_feedback} SET mingrade = mingrade * ?, maxgrade = maxgrade * ? WHERE quizid = ?',
            [$factor, $factor, $id]
        );
        grade_update('mod/quiz', $this->courseid, 'mod', 'quiz', $id, 0, null, [
            'itemname' => $quiz->name,
            'gradetype' => GRADE_TYPE_VALUE,
            'grademax' => $grade,
            'grademin' => 0,
        ]);
        \mod_quiz\event\quiz_grade_updated::create([
            'context' => $quizobj->get_context(),
            'objectid' => $id,
            'other' => ['oldgrade' => $quiz->grade + 0, 'newgrade' => $grade],
        ])->trigger();
    }

    /**
     * Updates the weight, the dates or the visibility of a grade item.
     *
     * @param int $id grade item
     * @param array $values new values by column
     */
    private function write_grade_item(int $id, array $values): void {
        global $DB;
        $item = \grade_item::fetch(['id' => $id, 'courseid' => $this->courseid]);
        foreach ($values as $field => $value) {
            // Not with set_hidden(): that would show the category of the item as well.
            $item->$field = $value;
        }
        $item->update('tool/semesterprep');
        if (isset($values['hidden']) && $item->itemtype === 'category') {
            // Moodle keeps the state of a category in two places.
            $DB->set_field('grade_categories', 'hidden', $values['hidden'], ['id' => $item->iteminstance]);
        }
        if (array_diff_key($values, ['hidden' => 1, 'locktime' => 1])) {
            $item->force_regrading();
        }
    }

    /**
     * Updates the common settings of an activity.
     *
     * @param int $cmid activity
     * @param array $values new values by column
     */
    private function write_course_module(int $cmid, array $values): void {
        global $DB;
        $visible = array_intersect_key($values, ['visible' => 1, 'visibleoncoursepage' => 1]);
        if ($visible) {
            $cm = get_coursemodule_from_id('', $cmid, $this->courseid, false, MUST_EXIST);
            foreach ($this->hidden_grades($cm) as $id => $hidden) {
                $this->hiddenbefore[$id] = [(string) $hidden, $cmid];
            }
            formatactions::cm($this->courseid)->set_visibility(
                $cmid,
                (int) ($visible['visible'] ?? $cm->visible),
                (int) ($visible['visibleoncoursepage'] ?? $cm->visibleoncoursepage),
                false
            );
        }
        $values = array_diff_key($values, $visible);
        if ($values) {
            $DB->update_record('course_modules', (object) (['id' => $cmid] + $values));
        }
    }

    /**
     * State of the grade items of activities that were hidden or shown.
     *
     * Moodle hides the grades together with an activity, and shows them together with it. If a teacher had hidden the
     * grades by hand before, an undo would publish them. So their state is noted, also when it did not change.
     *
     * @param array $rows rows written by this action, "table id" => changes
     * @return change[]
     */
    private function hidden_changes(array $rows): array {
        global $DB;
        if (!$this->hiddenbefore) {
            return [];
        }
        $changes = [];
        $now = $DB->get_records_list('grade_items', 'id', array_keys($this->hiddenbefore), 'id', 'id, hidden');
        foreach ($now as $id => $item) {
            if (!isset($rows["grade_items $id"])) {
                [$before, $cmid] = $this->hiddenbefore[$id];
                $changes[] = new change('grade_items', (int) $id, 'hidden', $before, (string) $item->hidden, $cmid);
            }
        }
        return $changes;
    }

    /**
     * Whether the grades of an activity are hidden.
     *
     * @param stdClass $cm activity
     * @return array value of "hidden" by id of the grade item
     */
    private function hidden_grades(stdClass $cm): array {
        global $DB;
        return $DB->get_records_menu('grade_items', [
            'courseid' => $this->courseid,
            'itemtype' => 'mod',
            'itemmodule' => $cm->modname,
            'iteminstance' => $cm->instance,
        ], 'id', 'id, hidden');
    }

    /**
     * Brings calendar, caches and logs in line. Runs after the commit, because others read what was written.
     *
     * @param change[] $changes what was written
     * @param string $action kind of action
     * @param int $snapshotid snapshot
     */
    private function follow_up(array $changes, string $action, int $snapshotid): void {
        global $DB;
        rebuild_course_cache($this->courseid, true);
        $modinfo = get_fast_modinfo($this->courseid);
        $bymodule = [];
        foreach ($this->touched as $cmid) {
            $cm = $modinfo->cms[$cmid] ?? null;
            if ($cm) {
                $bymodule[$cm->modname][$cm->instance] = $cm;
            }
        }
        foreach ($bymodule as $modname => $cms) {
            $instances = $DB->get_records_list($modname, 'id', array_keys($cms));
            foreach ($cms as $id => $cm) {
                if (isset($instances[$id])) {
                    $this->refresh_calendar($cm, $instances[$id]);
                    \core\event\course_module_updated::create_from_cm($cm->get_course_module_record(true), $cm->context)->trigger();
                }
            }
        }
        $this->renew_completion($changes, $modinfo);
        if ($this->closing) {
            // Open attempts keep their own closing time.
            quiz_update_open_attempts(['quizid' => array_keys($this->closing)]);
        }
        \tool_semesterprep\event\bulk_update_executed::create([
            'context' => \context_course::instance($this->courseid),
            'objectid' => $snapshotid,
            'userid' => $this->userid,
            'other' => ['action' => $action, 'changes' => count($changes), 'activities' => count($this->touched)],
        ])->trigger();
    }

    /**
     * Brings the completion of learners in line with new conditions, as the form of an activity does.
     *
     * @param change[] $changes what was written
     * @param \course_modinfo $modinfo activities of the course
     */
    private function renew_completion(array $changes, \course_modinfo $modinfo): void {
        global $CFG;
        $automatic = $cms = [];
        foreach ($changes as $change) {
            if ($change->table === 'course_modules' && in_array($change->field, self::COMPLETION)) {
                $cms[$change->id] = $modinfo->cms[$change->id] ?? null;
            }
        }
        if (!$cms) {
            return;
        }
        require_once($CFG->libdir . '/completionlib.php');
        $completion = new \completion_info(get_course($this->courseid));
        foreach (array_filter($cms) as $id => $cm) {
            if ($cm->completion == COMPLETION_TRACKING_AUTOMATIC) {
                $automatic[] = $id;
            } else {
                // At once: a learner may tick the activity in the next moment.
                $completion->delete_all_state($cm);
            }
        }
        if ($automatic) {
            // One step for each learner and activity, which is too much for the person who waits for the page.
            \tool_semesterprep\task\completion_task::queue($this->courseid, $automatic);
        }
    }

    /**
     * Renews the calendar entries of an activity.
     *
     * @param \cm_info $cm activity
     * @param stdClass $instance its row
     */
    private function refresh_calendar(\cm_info $cm, stdClass $instance): void {
        global $CFG;
        require_once($CFG->dirroot . '/calendar/lib.php');
        require_once($CFG->dirroot . '/mod/' . $cm->modname . '/lib.php');
        if ($cm->modname === 'quiz') {
            require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        }
        $record = $cm->get_course_module_record(true);
        if ($cm->modname === 'bigbluebuttonbn') {
            $instance->coursemodule = $cm->id;
            $instance->completionexpected = $cm->completionexpected;
            \mod_bigbluebuttonbn\local\helpers\mod_helper::process_post_save($instance);
        } else if (component_callback_exists('mod_' . $cm->modname, 'refresh_events')) {
            component_callback('mod_' . $cm->modname, 'refresh_events', [$this->courseid, $instance, $record]);
        }
        \core_completion\api::update_completion_date_event(
            $cm->id,
            $cm->modname,
            $instance->id,
            $cm->completionexpected ?: null
        );
    }
}
