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

use tool_semesterprep\local\export;
use tool_semesterprep\local\portfolio;
use tool_semesterprep\local\support;

/**
 * List of courses and exports.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\portfolio
 * @covers     \tool_semesterprep\local\export
 * @covers     \tool_semesterprep\local\support
 * @covers     \tool_semesterprep\local\access
 */
final class portfolio_test extends \advanced_testcase {
    /**
     * Short names in the list.
     *
     * @param int $category category
     * @param string $filter filter
     * @param string $search words
     * @return string[]
     */
    private function names(int $category, string $filter = 'all', string $search = ''): array {
        $portfolio = new portfolio($category, $filter, $search);
        $names = array_values(array_column($portfolio->courses(0, 100), 'shortname'));
        $this->assertSame(count($names), $portfolio->count());
        sort($names);
        return $names;
    }

    /**
     * Filters, search and rights.
     */
    public function test_list(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $top = $generator->create_category();
        $sub = $generator->create_category(['parent' => $top->id]);
        $other = $generator->create_category();
        $create = fn($name, $category, $data = []) => $generator->create_course($data + ['shortname' => $name,
            'fullname' => "Course $name 100%", 'category' => $category->id, 'startdate' => time() + WEEKSECS]);
        $one = $create('one', $top);
        $two = $create('two', $sub, ['visible' => 0]);
        $create('three', $sub, ['startdate' => time() - WEEKSECS]);
        $create('four', $other);
        foreach ([[$one, 40], [$two, 90]] as [$course, $score]) {
            $DB->insert_record('tool_semesterprep_audits', ['courseid' => $course->id, 'profileid' => 1, 'userid' => 2,
                'state' => 1,
                'score' => $score, 'minscore' => 80, 'results' => '[]', 'timecreated' => time(), 'timemodified' => time()]);
        }
        $this->setAdminUser();
        $this->assertSame(['four', 'one', 'three', 'two'], $this->names(0));
        $this->assertSame(['one', 'three', 'two'], $this->names($top->id));
        $this->assertSame(['one', 'two'], $this->names($top->id, 'upcoming'));
        $this->assertSame(['one'], $this->names(0, 'notready'));
        $this->assertSame(['four', 'three'], $this->names(0, 'unchecked'));
        $this->assertSame(['one'], $this->names(0, 'all', 'ONE 100%'));
        $this->assertSame([], $this->names(0, 'all', '1_0'));

        // Somebody who looks after one category only, but not after everything in it.
        $user = $generator->create_user();
        $manager = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($manager, $user->id, \context_coursecat::instance($top->id));
        $this->setUser($user);
        $this->assertSame(['one', 'three', 'two'], $this->names(0));
        assign_capability('moodle/course:viewhiddencourses', CAP_PROHIBIT, $manager, \context_coursecat::instance($sub->id));
        accesslib_clear_all_caches_for_unit_testing();
        \cache_helper::purge_by_event('changesincoursecat');
        $this->setUser($user);
        $this->assertSame(['one', 'three'], $this->names(0));
        assign_capability('tool/semesterprep:audit', CAP_PROHIBIT, $manager, \context_coursecat::instance($sub->id));
        accesslib_clear_all_caches_for_unit_testing();
        \cache_helper::purge_by_event('changesincoursecat');
        $this->setUser($user);
        $this->assertSame(['one'], $this->names($top->id));
    }

    /**
     * Checks of many courses go to the background.
     */
    public function test_schedule(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $courses = [$this->getDataGenerator()->create_course(), $this->getDataGenerator()->create_course()];
        $this->assertSame([1, 0], (new portfolio(0, 'all', ''))->schedule([$courses[0]->id, 999999], 2));
        $this->assertTrue((new portfolio(0, 'all', ''))->courses(0, 10)[$courses[0]->id]->waiting);
        ob_start();
        $this->runAdhocTasks('\tool_semesterprep\task\async_link_audit_task');
        ob_end_clean();
        $this->assertSame(1, $DB->count_records('tool_semesterprep_audits', ['state' => 1]));
    }

    /**
     * Names that look like a formula do not run in a spreadsheet.
     */
    public function test_export(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertSame("'=1+1", export::cell('=1+1'));
        $this->assertSame("'@SUM(A1)", export::cell('@SUM(A1)'));
        $this->assertSame('-5.5', export::cell('-5.5'));
        $this->assertSame('A & B', export::cell('A & B'));
        $course = $this->getDataGenerator()->create_course(['shortname' => '+one', 'startdate' => 0]);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => '=cmd()',
            'content' => '<img src="x">']);
        $rows = iterator_to_array(export::courses(new portfolio(0, 'all', '')), false);
        $this->assertSame("'+one", $rows[0][0]);
        $profile = $this->getDataGenerator()->get_plugin_generator('tool_semesterprep')->create_profile(['rules' => 'imagealt']);
        $rows = export::findings(local\audit\auditor::run($course, $profile, 2));
        $this->assertCount(1, $rows);
        $this->assertSame("'=cmd()", $rows[0][4]);
    }

    /**
     * Links of the support page name the form and the versions, and nothing about the site.
     */
    public function test_support(): void {
        global $CFG;
        $this->resetAfterTest();
        $note = support::note('general');
        $this->assertStringStartsWith(support::PROJECT . '/issues/new?template=feature_request.yml&plugin=', $note['url']);
        $this->assertStringContainsString("&moodle=$CFG->branch", $note['url']);
        $this->assertStringNotContainsString($CFG->wwwroot, implode(' ', support::page()));
        $this->assertStringContainsString('custom_integration.yml', support::note('export')['url']);
        set_config('supportnotes', 0, 'tool_semesterprep');
        $this->assertNull(support::note('general'));
    }
}
