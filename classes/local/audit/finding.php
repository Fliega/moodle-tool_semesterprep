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
 * One thing in a course that needs attention.
 *
 * Findings are stored with the audit. They hold the key of a text and its values instead of a sentence, so that each
 * reader sees them in the own language.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class finding {
    /** @var int longest text taken over from a course */
    private const MAX_TEXT = 160;

    /** @var array values for the text */
    private array $values;

    /**
     * Constructor.
     *
     * @param string $code the text has the key "finding_" and this code
     * @param string $place activity or section, plain text
     * @param array $values values for the text, plain text. Two are translated when they are shown: "date" is a time
     *                      stamp, and "label" is "key,component" of another text
     * @param string $path address inside of this site where it can be repaired, for example "/course/modedit.php?update=5"
     * @param string $component component of the text
     */
    public function __construct(
        /** @var string code of the text */
        private readonly string $code,
        /** @var string activity or section */
        private readonly string $place,
        array $values = [],
        /** @var string address inside of this site */
        private readonly string $path = '',
        /** @var string component of the text */
        private readonly string $component = 'tool_semesterprep',
    ) {
        $this->values = array_map(fn($value) => self::shorten((string) $value), $values);
    }

    /**
     * Shortens a plain text. Not with shorten_text(), which takes "<" for the start of a tag and does not count what follows.
     *
     * @param string $text plain text
     * @return string
     */
    private static function shorten(string $text): string {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        return \core_text::strlen($text) > self::MAX_TEXT ? \core_text::substr($text, 0, self::MAX_TEXT - 3) . '...' : $text;
    }

    /**
     * Form for the database.
     *
     * @return array
     */
    public function pack(): array {
        return [$this->code, self::shorten($this->place), $this->values, $this->path, $this->component];
    }

    /**
     * The stored form as texts for a page, not escaped.
     *
     * @param array $data result of pack()
     * @return array place, text, url
     */
    public static function describe(array $data): array {
        [$code, $place, $values, $path, $component] = $data;
        $key = 'finding_' . $code;
        if (isset($values['date'])) {
            $values['date'] = userdate((int) $values['date'], get_string('strftimedate', 'langconfig'));
        }
        if (isset($values['label'])) {
            [$labelkey, $labelcomponent] = array_pad(explode(',', $values['label']), 2, '');
            $exists = get_string_manager()->string_exists($labelkey, $labelcomponent);
            $values['label'] = $exists ? get_string($labelkey, $labelcomponent) : $labelkey;
        }
        $known = get_string_manager()->string_exists($key, $component);
        return [
            'place' => $place,
            'text' => $known ? get_string($key, $component, (object) $values) : $code,
            // Only addresses of this site: a stored value must not lead elsewhere.
            'url' => preg_match('~^/[a-z]~', $path) ? (new \moodle_url($path))->out(false) : '',
        ];
    }
}
