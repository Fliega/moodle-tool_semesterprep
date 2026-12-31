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
 * Colours of CSS and their contrast.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class colour {
    /** @var string[] names of colours that editors and people use */
    private const NAMES = [
        'aqua' => '00ffff', 'black' => '000000', 'blue' => '0000ff', 'brown' => 'a52a2a', 'coral' => 'ff7f50',
        'crimson' => 'dc143c', 'cyan' => '00ffff', 'darkblue' => '00008b', 'darkgray' => 'a9a9a9', 'darkgreen' => '006400',
        'darkgrey' => 'a9a9a9', 'darkorange' => 'ff8c00', 'darkred' => '8b0000', 'dimgray' => '696969', 'dimgrey' => '696969',
        'firebrick' => 'b22222', 'fuchsia' => 'ff00ff', 'gold' => 'ffd700', 'gray' => '808080', 'green' => '008000',
        'grey' => '808080', 'hotpink' => 'ff69b4', 'indigo' => '4b0082', 'khaki' => 'f0e68c', 'lavender' => 'e6e6fa',
        'lightblue' => 'add8e6', 'lightcyan' => 'e0ffff', 'lightgray' => 'd3d3d3', 'lightgreen' => '90ee90',
        'lightgrey' => 'd3d3d3', 'lightpink' => 'ffb6c1', 'lightyellow' => 'ffffe0', 'lime' => '00ff00', 'magenta' => 'ff00ff',
        'maroon' => '800000', 'navy' => '000080', 'olive' => '808000', 'orange' => 'ffa500', 'orangered' => 'ff4500',
        'pink' => 'ffc0cb', 'purple' => '800080', 'red' => 'ff0000', 'royalblue' => '4169e1', 'salmon' => 'fa8072',
        'silver' => 'c0c0c0', 'skyblue' => '87ceeb', 'steelblue' => '4682b4', 'tan' => 'd2b48c', 'teal' => '008080',
        'tomato' => 'ff6347', 'turquoise' => '40e0d0', 'violet' => 'ee82ee', 'white' => 'ffffff', 'whitesmoke' => 'f5f5f5',
        'yellow' => 'ffff00', 'yellowgreen' => '9acd32',
    ];

    /**
     * Reads a colour.
     *
     * @param string $value for example "#a00", "rgb(170, 0, 0)" or "red"
     * @return int[]|null red, green and blue from 0 to 255; null if it is not known or lets something shine through
     */
    public static function parse(string $value): ?array {
        $value = strtolower(trim($value));
        $value = isset(self::NAMES[$value]) ? '#' . self::NAMES[$value] : $value;
        if (preg_match('/^#([0-9a-f]{3})$/', $value, $part)) {
            return array_map(fn($digit) => (int) hexdec($digit . $digit), str_split($part[1]));
        }
        if (preg_match('/^#([0-9a-f]{6})(ff)?$/', $value, $part)) {
            return array_map(fn($pair) => (int) hexdec($pair), str_split($part[1], 2));
        }
        $pattern = '/^rgba?\(\s*(\d{1,3})[\s,]+(\d{1,3})[\s,]+(\d{1,3})\s*(?:[,\/]\s*(1(?:\.0+)?|100%)\s*)?\)$/';
        if (preg_match($pattern, $value, $part)) {
            return [min(255, (int) $part[1]), min(255, (int) $part[2]), min(255, (int) $part[3])];
        }
        return null;
    }

    /**
     * Contrast of two colours as defined by WCAG.
     *
     * @param int[] $a first colour
     * @param int[] $b second colour
     * @return float from 1 to 21
     */
    public static function contrast(array $a, array $b): float {
        [$light, $dark] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];
        return ($light + 0.05) / ($dark + 0.05);
    }

    /**
     * Relative luminance as defined by WCAG.
     *
     * @param int[] $colour colour
     * @return float from 0 to 1
     */
    private static function luminance(array $colour): float {
        $linear = array_map(function (int $channel): float {
            $value = $channel / 255;
            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, $colour);
        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
