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

use tool_semesterprep\local\audit\profile;
use tool_semesterprep\local\audit\rule_registry;

/**
 * Audit profiles.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\audit\profile
 * @covers     \tool_semesterprep\local\audit\rule_registry
 * @covers     \tool_semesterprep\local\observer
 */
final class profile_test extends \advanced_testcase {
    /**
     * The installation brings three profiles that use only existing rules.
     */
    public function test_presets(): void {
        global $DB;
        $profiles = $DB->get_records('tool_semesterprep_profiles');
        $this->assertCount(3, $profiles);
        foreach ($profiles as $profile) {
            $this->assertEqualsCanonicalizing(array_keys(rule_registry::all()), array_keys(profile::rules($profile)));
        }
        $this->assertSame(1, $DB->count_records('tool_semesterprep_profiles', ['isdefault' => 1]));
    }

    /**
     * The default of the nearest category counts, and profiles of other categories are not offered.
     */
    public function test_nearest_default(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $top = $generator->create_category();
        $sub = $generator->create_category(['parent' => $top->id]);
        $other = $generator->create_category();
        $course = $generator->create_course(['category' => $sub->id]);
        $plugin = $generator->get_plugin_generator('tool_semesterprep');
        $this->assertSame(0, (int) profile::assigned($course)->categoryid);
        $near = $plugin->create_profile(['categoryid' => $top->id, 'isdefault' => 1, 'name' => 'Top']);
        $foreign = $plugin->create_profile(['categoryid' => $other->id, 'isdefault' => 1, 'name' => 'Other']);
        $this->assertEquals($near->id, profile::assigned($course)->id);
        $this->assertArrayNotHasKey($foreign->id, profile::for_course($course));
        // A second default of the same category replaces the first one.
        $second = $plugin->create_profile(['categoryid' => $top->id, 'isdefault' => 1, 'name' => 'Second']);
        $this->assertEquals($second->id, profile::assigned($course)->id);
        $this->assertEquals(0, profile::get($near->id)->isdefault);
    }

    /**
     * Values outside of the limits are brought inside.
     */
    public function test_limits(): void {
        $this->resetAfterTest();
        $id = profile::save((object) ['name' => str_repeat('x', 300), 'description' => '', 'categoryid' => 0,
            'minpassscore' => 500, 'isdefault' => 0], ['imagealt' => ['enabled' => 1, 'weight' => -5, 'tolerance' => -1]]);
        $profile = profile::get($id);
        $this->assertEquals(100, $profile->minpassscore);
        $this->assertSame(255, strlen($profile->name));
        $this->assertSame(1, profile::rules($profile)['imagealt']['weight']);
    }

    /**
     * Deleting a course deletes its results. Profiles of a deleted category are kept, but are no default any more.
     */
    public function test_deleting(): void {
        global $DB;
        // The observers wait for the end of all transactions, also of that around a test.
        $this->preventResetByRollback();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $category = $generator->create_category();
        $course = $generator->create_course();
        $profile = $generator->get_plugin_generator('tool_semesterprep')
            ->create_profile(['categoryid' => $category->id, 'isdefault' => 1]);
        local\audit\auditor::run($course, $profile, 2);
        $this->assertSame(1, $DB->count_records('tool_semesterprep_audits'));
        delete_course($course, false);
        $this->assertSame(0, $DB->count_records('tool_semesterprep_audits'));
        $category->delete_full(false);
        $profile = profile::get($profile->id);
        $this->assertSame([0, 0], [(int) $profile->categoryid, (int) $profile->isdefault]);
    }
}
