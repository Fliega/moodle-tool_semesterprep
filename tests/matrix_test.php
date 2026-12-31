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

namespace tool_semesterprep;

use tool_semesterprep\local\change\applier;
use tool_semesterprep\local\change\matrix;
use tool_semesterprep\local\change\snapshot;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Course matrix.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\change\matrix
 * @covers     \tool_semesterprep\local\change\applier
 */
final class matrix_test extends \advanced_testcase {
    /** @var \stdClass course of the test */
    private \stdClass $course;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(
            ['enablecompletion' => 1, 'numsections' => 2],
            ['createsections' => true]
        );
    }

    /**
     * Creates an activity.
     *
     * @param string $type module
     * @param array $data settings
     * @return \stdClass
     */
    private function module(string $type, array $data = []): \stdClass {
        return $this->getDataGenerator()->create_module($type, $data + ['course' => $this->course->id, 'section' => 1]);
    }

    /**
     * Cells of an activity.
     *
     * @param \stdClass $module activity
     * @return array
     */
    private function cells(\stdClass $module): array {
        $matrix = new matrix(get_course($this->course->id));
        return $matrix->cells($matrix->modules()[$module->cmid]);
    }

    /**
     * Saves one cell.
     *
     * @param \stdClass $module activity
     * @param string $field column
     * @param string $value value
     * @return array|\tool_semesterprep\local\change\applied problems, or the result
     */
    private function save(\stdClass $module, string $field, string $value) {
        [$changes, $problems] = (new matrix(get_course($this->course->id)))->to_changes([
            ['target' => 'cm', 'id' => $module->cmid, 'field' => $field, 'value' => $value, 'old' => null],
        ]);
        return $problems ?: (new applier($this->course->id, 2))->apply($changes, snapshot::MATRIX);
    }

    /**
     * Undoes a change.
     *
     * @param int $id snapshot
     */
    private function undo(int $id): void {
        global $DB;
        snapshot::restore($DB->get_record('tool_semesterprep_snapshots', ['id' => $id]), 2);
    }

    /**
     * Each value can be set, is read back, and can be undone.
     */
    public function test_values(): void {
        $assign = $this->module('assign', ['duedate' => strtotime('2027-02-01 12:00'), 'grade' => 100]);
        $before = array_column($this->cells($assign), 'value');
        $this->assertSame(['show', 'none', 'always', '100'], $before);
        $values = ['visible' => ['hide', 'show'], 'completion' => ['manual', 'view', 'grade', 'none'],
            'late' => ['never', '7', 'always'], 'maxgrade' => ['40', '55', '100']];
        foreach ($values as $field => $list) {
            foreach ($list as $value) {
                $present = $this->cells($assign)[$field]['value'];
                if ($present === $value) {
                    continue;
                }
                $result = $this->save($assign, $field, $value);
                $this->assertSame($value, $this->cells($assign)[$field]['value'], $field);
                $this->undo($result->snapshotid);
                $this->assertSame($present, $this->cells($assign)[$field]['value'], $field);
                $this->save($assign, $field, $value);
            }
        }
        $this->assertSame($before, array_column($this->cells($assign), 'value'));
    }

    /**
     * Cells that are locked say why, and cannot be changed by a request either.
     */
    public function test_locks(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $page = $this->module('page', ['completion' => COMPLETION_TRACKING_MANUAL]);
        $scale = $this->getDataGenerator()->create_scale();
        $graded = $this->module('assign');
        grade_update('mod/assign', $this->course->id, 'mod', 'assign', $graded->id, 0, ['userid' => $user->id, 'rawgrade' => 50]);
        $cases = [
            [$page, 'maxgrade', 'notsupported'],
            [$page, 'late', 'notsupported'],
            [$this->module('assign', ['grade' => -$scale->id]), 'maxgrade', 'scale'],
            [$this->module('assign', ['grade' => 0]), 'maxgrade', 'nograde'],
            [$this->module('assign', ['duedate' => 0]), 'late', 'nodue'],
            [$graded, 'maxgrade', 'graded'],
        ];
        $DB->insert_record('course_modules_completion', ['coursemoduleid' => $page->cmid, 'userid' => $user->id,
            'completionstate' => 1, 'timemodified' => time()]);
        $cases[] = [$page, 'completion', 'completed'];
        foreach ($cases as [$module, $field, $reason]) {
            $this->assertSame($reason, $this->cells($module)[$field]['lock']);
            $this->assertSame($reason, $this->save($module, $field, $field === 'maxgrade' ? '10' : 'manual')[0]['reason']);
        }
        $section = get_fast_modinfo($this->course)->get_section_info(1);
        \core_courseformat\formatactions::section($this->course)->update($section, ['visible' => 0]);
        $this->assertSame('sectionhidden', $this->cells($page)['visible']['lock']);
    }

    /**
     * Wrong values are refused.
     */
    public function test_wrong_values(): void {
        $assign = $this->module('assign', ['gradepass' => 50]);
        $wrong = [['maxgrade', '-1', 'badvalue'], ['maxgrade', 'x', 'badvalue'], ['maxgrade', 'NAN', 'badvalue'],
            ['maxgrade', '1e99', 'badvalue'], ['maxgrade', '40', 'belowpass'], ['visible', 'custom', 'badvalue'],
            ['maxgrade', '12.5', 'badvalue'], ['name', 'x', 'notsupported']];
        foreach ($wrong as [$field, $value, $reason]) {
            $this->assertSame($reason, $this->save($assign, $field, $value)[0]['reason'], "$field $value");
        }
        $foreign = $this->getDataGenerator()->create_module('page', ['course' => $this->getDataGenerator()->create_course()->id]);
        $this->assertSame('gone', $this->save($foreign, 'visible', 'hide')[0]['reason']);
    }

    /**
     * Somebody else has changed a cell since the page was opened.
     */
    public function test_changed_meanwhile(): void {
        $page = $this->module('page');
        [, $problems] = (new matrix(get_course($this->course->id)))->to_changes([
            ['target' => 'cm', 'id' => $page->cmid, 'field' => 'visible', 'value' => 'show', 'old' => 'hide'],
        ]);
        $this->assertSame('changedmeanwhile', $problems[0]['reason']);
    }

    /**
     * Showing an activity and undoing it never shows grades that a teacher has hidden.
     */
    public function test_hidden_grades_stay_hidden(): void {
        global $DB;
        $assign = $this->module('assign', ['visible' => 1]);
        $category = $this->getDataGenerator()->create_grade_category(['courseid' => $this->course->id, 'fullname' => 'Exams']);
        $item = \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $assign->id, 'courseid' => $this->course->id]);
        $item->set_parent($category->id);
        \grade_category::fetch(['id' => $category->id])->set_hidden(1, true);
        $hidden = fn() => [
            (int) $DB->get_field('grade_items', 'hidden', ['id' => $item->id]),
            (int) $DB->get_field('grade_items', 'hidden', ['itemtype' => 'category', 'iteminstance' => $category->id]),
            (int) $DB->get_field('grade_categories', 'hidden', ['id' => $category->id]),
        ];
        $this->assertSame([1, 1, 1], $hidden());
        $result = $this->save($assign, 'visible', 'hide');
        $this->undo($result->snapshotid);
        $this->assertSame([1, 1, 1], $hidden());
        // Shown on purpose: as in Moodle the grades of this activity become visible, but not the category.
        $this->save($assign, 'visible', 'hide');
        $this->save($assign, 'visible', 'show');
        $this->assertSame([0, 1, 1], $hidden());
    }

    /**
     * Maximum grade of a quiz: with its feedback, the gradebook, and without showing hidden grades.
     */
    public function test_quiz_grade(): void {
        global $DB;
        $quiz = $this->module('quiz', ['grade' => 10]);
        $DB->delete_records('quiz_feedback', ['quizid' => $quiz->id]);
        $DB->insert_record('quiz_feedback', ['quizid' => $quiz->id, 'feedbacktext' => 'Good', 'feedbacktextformat' => 1,
            'mingrade' => 5, 'maxgrade' => 11]);
        $where = ['itemmodule' => 'quiz', 'iteminstance' => $quiz->id];
        $DB->set_field('grade_items', 'hidden', 1, $where);
        $result = $this->save($quiz, 'maxgrade', '20');
        $this->assertEquals(20, $DB->get_field('quiz', 'grade', ['id' => $quiz->id]));
        $this->assertEquals(20, $DB->get_field('grade_items', 'grademax', $where));
        $this->assertEquals(1, $DB->get_field('grade_items', 'hidden', $where));
        $this->assertEquals(10, $DB->get_field('quiz_feedback', 'mingrade', ['quizid' => $quiz->id]));
        $this->undo($result->snapshotid);
        $this->assertEquals(10, $DB->get_field('grade_items', 'grademax', $where));
        $this->assertEquals(5, $DB->get_field('quiz_feedback', 'mingrade', ['quizid' => $quiz->id]));
    }

    /**
     * Weights of categories.
     */
    public function test_weights(): void {
        global $DB;
        $ids = [];
        foreach (['Homework', 'Exams'] as $name) {
            $category = $this->getDataGenerator()->create_grade_category(['courseid' => $this->course->id, 'fullname' => $name]);
            $ids[$name] = (int) $DB->get_field('grade_items', 'id', ['itemtype' => 'category', 'iteminstance' => $category->id]);
        }
        $edit = fn($name, $value) => ['target' => 'weight', 'id' => $ids[$name], 'field' => 'weight',
            'value' => $value, 'old' => null];
        $matrix = new matrix($this->course);
        $this->assertCount(2, $matrix->categories());
        [, $problems] = $matrix->to_changes([$edit('Homework', '70'), $edit('Exams', '40')]);
        $this->assertSame('over100', $problems[0]['reason']);
        $this->assertSame('badvalue', $matrix->to_changes([$edit('Homework', '-1')])[1][0]['reason']);
        [$changes] = $matrix->to_changes([$edit('Homework', '40'), $edit('Exams', '60')]);
        $result = (new applier($this->course->id, 2))->apply($changes, snapshot::MATRIX);
        $this->assertEqualsWithDelta(0.4, $DB->get_field('grade_items', 'aggregationcoef2', ['id' => $ids['Homework']]), 0.0001);
        $this->assertEquals(1, $DB->get_field('grade_items', 'weightoverride', ['id' => $ids['Exams']]));
        $this->undo($result->snapshotid);
        $this->assertEquals(0, $DB->get_field('grade_items', 'weightoverride', ['id' => $ids['Exams']]));
    }
}
