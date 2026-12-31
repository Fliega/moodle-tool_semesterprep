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

namespace tool_semesterprep\local\audit;

use stdClass;

/**
 * Finds mentions of a term, month or academic year before the one of the course.
 *
 * A number like 2019 alone says nothing: it can be the year of a book. So a year counts only next to the name of a
 * term or a month, in a date, or as an academic year such as 2024/25.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class term_scanner {
    /** @var int most mentions reported for one text */
    private const MAX_FOUND = 10;

    /** @var int first year of the course */
    private readonly int $year;

    /** @var string pattern for names of terms and months */
    private readonly string $words;

    /**
     * Constructor.
     *
     * @param stdClass $course course record
     */
    public function __construct(stdClass $course) {
        $zone = \core_date::get_server_timezone_object();
        $start = (int) $course->startdate ?: time();
        $this->year = (int) (new \DateTimeImmutable('@' . $start))->setTimezone($zone)->format('Y');
        $words = explode(',', get_string('termwords', 'tool_semesterprep') . ',' . get_config('tool_semesterprep', 'termwords'));
        $words = array_filter(array_map('trim', $words), fn($word) => $word !== '');
        $this->words = implode('|', array_map(fn($word) => preg_quote($word, '/'), array_unique($words)));
    }

    /**
     * Text of an HTML fragment.
     *
     * @param string $html content
     * @return string
     */
    public static function plain_text(string $html): string {
        // A space for each tag, else "Fall</td><td>2024" would become one word.
        // Without "<" in the brackets, a text of many "<" would be searched to its end from each of them.
        $text = preg_replace('/<[^<>]*>/', ' ', $html) ?? '';
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5)) ?? '');
    }

    /**
     * Mentions of earlier terms.
     *
     * @param string $text plain text
     * @return string[] what was found, each once
     */
    public function find(string $text): array {
        $found = [];
        $patterns = [
            // Fall 2024, Spring semester 2025, September 2024, 12 May 2024, Fall '24.
            '/\b(?:' . $this->words . ')\.?(?: (?:semester|term|quarter|session))?,? '
                . '(?:\d{1,2}(?:st|nd|rd|th)?, )?(?:(20\d\d)|[\'\x{2019}](\d\d))\b/iu',
            // Academic years: 2024/25, 2024-2025.
            '/\b20\d\d ?[\/\x{2013}-] ?(?:(20\d\d)|(\d\d))\b(?![\/.-]\d)/u',
            // Dates: 2024-09-15, 15.09.2024, 9/15/2024.
            '/\b(20\d\d)-(?:0\d|1[0-2])-(?:[0-2]\d|3[01])\b/',
            '/\b\d{1,2}([\/.-])\d{1,2}\1(20\d\d)\b/',
        ];
        foreach ($patterns as $number => $pattern) {
            if (!preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($matches as $match) {
                $year = $number === 3 ? (int) $match[2] : $this->read_year($match);
                if ($number === 1 && !$this->is_academic_year($match[0])) {
                    continue;
                }
                if ($year < $this->year && count($found) < self::MAX_FOUND) {
                    $found[$match[0]] = $match[0];
                }
            }
        }
        return array_values($found);
    }

    /**
     * Year from the groups of a pattern: four digits, or two.
     *
     * @param string[] $match groups
     * @return int
     */
    private function read_year(array $match): int {
        return ($match[1] ?? '') !== '' ? (int) $match[1] : 2000 + (int) ($match[2] ?? 0);
    }

    /**
     * An academic year has two years in a row. Pages 2010-15 or a span like 2001-2020 are something else.
     *
     * @param string $text for example "2024/25"
     * @return bool
     */
    private function is_academic_year(string $text): bool {
        preg_match('/^(20\d\d)\D+(\d+)$/u', $text, $part);
        return (int) substr($part[2], -2) === ((int) substr($part[1], -2) + 1) % 100;
    }
}
