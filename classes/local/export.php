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

namespace tool_semesterprep\local;

use stdClass;
use tool_semesterprep\local\audit\auditor;
use tool_semesterprep\local\audit\finding;
use tool_semesterprep\local\audit\rule_registry;

/**
 * Downloads in the formats Moodle offers: CSV, Excel, OpenDocument and others.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export {
    /** @var int rows read at once */
    private const PORTION = 500;

    /**
     * Makes a text safe for spreadsheets, which run cells that start with one of these signs as a formula.
     *
     * @param mixed $value value of a cell
     * @return string
     */
    public static function cell($value): string {
        $value = (string) $value;
        return preg_match('/^[=+\-@\t\r]/', $value) && !is_numeric($value) ? "'" . $value : $value;
    }

    /**
     * Sends the findings of one audit.
     *
     * @param stdClass $audit row of the audit
     * @param string $format data format
     */
    public static function download_course(stdClass $audit, string $format): void {
        $columns = [];
        foreach (['area', 'rule', 'status', 'weight', 'place', 'finding', 'address'] as $column) {
            $columns[$column] = get_string('export_' . $column, 'tool_semesterprep');
        }
        self::send('audit-' . $audit->courseid, $format, $columns, self::findings($audit));
    }

    /**
     * Rows for the findings: one for each finding, and one for each rule without any.
     *
     * @param stdClass $audit row of the audit
     * @return array[]
     */
    public static function findings(stdClass $audit): array {
        $rules = rule_registry::all();
        $rows = [];
        foreach (auditor::results($audit) as $result) {
            $start = [
                get_string('area_' . $result['area'], 'tool_semesterprep'),
                isset($rules[$result['key']]) ? $rules[$result['key']]->get_name() : $result['key'],
                get_string('status_' . $result['status'], 'tool_semesterprep'),
                $result['weight'],
            ];
            foreach ($result['findings'] ?: [null] as $data) {
                $found = $data ? finding::describe($data) : ['place' => '', 'text' => '', 'url' => ''];
                $rows[] = array_map([self::class, 'cell'], [...$start, $found['place'], $found['text'], $found['url']]);
            }
        }
        return $rows;
    }

    /**
     * Sends the list of courses.
     *
     * @param portfolio $portfolio list
     * @param string $format data format
     */
    public static function download_courses(portfolio $portfolio, string $format): void {
        $columns = [
            'shortname' => get_string('shortnamecourse'),
            'fullname' => get_string('fullnamecourse'),
            'category' => get_string('category'),
            'startdate' => get_string('startdate'),
            'score' => get_string('score', 'tool_semesterprep'),
            'minscore' => get_string('minpassscore', 'tool_semesterprep'),
            'checked' => get_string('lastcheck', 'tool_semesterprep'),
        ];
        self::send('courses', $format, $columns, self::courses($portfolio));
    }

    /**
     * Rows for the courses, read in portions.
     *
     * @param portfolio $portfolio list
     * @return \Generator
     */
    public static function courses(portfolio $portfolio): \Generator {
        $date = get_string('strftimedate', 'langconfig');
        for ($from = 0; $rows = $portfolio->courses($from, self::PORTION); $from += self::PORTION) {
            foreach ($rows as $row) {
                yield array_map([self::class, 'cell'], [
                    $row->shortname,
                    $row->fullname,
                    $row->categoryname,
                    $row->startdate ? userdate($row->startdate, $date) : '',
                    $row->score === null ? '' : round((float) $row->score, 1),
                    $row->minscore ?? '',
                    $row->checked ? userdate($row->checked, $date) : '',
                ]);
            }
        }
    }

    /**
     * Sends a file.
     *
     * @param string $name name without ending
     * @param string $format data format
     * @param string[] $columns titles
     * @param iterable $rows rows
     */
    private static function send(string $name, string $format, array $columns, iterable $rows): void {
        $enabled = \core\plugininfo\dataformat::get_enabled_plugins();
        if (!isset($enabled[$format])) {
            throw new \moodle_exception('invalidparameter', 'debug');
        }
        \core\session\manager::write_close();
        \core\dataformat::download_data('semesterprep-' . $name, $format, $columns, $rows, [self::class, 'escape']);
    }

    /**
     * Makes a row safe for its format.
     *
     * HTML and PDF print each cell as HTML. A heading with the text of an image tag would become an image, and the server
     * would load it while it writes the PDF.
     *
     * @param array $row cells
     * @param bool $ishtml the format understands HTML
     * @return array
     */
    public static function escape(array $row, bool $ishtml): array {
        return $ishtml ? array_map(fn($cell) => s((string) $cell), $row) : $row;
    }
}
