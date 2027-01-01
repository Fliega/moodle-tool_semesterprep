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

use tool_semesterprep\local\audit\auditor;
use tool_semesterprep\local\audit\finding;
use tool_semesterprep\local\audit\profile;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/grade/grading/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Rules of the audit on real courses.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\audit\auditor
 * @covers     \tool_semesterprep\local\audit\course_content
 * @covers     \tool_semesterprep\local\audit\finding
 * @covers     \tool_semesterprep\local\audit\base_rule
 * @covers     \tool_semesterprep\local\audit\rule\activity_dates
 * @covers     \tool_semesterprep\local\audit\rule\broken_links
 * @covers     \tool_semesterprep\local\audit\rule\completion_tracking
 * @covers     \tool_semesterprep\local\audit\rule\contrast
 * @covers     \tool_semesterprep\local\audit\rule\empty_links
 * @covers     \tool_semesterprep\local\audit\rule\empty_sections
 * @covers     \tool_semesterprep\local\audit\rule\heading_order
 * @covers     \tool_semesterprep\local\audit\rule\hidden_with_dates
 * @covers     \tool_semesterprep\local\audit\rule\image_alt
 * @covers     \tool_semesterprep\local\audit\rule\link_text
 * @covers     \tool_semesterprep\local\audit\rule\missing_rubric
 * @covers     \tool_semesterprep\local\audit\rule\orphaned_files
 * @covers     \tool_semesterprep\local\audit\rule\past_year
 */
final class rules_test extends \advanced_testcase {
    /**
     * Audits a course with a single rule.
     *
     * @param \stdClass $course course
     * @param string $rule key of the rule
     * @return array result of the rule
     */
    private function check(\stdClass $course, string $rule): array {
        $profile = $this->getDataGenerator()->get_plugin_generator('tool_semesterprep')->create_profile(['rules' => $rule]);
        $results = auditor::results(auditor::run(get_course($course->id), $profile, 2));
        $this->assertCount(1, $results);
        return $results[0];
    }

    /**
     * Course for the tests.
     *
     * @param array $data further settings
     * @return \stdClass
     */
    private function course(array $data = []): \stdClass {
        $this->resetAfterTest();
        $this->setAdminUser();
        return $this->getDataGenerator()->create_course($data + [
            'startdate' => strtotime('+10 days'), 'enddate' => strtotime('+100 days'), 'numsections' => 2, 'enablecompletion' => 1,
        ], ['createsections' => true]);
    }

