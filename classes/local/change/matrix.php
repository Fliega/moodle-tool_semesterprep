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

use cm_info;
use stdClass;
use tool_semesterprep\local\dates\date_shifter;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * The course matrix: common settings of all activities side by side.
 *
 * Each cell has a value from a short list, or a number. A cell that would do harm is locked and says why, for example
 * completion settings when learners have completed the activity already.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class matrix {
    /** @var string[] activities whose maximum grade can be changed: "grade" holds points and one grade item exists */
    public const GRADED = ['assign', 'quiz', 'lesson', 'workshop', 'lti', 'h5pactivity'];

    /** @var string[] activities with a cut-off date */
    private const LATE = ['assign', 'forum'];

    /** @var int[] days a late submission can be accepted */
    private const LATE_DAYS = [1, 2, 3, 7, 14];

    /** @var int most cells in one request */
    public const MAX_EDITS = 5000;

    /** @var \course_modinfo activities of the course */
    private \course_modinfo $modinfo;

    /** @var array rows of the activities, module => instance => row */
    private array $instances = [];

    /** @var array activities with completion data, id => number */
    private array $completed = [];

    /** @var array grade items of activities, "module instance" => row with number of grades */
    private array $gradeitems = [];

    /** @var stdClass[]|null weights of grade categories, see categories() */
    private ?array $categories = null;

    /**
     * Constructor.
     *
     * @param stdClass $course course record
     */
    public function __construct(
        /** @var stdClass course record */
        private readonly stdClass $course,
    ) {
        global $DB;
        $this->modinfo = get_fast_modinfo($course);
        foreach (array_keys($this->modinfo->instances) as $modname) {
            if (in_array($modname, self::GRADED) || in_array($modname, self::LATE)) {
                $this->instances[$modname] = $DB->get_records($modname, ['course' => $course->id]);
            }
        }
        $this->completed = $DB->get_records_sql_menu(
            "SELECT cm.id, COUNT(1)
               FROM {course_modules} cm
               JOIN {course_modules_completion} c ON c.coursemoduleid = cm.id
              WHERE cm.course = ? AND c.completionstate <> 0
           GROUP BY cm.id",
            [$course->id]
        );
        $items = $DB->get_records_sql(
            "SELECT gi.id, gi.itemmodule, gi.iteminstance, gi.gradepass, gi.locked, COUNT(gg.id) AS grades
               FROM {grade_items} gi
          LEFT JOIN {grade_grades} gg ON gg.itemid = gi.id AND (gg.finalgrade IS NOT NULL OR gg.rawgrade IS NOT NULL)
              WHERE gi.courseid = ? AND gi.itemtype = 'mod' AND gi.itemnumber = 0
           GROUP BY gi.id, gi.itemmodule, gi.iteminstance, gi.gradepass, gi.locked",
            [$course->id]
        );
        foreach ($items as $item) {
            $this->gradeitems[$item->itemmodule . ' ' . $item->iteminstance] = $item;
        }
    }

    /**
     * Activities that can be shown in the matrix, in the order of the course page.
     *
     * @return cm_info[]
     */
    public function modules(): array {
        $result = [];
        foreach ($this->modinfo->sections as $cmids) {
            foreach ($cmids as $cmid) {
                $cm = $this->modinfo->cms[$cmid];
                $listed = !method_exists($cm, 'is_of_type_that_can_display') || $cm->is_of_type_that_can_display();
                if ($listed && !$cm->deletioninprogress && $cm->modname !== 'subsection') {
                    $result[$cmid] = $cm;
                }
            }
        }
        return $result;
    }

    /**
     * The cells of one activity.
     *
     * @param cm_info $cm activity
     * @return array column => ['value' => string, 'options' => string[], 'lock' => key of the reason or '']
     */
    public function cells(cm_info $cm): array {
        return [
            'visible' => $this->visible_cell($cm),
            'completion' => $this->completion_cell($cm),
            'late' => $this->late_cell($cm),
            'maxgrade' => $this->maxgrade_cell($cm),
        ];
    }

    /**
     * Shown, hidden, or available without a link on the course page.
     *
     * @param cm_info $cm activity
     * @return array
     */
    private function visible_cell(cm_info $cm): array {
        $value = $cm->visible ? ($cm->visibleoncoursepage ? 'show' : 'stealth') : 'hide';
        // Moodle hides everything in a hidden section and remembers the state of before by itself.
        $lock = $cm->get_section_info()->visible ? '' : 'sectionhidden';
        return ['value' => $value, 'options' => ['show', 'hide'], 'lock' => $lock];
    }

    /**
     * How the activity is completed.
     *
     * @param cm_info $cm activity
     * @return array
     */
    private function completion_cell(cm_info $cm): array {
        $options = ['none', 'manual'];
        if (plugin_supports('mod', $cm->modname, FEATURE_COMPLETION_TRACKS_VIEWS, false) && $cm->url) {
            $options[] = 'view';
        }
        if (plugin_supports('mod', $cm->modname, FEATURE_GRADE_HAS_GRADE, false) && $this->grade_item($cm)) {
            $options[] = 'grade';
        }
        $lock = '';
        if (!$this->course->enablecompletion || !\completion_info::is_enabled_for_site()) {
            $lock = 'nocompletion';
        } else if (isset($this->completed[$cm->id])) {
            $lock = 'completed';
        }
        return ['value' => $this->completion_value($cm), 'options' => $options, 'lock' => $lock];
    }

    /**
     * Present way of completing the activity.
     *
     * @param cm_info $cm activity
     * @return string
     */
    private function completion_value(cm_info $cm): string {
        if ($cm->completion != COMPLETION_TRACKING_AUTOMATIC) {
            return $cm->completion == COMPLETION_TRACKING_MANUAL ? 'manual' : 'none';
        }
        $custom = is_array($cm->customdata) ? array_filter((array) ($cm->customdata['customcompletionrules'] ?? [])) : [];
        $graded = $cm->completiongradeitemnumber !== null;
        if ($custom || $cm->completionpassgrade || $graded === (bool) $cm->completionview) {
            return 'custom';
        }
        return $graded ? 'grade' : 'view';
    }

    /**
     * Until when late work is accepted.
     *
     * @param cm_info $cm activity
     * @return array
     */
    private function late_cell(cm_info $cm): array {
        if (!in_array($cm->modname, self::LATE)) {
            return ['value' => '', 'options' => [], 'lock' => 'notsupported'];
        }
        $row = $this->instances[$cm->modname][$cm->instance];
        [$due, $cutoff] = [(int) $row->duedate, (int) $row->cutoffdate];
        $value = 'custom';
        if (!$cutoff) {
            $value = 'always';
        } else if ($due && $cutoff === $due) {
            $value = 'never';
        } else if ($due) {
            foreach (self::LATE_DAYS as $days) {
                // Both are seven days late when the clocks change in between: the same hour, and 168 hours.
                if ($cutoff === date_shifter::add($due, $days) || $cutoff === $due + $days * DAYSECS) {
                    $value = (string) $days;
                }
            }
        }
        if (!$due) {
            return ['value' => $value, 'options' => ['always'], 'lock' => 'nodue'];
        }
        return ['value' => $value, 'options' => ['always', 'never', ...array_map('strval', self::LATE_DAYS)], 'lock' => ''];
    }

    /**
     * Maximum grade in points.
     *
     * @param cm_info $cm activity
     * @return array
     */
    private function maxgrade_cell(cm_info $cm): array {
        $row = $this->instances[$cm->modname][$cm->instance] ?? null;
        if (!$row || !in_array($cm->modname, self::GRADED)) {
            return ['value' => '', 'options' => [], 'lock' => 'notsupported'];
        }
        $item = $this->grade_item($cm);
        $lock = '';
        if ($row->grade <= 0 || !$item) {
            // Negative numbers stand for a scale.
            $lock = $row->grade < 0 ? 'scale' : 'nograde';
        } else if ($item->grades > 0) {
            $lock = 'graded';
        } else if ($item->locked) {
            $lock = 'gradelocked';
        }
        return ['value' => $row->grade > 0 ? (string) (float) $row->grade : '', 'options' => [], 'lock' => $lock];
    }

    /**
     * Grade item of an activity.
     *
     * @param cm_info $cm activity
     * @return stdClass|null
     */
    private function grade_item(cm_info $cm): ?stdClass {
        return $this->gradeitems[$cm->modname . ' ' . $cm->instance] ?? null;
    }

    /**
     * Grade categories with a weight that can be changed.
     *
     * Only two of the ways to calculate a total use weights: "Weighted mean of grades" takes any number, "Natural"
     * takes shares of one hundred per cent.
     *
     * @return stdClass[] by id of the grade item: id, name, weight, natural, parent
     */
    public function categories(): array {
        global $DB;
        if ($this->categories !== null) {
            return $this->categories;
        }
        $rows = $DB->get_records_sql(
            "SELECT gi.id, c.fullname, c.parent, gi.aggregationcoef, gi.aggregationcoef2, gi.weightoverride, gi.locked,
                    p.aggregation, c.path
               FROM {grade_categories} c
               JOIN {grade_items} gi ON gi.itemtype = 'category' AND gi.iteminstance = c.id
               JOIN {grade_categories} p ON p.id = c.parent
              WHERE c.courseid = ? AND p.aggregation IN (?, ?)
           ORDER BY c.path, gi.id",
            [$this->course->id, GRADE_AGGREGATE_WEIGHTED_MEAN, GRADE_AGGREGATE_SUM]
        );
        $this->categories = [];
        foreach ($rows as $row) {
            $row->natural = (int) $row->aggregation === GRADE_AGGREGATE_SUM;
            $row->weight = $row->natural ? round($row->aggregationcoef2 * 100, 3) : round((float) $row->aggregationcoef, 5);
            $this->categories[$row->id] = $row;
        }
        return $this->categories;
    }

    /**
     * Turns edited cells into changes.
     *
     * @param array $edits list of ['target' => 'cm' or 'weight', 'id', 'field', 'value', 'old' => value the person saw or null]
     * @return array changes, and problems as list of ['id', 'field', 'reason']
     */
    public function to_changes(array $edits): array {
        if (count($edits) > self::MAX_EDITS) {
            throw new \moodle_exception('error_toomany', 'tool_semesterprep', '', self::MAX_EDITS);
        }
        $changes = $problems = $weights = [];
        $modules = $this->modules();
        foreach ($edits as $edit) {
            $id = (int) $edit['id'];
            if ($edit['target'] === 'weight') {
                $reason = $this->check_weight($id, $edit);
                if ($reason === '') {
                    $weights[$id] = (float) $edit['value'];
                }
            } else {
                $reason = isset($modules[$id]) ? $this->check_cell($modules[$id], $edit) : 'gone';
                if ($reason === '') {
                    $changes[] = $this->cell_changes($modules[$id], $edit['field'], $edit['value']);
                }
            }
            if ($reason !== '') {
                $problems[] = ['id' => $id, 'field' => $edit['field'], 'reason' => $reason];
            }
        }
        [$weightchanges, $weightproblems] = $this->weight_changes($weights);
        $changes = array_merge($weightchanges, ...$changes);
        $changes = array_values(array_filter($changes, fn($change) => !$change->is_empty()));
        return [$changes, array_merge($problems, $weightproblems)];
    }

    /**
     * Is the new value of a cell allowed?
     *
     * @param cm_info $cm activity
     * @param array $edit edited cell
     * @return string key of the reason, empty if it is fine
     */
    private function check_cell(cm_info $cm, array $edit): string {
        $cell = $this->cells($cm)[$edit['field']] ?? null;
        if (!$cell) {
            return 'notsupported';
        }
        if ($cell['lock'] !== '') {
            return $cell['lock'];
        }
        if (isset($edit['old']) && $edit['old'] !== $cell['value']) {
            return 'changedmeanwhile';
        }
        if ($edit['field'] !== 'maxgrade') {
            return in_array($edit['value'], $cell['options'], true) ? '' : 'badvalue';
        }
        return $this->check_maxgrade($cm, $edit['value']);
    }

    /**
     * Is this a possible maximum grade?
     *
     * @param cm_info $cm activity
     * @param string $value number as text
     * @return string key of the reason, empty if it is fine
     */
    private function check_maxgrade(cm_info $cm, string $value): string {
        global $CFG;
        $limit = (int) ($CFG->gradepointmax ?? 100);
        // Only quizzes store fractions.
        $pattern = $cm->modname === 'quiz' ? '/^\d{1,6}(\.\d{1,5})?$/D' : '/^\d{1,6}$/D';
        if (!preg_match($pattern, $value) || $value <= 0 || ($cm->modname !== 'quiz' && $value > $limit)) {
            return 'badvalue';
        }
        return $value < $this->grade_item($cm)->gradepass ? 'belowpass' : '';
    }

    /**
     * Is this a possible weight?
     *
     * @param int $id grade item
     * @param array $edit edited cell
     * @return string key of the reason, empty if it is fine
     */
    private function check_weight(int $id, array $edit): string {
        $category = $this->categories()[$id] ?? null;
        if (!$category) {
            return 'gone';
        }
        if ($category->locked) {
            return 'gradelocked';
        }
        if (isset($edit['old']) && !change::same($edit['old'], $category->weight)) {
            return 'changedmeanwhile';
        }
        $limit = $category->natural ? 100 : 10000;
        return preg_match('/^\d{1,5}(\.\d{1,5})?$/D', $edit['value']) && $edit['value'] <= $limit ? '' : 'badvalue';
    }

    /**
     * Changes for one cell of an activity.
     *
     * @param cm_info $cm activity
     * @param string $field column of the matrix
     * @param string $value new value
     * @return change[]
     */
    private function cell_changes(cm_info $cm, string $field, string $value): array {
        $id = (int) $cm->id;
        if ($field === 'visible') {
            return [
                new change('course_modules', $id, 'visible', (string) $cm->visible, $value === 'show' ? '1' : '0', $id),
                new change('course_modules', $id, 'visibleoncoursepage', (string) $cm->visibleoncoursepage, '1', $id),
            ];
        }
        if ($field === 'completion') {
            return $this->completion_changes($cm, $value);
        }
        $row = $this->instances[$cm->modname][$cm->instance];
        if ($field === 'maxgrade') {
            return [new change($cm->modname, (int) $row->id, 'grade', (string) $row->grade, $value, $id)];
        }
        $cutoff = match ($value) {
            'always' => 0,
            'never' => (int) $row->duedate,
            default => date_shifter::add((int) $row->duedate, (int) $value),
        };
        return [new change($cm->modname, (int) $row->id, 'cutoffdate', (string) $row->cutoffdate, (string) $cutoff, $id)];
    }

    /**
     * Changes for another way of completing an activity.
     *
     * @param cm_info $cm activity
     * @param string $value none, manual, view or grade
     * @return change[]
     */
    private function completion_changes(cm_info $cm, string $value): array {
        $new = [
            'completion' => match ($value) {
                'none' => (string) COMPLETION_TRACKING_NONE,
                'manual' => (string) COMPLETION_TRACKING_MANUAL,
                default => (string) COMPLETION_TRACKING_AUTOMATIC,
            },
            'completionview' => $value === 'view' ? '1' : '0',
            'completiongradeitemnumber' => $value === 'grade' ? '0' : null,
            'completionpassgrade' => '0',
        ];
        $changes = [];
        foreach ($new as $field => $wanted) {
            $old = $cm->$field === null ? null : (string) $cm->$field;
            $changes[] = new change('course_modules', (int) $cm->id, $field, $old, $wanted, (int) $cm->id);
        }
        return $changes;
    }

    /**
     * Changes for the weights of grade categories.
     *
     * @param float[] $weights new weights by grade item
     * @return array changes and problems
     */
    private function weight_changes(array $weights): array {
        global $DB;
        $changes = $problems = [];
        // Activities with a weight set by hand share the same one hundred per cent, except for extra credit.
        $sums = !$weights ? [] : $DB->get_records_sql_menu(
            "SELECT categoryid, SUM(aggregationcoef2) * 100
               FROM {grade_items}
              WHERE courseid = ? AND itemtype NOT IN ('course', 'category') AND weightoverride <> 0 AND aggregationcoef = 0
           GROUP BY categoryid",
            [$this->course->id]
        );
        foreach ($this->categories() as $id => $category) {
            // Weights of "Natural" set by hand share one hundred per cent.
            if ($category->natural && (isset($weights[$id]) || $category->weightoverride)) {
                $sums[$category->parent] = ($sums[$category->parent] ?? 0) + ($weights[$id] ?? $category->weight);
            }
        }
        foreach ($weights as $id => $weight) {
            $category = $this->categories()[$id];
            if (!$category->natural) {
                $changes[] = new change('grade_items', $id, 'aggregationcoef', $category->aggregationcoef, (string) $weight);
            } else if ($sums[$category->parent] > 100.0001) {
                $problems[] = ['id' => $id, 'field' => 'weight', 'reason' => 'over100'];
            } else {
                $share = (string) round($weight / 100, 5);
                $changes[] = new change('grade_items', $id, 'aggregationcoef2', $category->aggregationcoef2, $share);
                $changes[] = new change('grade_items', $id, 'weightoverride', (string) $category->weightoverride, '1');
            }
        }
        return [$changes, $problems];
    }
}
