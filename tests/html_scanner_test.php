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

use tool_semesterprep\local\audit\colour;
use tool_semesterprep\local\audit\finding;
use tool_semesterprep\local\audit\html_scanner;
use tool_semesterprep\local\audit\term_scanner;

/**
 * Faults found in HTML.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_semesterprep\local\audit\finding
 * @covers     \tool_semesterprep\local\audit\term_scanner
 * @covers     \tool_semesterprep\local\audit\html_scanner
 * @covers     \tool_semesterprep\local\audit\colour
 */
final class html_scanner_test extends \advanced_testcase {
    /**
     * Each fault, and what looks similar but is none.
     *
     * @return array[]
     */
    public static function faults(): array {
        return [
            'image without alt' => ['<img src="a/map%20one.png">', 'imagealt', 1],
            'decorative image' => ['<img src="a.png" alt="">', 'imagealt', 0],
            'image for screen readers hidden' => ['<img src="a.png" role="presentation">', 'imagealt', 0],
            'skipped level' => ['<h3>A</h3><h5>B</h5>', 'headingorder', 1],
            'one level down, two up' => ['<h3>A</h3><h4>B</h4><h5>C</h5><h3>D</h3>', 'headingorder', 0],
            'link without text' => ['<a href="https://example.org/"> &nbsp; </a>', 'emptylinks', 1],
            'link with an image' => ['<a href="https://example.org/"><img src="a.png" alt="Home"></a>', 'emptylinks', 0],
            'link with a label' => ['<a href="https://example.org/" aria-label="Home"></a>', 'emptylinks', 0],
            'anchor' => ['<a id="top"></a>', 'emptylinks', 0],
            'vague' => ['<a href="https://example.org/">Click here!</a>', 'linktext', 1],
            'clear' => ['<a href="https://example.org/">Click here for the timetable</a>', 'linktext', 0],
            'light grey on white' => ['<p style="color:#bbb;background:#fff">Text</p>', 'contrast', 1],
            'black on white' => ['<p style="color:black;background-color:rgb(255, 255, 255)">Text</p>', 'contrast', 0],
            'large text needs less' => ['<p style="color:#888;background:#fff;font-size:24pt">Text</p>', 'contrast', 0],
            'background from the parent' => ['<div style="background:#000"><b style="color:#222">Text</b></div>', 'contrast', 1],
            'light grey on the page itself' => ['<p style="color:#bbb">Text</p>', 'contrast', 1],
            'unknown colour' => ['<p style="color:var(--grey)">Text</p>', 'contrast', 0],
            'image behind the text' => ['<p style="color:#bbb;background-image:url(a.png)">Text</p>', 'contrast', 0],
        ];
    }

    /**
     * Finds each fault and only real ones.
     *
     * @dataProvider faults
     * @param string $html content
     * @param string $fault kind of fault
     * @param int $number expected findings
     */
    public function test_faults(string $html, string $fault, int $number): void {
        $result = (new html_scanner())->scan($html);
        $this->assertCount($number, $result['faults'][$fault]);
    }

    /**
     * Collects addresses once, without scripts and mail.
     */
    public function test_links(): void {
        $html = '<a href="https://example.org/a">A</a><a href="https://example.org/a">B</a>'
            . '<iframe src="https://example.org/video"></iframe><img src="@@PLUGINFILE@@/x.png" alt="x">';
        $links = (new html_scanner())->scan($html)['links'];
        $this->assertEqualsCanonicalizing(['https://example.org/a', 'https://example.org/video', '@@PLUGINFILE@@/x.png'], $links);
    }

    /**
     * Broken HTML, other scripts and empty texts are no problem.
     */
    public function test_strange_content(): void {
        $scanner = new html_scanner();
        $this->assertSame([], $scanner->scan('')['links']);
        $result = $scanner->scan('<p><a href="https://example.org/">详情链接<b>x</p></div>');
        $this->assertSame(['https://example.org/'], $result['links']);
        $result = $scanner->scan('<h2>Über <i>Äpfel</h2><h5>Öl</h5>');
        $this->assertSame('Öl', $result['faults']['headingorder'][0]['text']);
    }

    /**
     * An administrator can add words of other languages.
     */
    public function test_own_vague_words(): void {
        $this->resetAfterTest();
        set_config('vaguelinks', 'hier klicken, mehr', 'tool_semesterprep');
        $faults = (new html_scanner())->scan('<a href="https://example.org/">Hier klicken</a>')['faults'];
        $this->assertCount(1, $faults['linktext']);
    }

    /**
     * Colours are read in all usual forms.
     */
    public function test_colours(): void {
        $this->assertSame([255, 0, 0], colour::parse('#f00'));
        $this->assertSame([255, 0, 0], colour::parse('rgb(255, 0, 0)'));
        $this->assertSame([255, 0, 0], colour::parse('red'));
        $this->assertNull(colour::parse('rgba(255, 0, 0, 0.5)'));
        $this->assertNull(colour::parse('var(--x)'));
        $this->assertEqualsWithDelta(21, colour::contrast([0, 0, 0], [255, 255, 255]), 0.01);
    }

    /**
     * Content made to be slow is scanned in a moment, and long texts are not stored.
     */
    public function test_hostile_content(): void {
        $scanner = new html_scanner();
        $texts = [
            str_repeat('<', 300000),
            '<a href="https://example.org/">x' . str_repeat('.', 300000) . 'x</a>',
            str_repeat('<h1>', 2) . str_repeat('<h5>' . str_repeat('a', 50) . '</h5>', 5000),
            str_repeat('<p><a href="#">here</a></p>', 20000),
        ];
        $start = microtime(true);
        foreach ($texts as $text) {
            $scanner->scan($text);
            term_scanner::plain_text($text);
        }
        $this->assertLessThan(10, microtime(true) - $start);
        $finding = new finding('test', str_repeat('<', 5000), ['text' => '<' . str_repeat('ä', 5000)]);
        $this->assertLessThan(3000, strlen(json_encode($finding->pack())));
        $result = $scanner->scan('<h1>a</h1><h4>' . str_repeat('b', 100000) . '</h4>');
        $this->assertLessThanOrEqual(2000, strlen($result['faults']['headingorder'][0]['text']));
    }
}
