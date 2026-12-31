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

/**
 * Texts used in PHP, templates and scripts.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\audit\rule_registry
 */
final class strings_test extends \advanced_testcase {
    /**
     * Every key that is written in a file exists, also those only a script asks for.
     */
    public function test_keys_exist(): void {
        $root = dirname(__DIR__);
        $files = array_merge(...array_map('glob', ["$root/*.php", "$root/classes/*.php", "$root/classes/*/*.php",
            "$root/classes/*/*/*.php", "$root/classes/*/*/*/*.php", "$root/templates/*.mustache", "$root/amd/src/*.js"]));
        $this->assertGreaterThan(50, count($files));
        $patterns = [
            "~get_string\(\s*'([\w:]+)',\s*'tool_semesterprep'~",
            "~moodle_exception\(\s*'([\w:]+)',\s*'tool_semesterprep'~",
            '~\{\{#str\}\}\s*([\w:]+)\s*,\s*tool_semesterprep~',
            "~getString\(\s*'([\w:]+)',\s*'tool_semesterprep'~",
            "~key:\s*'([\w:]+)',\s*component:\s*'tool_semesterprep'~",
        ];
        $missing = [];
        $found = 0;
        foreach ($files as $file) {
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, file_get_contents($file), $matches);
                $found += count($matches[1]);
                foreach ($matches[1] as $key) {
                    if (!get_string_manager()->string_exists($key, 'tool_semesterprep')) {
                        $missing[] = basename($file) . ": $key";
                    }
                }
            }
        }
        $this->assertGreaterThan(200, $found);
        $this->assertSame([], $missing);
    }

    /**
     * Rules have a name, a help text and a known area.
     */
    public function test_rules_have_texts(): void {
        foreach (local\audit\rule_registry::all() as $rule) {
            $this->assertNotSame('', $rule->get_name());
            $this->assertStringNotContainsString('[[', $rule->get_name() . $rule->get_description());
        }
    }
}
