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

namespace tool_semesterprep\local\change;

/**
 * What came out of applying a list of changes.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class applied {
    /**
     * Constructor.
     *
     * @param int $snapshotid snapshot of the action, 0 if nothing was changed
     * @param change[] $changes what was written
     * @param change[] $conflicts what was left out, because the value is no longer the expected one
     */
    public function __construct(
        /** @var int snapshot of the action, 0 if nothing was changed */
        public readonly int $snapshotid,
        /** @var change[] what was written */
        public readonly array $changes,
        /** @var change[] what was left out */
        public readonly array $conflicts,
    ) {
    }
}
