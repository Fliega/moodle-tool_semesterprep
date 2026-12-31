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

/**
 * One text of a course: a description, a page, a chapter, or the address of a link activity.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_item {
    /**
     * Constructor.
     *
     * @param string $place where it is, plain text
     * @param string $html content
     * @param string $path address inside of this site where it can be edited
     * @param int $contextid context of its files
     * @param string $component component of its files
     * @param string $filearea area of its files, empty for none
     * @param int $itemid item of its files
     * @param bool $islink the content is a plain address
     * @param bool $iscut the content was too long and is not complete
     */
    public function __construct(
        /** @var string where it is, plain text */
        public readonly string $place,
        /** @var string content */
        public readonly string $html,
        /** @var string address inside of this site */
        public readonly string $path,
        /** @var int context of its files */
        public readonly int $contextid = 0,
        /** @var string component of its files */
        public readonly string $component = '',
        /** @var string area of its files */
        public readonly string $filearea = '',
        /** @var int item of its files */
        public readonly int $itemid = 0,
        /** @var bool the content is a plain address */
        public readonly bool $islink = false,
        /** @var bool the content is not complete */
        public readonly bool $iscut = false,
    ) {
    }

    /**
     * Key of the file area.
     *
     * @return string
     */
    public function file_key(): string {
        return "$this->contextid/$this->component/$this->filearea/$this->itemid";
    }
}
