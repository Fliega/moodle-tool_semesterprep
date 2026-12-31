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
use tool_semesterprep\local\audit\course_content;
use tool_semesterprep\local\audit\link_checker;
use tool_semesterprep\local\audit\link_client;

/**
 * Checking addresses.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\audit\link_checker
 * @covers     \tool_semesterprep\local\audit\link_client
 * @covers     \tool_semesterprep\task\async_link_audit_task
 */
final class link_checker_test extends \advanced_testcase {
    /**
     * Replaces the network by fixed answers.
     *
     * @param array $answers address => status, or [status, location], or [0, '', cURL error]
     * @return link_client with the list of requests in "asked"
     */
    private function fake_client(array $answers): link_client {
        $client = new class ($answers) extends link_client {
            /** @var string[] requests that were sent */
            public array $asked = [];

            /**
             * Constructor.
             *
             * @param array $answers answers by address
             */
            public function __construct(
                /** @var array answers by address */
                private readonly array $answers,
            ) {
            }

            #[\Override]
            public function is_blocked(string $url): bool {
                return str_contains($url, '127.0.0.1');
            }

            #[\Override]
            public function request(string $url, bool $head): array {
                $this->asked[] = ($head ? 'HEAD ' : 'GET ') . $url;
                $answer = (array) ($this->answers[$url] ?? 200);
                return ['code' => $answer[0], 'location' => $answer[1] ?? '', 'error' => $answer[2] ?? 0];
            }
        };
        \core\di::set(link_client::class, $client);
        return $client;
    }

