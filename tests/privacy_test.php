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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_semesterprep\privacy\provider;

/**
 * Privacy.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\privacy\provider
 */
final class privacy_test extends \advanced_testcase {
    /** @var \stdClass person whose data is asked for */
    private \stdClass $user;

    /** @var \context_course[] two courses */
    private array $contexts = [];

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        foreach ([0, 1] as $i) {
            $course = $this->getDataGenerator()->create_course();
            $this->contexts[$i] = \context_course::instance($course->id);
            foreach ([$this->user, $other] as $user) {
                $base = ['courseid' => $course->id, 'userid' => $user->id, 'timecreated' => time()];
                $DB->insert_record('tool_semesterprep_audits', $base + ['profileid' => 1, 'state' => 1, 'score' => 50,
                    'minscore' => 80, 'results' => '[]', 'timemodified' => time()]);
                $DB->insert_record('tool_semesterprep_snapshots', $base + ['actiontype' => 'dates', 'changecount' => 3,
                    'payloadjson' => 'x', 'restored' => 0]);
                $DB->insert_record('tool_semesterprep_nudges', $base + ['stage' => 7, 'startdate' => time(), 'score' => 50]);
            }
        }
    }

    /**
     * Rows of a person.
     *
     * @param int $userid person
     * @return int[] audits, snapshots and reminders
     */
    private function rows(int $userid): array {
        global $DB;
        return array_map(
            fn($table) => $DB->count_records("tool_semesterprep_$table", ['userid' => $userid]),
            ['audits', 'snapshots', 'nudges']
        );
    }

    /**
     * Every column with a person is described, and all texts exist.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('tool_semesterprep'))->get_collection();
        $this->assertCount(5, $items);
        foreach ($items as $item) {
            foreach ([$item->get_summary(), ...array_values((array) $item->get_privacy_fields())] as $key) {
                $this->assertTrue(get_string_manager()->string_exists($key, 'tool_semesterprep'), $key);
            }
        }
    }

    /**
     * Finds and exports the data.
     */
    public function test_export(): void {
        $list = provider::get_contexts_for_userid($this->user->id);
        $this->assertEqualsCanonicalizing([$this->contexts[0]->id, $this->contexts[1]->id], $list->get_contextids());
        $users = new userlist($this->contexts[0], 'tool_semesterprep');
        provider::get_users_in_context($users);
        $this->assertCount(2, $users);
        provider::export_user_data(new approved_contextlist($this->user, 'tool_semesterprep', [$this->contexts[0]->id]));
        $data = writer::with_context($this->contexts[0])->get_data([get_string('pluginname', 'tool_semesterprep'),
            get_string('privacy:path:audits', 'tool_semesterprep')]);
        $this->assertCount(1, $data->entries);
        $this->assertFalse(writer::with_context($this->contexts[1])->has_any_data());
    }

    /**
     * Erasing takes the name away, and touches nobody else and no other course.
     */
    public function test_delete(): void {
        global $DB;
        $list = new approved_contextlist($this->user, 'tool_semesterprep', [$this->contexts[0]->id]);
        provider::delete_data_for_user($list);
        $this->assertSame([1, 1, 1], $this->rows($this->user->id));
        $this->assertSame([1, 1, 0], $this->rows(0));
        provider::delete_data_for_users(new approved_userlist($this->contexts[1], 'tool_semesterprep', [$this->user->id]));
        $this->assertSame([0, 0, 0], $this->rows($this->user->id));
        provider::delete_data_for_all_users_in_context($this->contexts[0]);
        $this->assertSame(1, $DB->count_records('tool_semesterprep_nudges'));
        $this->assertSame(4, $DB->count_records('tool_semesterprep_snapshots'));
    }
}