    /**
     * Faults in texts are found with their place.
     */
    public function test_text_rules(): void {
        $course = $this->course(['summary' => 'Welcome to Fall 2020', 'summaryformat' => FORMAT_HTML]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'A & B', 'content' =>
            '<h2>A</h2><h4>B</h4><img src="x.png"><a href="/x">here</a><a href="/y"></a>'
                . '<p style="color:#ccc;background:#fff">T</p>']);
        foreach (['imagealt', 'headingorder', 'emptylinks', 'linktext', 'contrast'] as $rule) {
            $result = $this->check($course, $rule);
            $this->assertSame(['fail', 1], [$result['status'], $result['total']], $rule);
            $found = finding::describe($result['findings'][0]);
            $this->assertSame('A & B', $found['place']);
            $this->assertStringContainsString("/course/modedit.php?update=$page->cmid", $found['url']);
            $this->assertStringNotContainsString('{$a', $found['text']);
        }
        $result = $this->check($course, 'pastyear');
        $this->assertStringContainsString('Fall 2020', finding::describe($result['findings'][0])['text']);
    }

    /**
     * Sections: empty ones, and visible ones in which everything is hidden.
     */
    public function test_sections(): void {
        $course = $this->course();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 1, 'visible' => 0]);
        $result = $this->check($course, 'emptysections');
        $this->assertSame(['sectionallhidden', 'sectionempty'], array_column($result['findings'], 0));
        $section = get_fast_modinfo($course)->get_section_info(2);
        \core_courseformat\formatactions::section($course)->update($section, ['visible' => 0]);
        $this->assertSame(1, $this->check($course, 'emptysections')['total']);
    }

    /**
     * Dates outside of the course, and hidden activities with a deadline.
     */
    public function test_dates(): void {
        $course = $this->course();
        $generator = $this->getDataGenerator();
        $generator->create_module('assign', ['course' => $course->id, 'name' => 'Old', 'duedate' => strtotime('-200 days')]);
        $generator->create_module('quiz', ['course' => $course->id, 'name' => 'Late', 'timeclose' => strtotime('+300 days')]);
        $generator->create_module('assign', ['course' => $course->id, 'duedate' => strtotime('+50 days'), 'visible' => 0]);
        $result = $this->check($course, 'activitydates');
        $this->assertEqualsCanonicalizing(['datebefore', 'dateafter'], array_column($result['findings'], 0));
        $this->assertStringContainsString('Due date', finding::describe($result['findings'][0])['text']);
        $this->assertSame(1, $this->check($course, 'hiddenwithdates')['total']);
    }

    /**
     * Completion: switched off for the course, or without conditions.
     */
    public function test_completion(): void {
        $course = $this->course();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $this->assertSame('pass', $this->check($course, 'completiontracking')['status']);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $this->assertSame('nocompletion', $this->check($course, 'completiontracking')['findings'][0][0]);
        $off = $this->course(['enablecompletion' => 0]);
        $this->assertSame('completionoff', $this->check($off, 'completiontracking')['findings'][0][0]);
    }

    /**
     * Assignments need a finished rubric, unless they are not graded.
     */
    public function test_rubric(): void {
        $course = $this->course();
        $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'grade' => 0]);
        $this->assertSame('none', $this->check($course, 'missingrubric')['status']);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $this->assertSame('norubric', $this->check($course, 'missingrubric')['findings'][0][0]);
        $manager = get_grading_manager(\context_module::instance($assign->cmid), 'mod_assign', 'submissions');
        $manager->set_active_method('rubric');
        $this->assertSame('rubricnotready', $this->check($course, 'missingrubric')['findings'][0][0]);
        $this->getDataGenerator()->get_plugin_generator('gradingform_rubric')
            ->get_test_rubric(\context_module::instance($assign->cmid), 'assign', 'submissions');
        $this->assertSame('pass', $this->check($course, 'missingrubric')['status']);
    }

    /**
     * Files that no text uses.
     */
    public function test_orphaned_files(): void {
        $course = $this->course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id,
            'content' => '<img src="@@PLUGINFILE@@/my%20map.png" alt="Map">']);
        foreach (['my map.png', 'old.png'] as $name) {
            get_file_storage()->create_file_from_string(['contextid' => \context_module::instance($page->cmid)->id,
                'component' => 'mod_page', 'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => $name], 'x');
        }
        $result = $this->check($course, 'orphanedfiles');
        $this->assertSame(1, $result['total']);
        $this->assertStringContainsString('old.png', finding::describe($result['findings'][0])['text']);
    }

    /**
     * The score is the weighted share of the passed rules. Rules without anything to check do not count.
     */
    public function test_score(): void {
        $row = fn($status, $weight) => ['status' => $status, 'weight' => $weight];
        $this->assertEquals(75, auditor::score([$row('pass', 3), $row('fail', 1), $row('none', 50)]));
        $this->assertNull(auditor::score([$row('none', 1)]));
    }

    /**
     * A tolerance forgives a number of findings.
     */
    public function test_tolerance(): void {
        $course = $this->course();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id,
            'content' => '<img src="x.png"><img src="y.png">']);
        $rules = ['imagealt' => ['enabled' => 1, 'weight' => 2, 'tolerance' => 2]];
        $id = profile::save(
            (object) ['name' => 'X', 'description' => '', 'categoryid' => 0, 'minpassscore' => 100, 'isdefault' => 0],
            $rules
        );
        $sink = $this->redirectEvents();
        $audit = auditor::run($course, profile::get($id), 2);
        $this->assertEquals(100, $audit->score);
        $this->assertTrue(auditor::is_ready($audit));
        $events = array_filter($sink->get_events(), fn($event) => $event instanceof event\audit_completed);
        $this->assertCount(1, $events);
        $this->assertStringContainsString("course with id '$course->id'", reset($events)->get_description());
    }

    /**
     * Plugins can add rules, and broken ones do not stop the others.
     */
    public function test_rules_of_other_plugins(): void {
        $this->resetAfterTest();
        $rule = new class extends local\audit\base_rule {
            #[\Override]
            public function get_key(): string {
                return 'mine';
            }

            #[\Override]
            public function get_area(): string {
                return 'accreditation';
            }

            #[\Override]
            public function check(local\audit\course_content $content): local\audit\rule_result {
                return new local\audit\rule_result();
            }
        };
        $this->redirectHook(hook\register_rules::class, fn($hook) => $hook->add_rule($rule));
        $this->assertArrayHasKey('mine', local\audit\rule_registry::all());
        $this->assertSame('other', local\audit\rule_registry::area($rule));
    }

    /**
     * Large texts and many findings stay inside of the limits.
     */
    public function test_many_findings(): void {
        $course = $this->course();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id,
            'content' => str_repeat('<img src="' . str_repeat('ä', 300) . '.png">', 500)]);
        $result = $this->check($course, 'imagealt');
        $this->assertSame(500, $result['total']);
        $this->assertCount(200, $result['findings']);
    }

    /**
     * The last day of a course is a whole day, also when the clocks go back on it.
     */
    public function test_last_day_with_a_clock_change(): void {
        $this->setTimezone('Europe/Zurich');
        $moment = fn(string $time): int => strtotime("$time Europe/Zurich");
        $course = $this->course(['startdate' => $moment('2026-09-07 00:00'), 'enddate' => $moment('2026-10-25 00:00')]);
        $assign = fn(string $due) => $this->getDataGenerator()
            ->create_module('assign', ['course' => $course->id, 'duedate' => $moment($due)]);
        $assign('2026-10-25 23:30');
        $this->assertSame(0, $this->check($course, 'activitydates')['total']);
        $assign('2026-10-26 00:00');
        $this->assertSame(1, $this->check($course, 'activitydates')['total']);
    }
}
