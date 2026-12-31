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

namespace tool_semesterprep\local\dates;

/**
 * One date found in a course.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class date_item {
    /**
     * Constructor.
     *
     * @param string $key unique name of the date in this course
     * @param string $group activity, section or course the date belongs to
     * @param string $table table without prefix
     * @param int $id row
     * @param string $field column
     * @param int $time the date
     * @param string $kind date_fields::OPEN, DUE or OTHER
     * @param string[] $text key and component of the text that says what the date means
     * @param int $cmid activity, 0 for none
     * @param int $position position inside of the restrictions, -1 for a column of its own
     */
    public function __construct(
        /** @var string unique name of the date in this course */
        public readonly string $key,
        /** @var string activity, section or course the date belongs to */
        public readonly string $group,
        /** @var string table without prefix */
        public readonly string $table,
        /** @var int row */
        public readonly int $id,
        /** @var string column */
        public readonly string $field,
        /** @var int the date */
        public readonly int $time,
        /** @var string kind of date */
        public readonly string $kind,
        /** @var string[] key and component of the text that says what the date means */
        public readonly array $text,
        /** @var int activity, 0 for none */
        public readonly int $cmid = 0,
        /** @var int position inside of the restrictions, -1 for a column of its own */
        public readonly int $position = -1,
    ) {
    }

    /**
     * What the date means, in the language of the reader.
     *
     * @return string
     */
    public function get_label(): string {
        return get_string(...$this->text);
    }
}
