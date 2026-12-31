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

use tool_semesterprep\local\audit\term_scanner;

/**
 * Mentions of earlier terms.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\audit\term_scanner
 */
final class term_scanner_test extends \advanced_testcase {
    /**
     * Texts and what is an earlier term in a course that starts in January 2027.
     *
     * @return array[]
     */
    public static function texts(): array {
        return [
            ['Plan of Fall 2024', ['Fall 2024']],
            ['Fall semester 2026', ['Fall semester 2026']],
            ['Spring 2027', []],
            ["Winter '25", ["Winter '25"]],
            ['Due 12 March 2026', ['March 2026']],
            ['Academic year 2024/25', ['2024/25']],
            ['Year 2026/27', []],
            ['Pages 2010-15', []],
            ['Published in 2019 by Springer', []],
            ['Hand in by 2025-09-15', ['2025-09-15']],
            ['Hand in by 15.09.2025', ['15.09.2025']],
            ['Call +41 2024 2025', []],
        ];
    }

    /**
     * Finds earlier terms and nothing else.
     *
     * @dataProvider texts
     * @param string $text text
     * @param string[] $expected what is found
     */
    public function test_find(string $text, array $expected): void {
        $scanner = new term_scanner((object) ['startdate' => strtotime('2027-01-11 12:00 UTC')]);
        $this->assertSame($expected, $scanner->find($text));
    }

    /**
     * Words in different cells stay apart, and entities are read.
     */
    public function test_plain_text(): void {
        $this->assertSame('Fall 2024 & more', term_scanner::plain_text('<td>Fall</td><td>2024&nbsp;&amp;<br>more</td>'));
    }

    /**
     * An administrator can add names of terms.
     */
    public function test_own_words(): void {
        $this->resetAfterTest();
        set_config('termwords', 'Herbstsemester', 'tool_semesterprep');
        $scanner = new term_scanner((object) ['startdate' => strtotime('2027-01-11 12:00 UTC')]);
        $this->assertSame(['Herbstsemester 2025'], $scanner->find('Herbstsemester 2025'));
    }
}