    /**
     * Course with one page.
     *
     * @param string $html content of the page
     * @return \stdClass course
     */
    private function course_with(string $html): \stdClass {
        set_config('linkdelay', 0, 'tool_semesterprep');
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'content' => $html]);
        return $course;
    }

    /**
     * Answers of a server and what they mean.
     *
     * @return array[]
     */
    public static function answers(): array {
        $url = 'https://example.org/a';
        $new = 'https://example.org/b';
        return [
            'works' => [[$url => 200], 'ok'],
            'not found' => [[$url => 404], 'notfound'],
            'gone' => [[$url => 410], 'notfound'],
            'server fault' => [[$url => 503], 'server'],
            'login' => [[$url => 403], 'restricted'],
            'no answer' => [[$url => [0, '', 28]], 'unreachable'],
            'unknown host' => [[$url => [0, '', 6]], 'unreachable'],
            'bad certificate' => [[$url => [0, '', 60]], 'ssl'],
            'moved for good' => [[$url => [301, $new], $new => 200], 'moved'],
            'moved to a missing page' => [[$url => [301, $new], $new => 404], 'notfound'],
            'moved for now' => [[$url => [302, $new], $new => 200], 'ok'],
            'in circles' => [[$url => [302, $url]], 'unreachable'],
            'into the own network' => [[$url => [302, 'http://127.0.0.1/admin']], 'blocked'],
            'to another protocol' => [[$url => [302, 'file:///etc/passwd']], 'restricted'],
        ];
    }

    /**
     * Judges answers.
     *
     * @dataProvider answers
     * @param array $answers answers of the server
     * @param string $expected state
     */
    public function test_answers(array $answers, string $expected): void {
        $this->resetAfterTest();
        $this->fake_client($answers);
        $course = $this->course_with('');
        $checker = new link_checker(new course_content($course));
        $this->assertSame($expected, $checker->ask('https://example.org/a')[0]);
    }

    /**
     * Servers that do not know HEAD are asked again with GET.
     */
    public function test_head_is_not_enough(): void {
        $this->resetAfterTest();
        $client = $this->fake_client(['https://example.org/a' => 405]);
        (new link_checker(new course_content($this->course_with(''))))->ask('https://example.org/a');
        $this->assertSame(['HEAD https://example.org/a', 'GET https://example.org/a'], $client->asked);
    }

    /**
     * Files and pages of this site are checked without a request.
     */
    public function test_own_addresses(): void {
        global $CFG;
        $this->resetAfterTest();
        $client = $this->fake_client([]);
        $other = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_module('page', ['course' => $other->id]);
        $course = $this->course_with("<a href='$CFG->wwwroot/mod/page/view.php?id=$foreign->cmid'>A</a>"
            . "<a href='$CFG->wwwroot/course/view.php?id=99999999'>B</a><a href='$CFG->wwwroot/my/'>C</a>"
            . '<img src="@@PLUGINFILE@@/lost%20one.png" alt="x"><a href="mailto:a@example.org">D</a><a href="#top">E</a>');
        $states = array_column((new link_checker(new course_content($course)))->check_known(), 'state', 'url');
        $this->assertSame('othercourse', $states["$CFG->wwwroot/mod/page/view.php?id=$foreign->cmid"]);
        $this->assertSame('gone', $states["$CFG->wwwroot/course/view.php?id=99999999"]);
        $this->assertSame('ok', $states["$CFG->wwwroot/my/"]);
        $this->assertSame('filemissing', $states['lost one.png']);
        $this->assertCount(4, $states);
        $this->assertSame([], $client->asked);
    }

    /**
     * An audit leaves addresses to the background, which finishes it. Results are used again by the next audit.
     */
    public function test_background(): void {
        global $DB;
        $this->resetAfterTest();
        $client = $this->fake_client(['https://example.org/a' => 404]);
        $course = $this->course_with('<a href="https://example.org/a">Plan</a><a href="https://example.org/b#x">Book</a>');
        $profile = $this->getDataGenerator()->get_plugin_generator('tool_semesterprep')->create_profile(['rules' => 'brokenlinks']);
        $audit = auditor::run($course, $profile, 2);
        $this->assertNull($audit->score);
        $this->assertTrue(auditor::is_running($audit));
        $this->assertSame([], $client->asked);
        ob_start();
        $this->runAdhocTasks('\tool_semesterprep\task\async_link_audit_task');
        ob_end_clean();
        $audit = auditor::latest($course->id);
        $this->assertEquals(auditor::DONE, $audit->state);
        $this->assertEquals(0, $audit->score);
        $this->assertCount(3, $client->asked);
        $again = auditor::run($course, $profile, 2);
        $this->assertEquals(auditor::DONE, $again->state);
        $this->assertCount(3, $client->asked);
        // Old results are asked again.
        $DB->set_field('tool_semesterprep_links', 'timechecked', time() - 30 * DAYSECS);
        $this->assertEquals(auditor::WAITING, auditor::run($course, $profile, 2)->state);
    }

    /**
     * "Ask again" forgets faults, but not those of the last minutes.
     */
    public function test_ask_again(): void {
        global $DB;
        $this->resetAfterTest();
        $this->fake_client(['https://example.org/a' => 404]);
        $course = $this->course_with('<a href="https://example.org/a">Plan</a>');
        $checker = new link_checker(new course_content($course));
        $this->assertSame(0, $checker->check_waiting(10));
        $checker->forget_faults();
        $this->assertSame(1, $DB->count_records('tool_semesterprep_links'));
        $DB->set_field('tool_semesterprep_links', 'timechecked', time() - HOURSECS);
        $checker->forget_faults();
        $this->assertSame(0, $DB->count_records('tool_semesterprep_links'));
    }

    /**
     * The real client refuses addresses of the own network.
     */
    public function test_real_client_is_protected(): void {
        $this->resetAfterTest();
        // The value of a new site. The test site starts without any.
        set_config('curlsecurityblockedhosts', implode("\n", ['127.0.0.0/8', '192.168.0.0/16', 'localhost', '169.254.169.254']));
        $client = new link_client();
        $this->assertTrue($client->is_blocked('http://127.0.0.1/'));
        $this->assertTrue($client->is_blocked('http://169.254.169.254/latest/meta-data'));
    }

    /**
     * A redirect to an address that is no valid text is stored all the same, so that the check can end.
     */
    public function test_strange_target(): void {
        global $DB;
        $this->resetAfterTest();
        $this->fake_client([
            'https://example.org/a' => [301, "https://example.org/\xff\xfe"],
            "https://example.org/\xff\xfe" => [200, ''],
        ]);
        $checker = new link_checker(new course_content($this->course_with('<a href="https://example.org/a">Report</a>')));
        $checker->check_waiting(10);
        $this->assertSame(1, $DB->count_records('tool_semesterprep_links', ['state' => 'moved']));
    }
}
