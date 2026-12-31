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
 * Audit profiles: which rules count, how much, and what a course has to reach.
 *
 * A profile belongs to the whole site or to a category with everything below it. The nearest default profile is used
 * for a course: first its category, then the one above, at last the site.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class profile {
    /** @var array weights of the profiles that come with the plugin, 0 leaves a rule out */
    private const PRESETS = [
        'standard' => [
            'brokenlinks' => 5, 'imagealt' => 3, 'headingorder' => 1, 'emptylinks' => 2, 'linktext' => 1, 'contrast' => 2,
            'emptysections' => 3, 'hiddenwithdates' => 4, 'missingrubric' => 0, 'orphanedfiles' => 1,
            'completiontracking' => 1, 'pastyear' => 4, 'activitydates' => 5,
        ],
        'online' => [
            'brokenlinks' => 5, 'imagealt' => 5, 'headingorder' => 3, 'emptylinks' => 4, 'linktext' => 3, 'contrast' => 4,
            'emptysections' => 4, 'hiddenwithdates' => 4, 'missingrubric' => 2, 'orphanedfiles' => 1,
            'completiontracking' => 4, 'pastyear' => 4, 'activitydates' => 5,
        ],
        'accredited' => [
            'brokenlinks' => 5, 'imagealt' => 4, 'headingorder' => 2, 'emptylinks' => 3, 'linktext' => 2, 'contrast' => 3,
            'emptysections' => 4, 'hiddenwithdates' => 5, 'missingrubric' => 5, 'orphanedfiles' => 2,
            'completiontracking' => 3, 'pastyear' => 5, 'activitydates' => 5,
        ],
    ];

    /**
     * Creates the profiles that come with the plugin.
     */
    public static function create_presets(): void {
        foreach (self::PRESETS as $key => $weights) {
            $rules = [];
            foreach ($weights as $rule => $weight) {
                $rules[$rule] = ['enabled' => $weight > 0, 'weight' => max(1, $weight), 'tolerance' => 0];
            }
            self::save((object) [
                'name' => get_string('preset_' . $key, 'tool_semesterprep'),
                'description' => get_string('preset_' . $key . '_desc', 'tool_semesterprep'),
                'categoryid' => 0,
                'minpassscore' => $key === 'accredited' ? 90 : 80,
                'isdefault' => $key === 'standard',
            ], $rules);
        }
    }

    /**
     * Creates or changes a profile.
     *
     * @param stdClass $data id (for a change), name, description, categoryid, minpassscore, isdefault
     * @param array $rules key of the rule => ['enabled', 'weight', 'tolerance']
     * @return int id
     */
    public static function save(stdClass $data, array $rules): int {
        global $DB;
        $clean = [];
        foreach ($rules as $key => $rule) {
            $clean[$key] = [
                'enabled' => empty($rule['enabled']) ? 0 : 1,
                'weight' => min(100, max(1, (int) $rule['weight'])),
                'tolerance' => min(9999, max(0, (int) $rule['tolerance'])),
            ];
        }
        $record = (object) [
            'name' => \core_text::substr(trim($data->name), 0, 255),
            'description' => (string) $data->description,
            'categoryid' => (int) $data->categoryid,
            'rulesjson' => json_encode($clean, JSON_THROW_ON_ERROR),
            'minpassscore' => min(100, max(0, (int) $data->minpassscore)),
            'isdefault' => empty($data->isdefault) ? 0 : 1,
            'timemodified' => time(),
        ];
        $transaction = $DB->start_delegated_transaction();
        if ($record->isdefault) {
            // One default for each category.
            $DB->set_field('tool_semesterprep_profiles', 'isdefault', 0, ['categoryid' => $record->categoryid]);
        }
        if (empty($data->id)) {
            $record->timecreated = $record->timemodified;
            $record->id = $DB->insert_record('tool_semesterprep_profiles', $record);
        } else {
            $record->id = (int) $data->id;
            $DB->update_record('tool_semesterprep_profiles', $record);
        }
        $transaction->allow_commit();
        return $record->id;
    }

    /**
     * One profile.
     *
     * @param int $id profile
     * @return stdClass
     */
    public static function get(int $id): stdClass {
        global $DB;
        return $DB->get_record('tool_semesterprep_profiles', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Deletes a profile. Audits made with it stay.
     *
     * @param int $id profile
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records('tool_semesterprep_profiles', ['id' => $id]);
    }

    /**
     * Rules of a profile.
     *
     * @param stdClass $profile row
     * @return array key => ['enabled', 'weight', 'tolerance']
     */
    public static function rules(stdClass $profile): array {
        $rules = json_decode((string) $profile->rulesjson, true);
        return is_array($rules) ? $rules : [];
    }

    /**
     * Context in which a profile is managed.
     *
     * @param int $categoryid category, 0 for the whole site
     * @return \context
     */
    public static function context(int $categoryid): \context {
        return $categoryid ? \context_coursecat::instance($categoryid) : \context_system::instance();
    }

    /**
     * Profiles that can be used for a course: those of its categories and of the site, the nearest first.
     *
     * @param stdClass $course course record
     * @return stdClass[] by id
     */
    public static function for_course(stdClass $course): array {
        global $DB;
        // The path of the context would do as well, but the category knows its parents without one more query.
        $category = \core_course_category::get((int) $course->category, IGNORE_MISSING, true);
        $chain = $category ? array_reverse([...$category->get_parents(), $category->id]) : [];
        $chain[] = 0;
        $order = array_flip(array_map('intval', $chain));
        $profiles = $DB->get_records_list('tool_semesterprep_profiles', 'categoryid', array_keys($order), 'name, id');
        $rank = fn($profile) => [$order[(int) $profile->categoryid], -$profile->isdefault];
        uasort($profiles, fn($a, $b) => $rank($a) <=> $rank($b));
        return $profiles;
    }

    /**
     * The profile that counts for a course.
     *
     * @param stdClass $course course record
     * @return stdClass|null null if no profile is a default
     */
    public static function assigned(stdClass $course): ?stdClass {
        foreach (self::for_course($course) as $profile) {
            if ($profile->isdefault) {
                return $profile;
            }
        }
        return null;
    }
}
