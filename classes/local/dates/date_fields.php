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
 * Which columns of which activities hold a date that belongs to a term.
 *
 * Plugins add their own columns with the hook \tool_semesterprep\hook\register_date_fields.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class date_fields {
    /** @var string something opens */
    public const OPEN = 'open';

    /** @var string something is due or closes for learners */
    public const DUE = 'due';

    /** @var string anything else, for example a date for teachers */
    public const OTHER = 'other';

    /** @var array module => column => kind, key of the text and its component (without component: the module itself) */
    private const CORE = [
        'assign' => [
            'allowsubmissionsfromdate' => [self::OPEN, 'allowsubmissionsfromdate'],
            'duedate' => [self::DUE, 'duedate'],
            'cutoffdate' => [self::DUE, 'cutoffdate'],
            'gradingduedate' => [self::OTHER, 'gradingduedate'],
        ],
        'quiz' => [
            'timeopen' => [self::OPEN, 'quizopen'],
            // Only in newer versions of Moodle.
            'duedate' => [self::DUE, 'duedate'],
            'timeclose' => [self::DUE, 'quizclose'],
        ],
        'forum' => [
            'duedate' => [self::DUE, 'duedate'],
            'cutoffdate' => [self::DUE, 'cutoffdate'],
            'assesstimestart' => [self::OTHER, 'date_ratingfrom', 'tool_semesterprep'],
            'assesstimefinish' => [self::OTHER, 'date_ratingto', 'tool_semesterprep'],
        ],
        'lesson' => [
            'available' => [self::OPEN, 'available'],
            'deadline' => [self::DUE, 'deadline'],
        ],
        'workshop' => [
            'submissionstart' => [self::OPEN, 'submissionstart'],
            'submissionend' => [self::DUE, 'submissionend'],
            'assessmentstart' => [self::OPEN, 'assessmentstart'],
            'assessmentend' => [self::DUE, 'assessmentend'],
        ],
        'choice' => [
            'timeopen' => [self::OPEN, 'choiceopen'],
            'timeclose' => [self::DUE, 'choiceclose'],
        ],
        'feedback' => [
            'timeopen' => [self::OPEN, 'feedbackopen'],
            'timeclose' => [self::DUE, 'feedbackclose'],
        ],
        'data' => [
            'timeavailablefrom' => [self::OPEN, 'availablefromdate'],
            'timeavailableto' => [self::DUE, 'availabletodate'],
            'timeviewfrom' => [self::OTHER, 'viewfromdate'],
            'timeviewto' => [self::OTHER, 'viewtodate'],
            'assesstimestart' => [self::OTHER, 'date_ratingfrom', 'tool_semesterprep'],
            'assesstimefinish' => [self::OTHER, 'date_ratingto', 'tool_semesterprep'],
        ],
        'scorm' => [
            'timeopen' => [self::OPEN, 'scormopen'],
            'timeclose' => [self::DUE, 'scormclose'],
        ],
        'bigbluebuttonbn' => [
            'openingtime' => [self::OPEN, 'mod_form_field_openingtime'],
            'closingtime' => [self::DUE, 'mod_form_field_closingtime'],
        ],
    ];

    /** @var array|null list for this request, with the additions of other plugins */
    private static ?array $all = null;

    /**
     * All known columns that exist in this version of Moodle.
     *
     * @return array module => column => [kind, key of the text, component of the text]
     */
    public static function all(): array {
        global $DB;
        if (self::$all !== null) {
            return self::$all;
        }
        $hook = new \tool_semesterprep\hook\register_date_fields();
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        $installed = \core_component::get_plugin_list('mod');
        self::$all = [];
        foreach (self::CORE + $hook->get_fields() as $modname => $fields) {
            if (!isset($installed[$modname])) {
                continue;
            }
            $fields = array_intersect_key($fields, $DB->get_columns($modname));
            foreach ($fields as $column => $field) {
                self::$all[$modname][$column] = [$field[0], $field[1], $field[2] ?? 'mod_' . $modname];
            }
        }
        return self::$all;
    }

    /**
     * Forgets the list, for tests that change the hooks.
     */
    public static function reset(): void {
        self::$all = null;
    }

    /**
     * Columns with dates of one activity.
     *
     * @param string $modname module
     * @return string[]
     */
    public static function columns(string $modname): array {
        return array_keys(self::all()[$modname] ?? []);
    }
}
