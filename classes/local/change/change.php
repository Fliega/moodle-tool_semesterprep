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
 * One value of one row that gets another value.
 *
 * Shifting dates, the course matrix and undoing are all lists of such changes. They go through the same applier.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class change {
    /**
     * Constructor.
     *
     * @param string $table table without prefix
     * @param int $id row
     * @param string $field column
     * @param string|null $old value before
     * @param string|null $new value after
     * @param int $cmid activity the row belongs to, 0 for none
     */
    public function __construct(
        /** @var string table without prefix */
        public readonly string $table,
        /** @var int row */
        public readonly int $id,
        /** @var string column */
        public readonly string $field,
        /** @var string|null value before */
        public readonly ?string $old,
        /** @var string|null value after */
        public readonly ?string $new,
        /** @var int activity the row belongs to, 0 for none */
        public readonly int $cmid = 0,
    ) {
    }

    /**
     * Two values of the database mean the same. Numbers come back as "10.00000" or "10" depending on the driver.
     *
     * @param mixed $a first value
     * @param mixed $b second value
     * @return bool
     */
    public static function same($a, $b): bool {
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return abs((float) $a - (float) $b) < 0.00001;
        }
        return (string) $a === (string) $b;
    }

    /**
     * Does this change nothing?
     *
     * @return bool
     */
    public function is_empty(): bool {
        return self::same($this->old, $this->new);
    }

    /**
     * The same change the other way round.
     *
     * @return self
     */
    public function reversed(): self {
        return new self($this->table, $this->id, $this->field, $this->new, $this->old, $this->cmid);
    }

    /**
     * Short form for the snapshot.
     *
     * @return array
     */
    public function pack(): array {
        return [$this->table, $this->id, $this->field, $this->old, $this->new, $this->cmid];
    }

    /**
     * Reads the short form.
     *
     * @param array $data result of pack()
     * @return self
     */
    public static function unpack(array $data): self {
        [$table, $id, $field, $old, $new, $cmid] = $data;
        return new self(
            (string) $table,
            (int) $id,
            (string) $field,
            $old === null ? null : (string) $old,
            $new === null ? null : (string) $new,
            (int) $cmid
        );
    }
}
