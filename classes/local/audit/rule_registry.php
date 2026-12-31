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
 * All rules: those of this plugin and those other plugins have added.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_registry {
    /** @var string[] order in which areas are shown */
    public const AREAS = ['links', 'accessibility', 'structure', 'dates', 'other'];

    /** @var string[] rules of this plugin */
    private const OWN = [
        rule\broken_links::class,
        rule\image_alt::class,
        rule\heading_order::class,
        rule\empty_links::class,
        rule\link_text::class,
        rule\contrast::class,
        rule\empty_sections::class,
        rule\hidden_with_dates::class,
        rule\missing_rubric::class,
        rule\orphaned_files::class,
        rule\completion_tracking::class,
        rule\past_year::class,
        rule\activity_dates::class,
    ];

    /**
     * The rules by key.
     *
     * @return rule[]
     */
    public static function all(): array {
        $rules = [];
        foreach (self::OWN as $class) {
            $rule = new $class();
            $rules[$rule->get_key()] = $rule;
        }
        $hook = new \tool_semesterprep\hook\register_rules();
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        // Own rules win: another plugin must not replace one without notice.
        return $rules + $hook->get_rules();
    }

    /**
     * Area of a rule, "other" if the plugin named one that does not exist.
     *
     * @param rule $rule rule
     * @return string
     */
    public static function area(rule $rule): string {
        return in_array($rule->get_area(), self::AREAS, true) ? $rule->get_area() : 'other';
    }
}
