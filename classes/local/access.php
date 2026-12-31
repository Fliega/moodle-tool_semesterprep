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

use context_course;
use context_module;

/**
 * Who may do what. Pages and web services ask here, so that both follow the same rules.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /**
     * May this person see the readiness of the course?
     *
     * The findings name hidden activities and sections, therefore the right to see those is needed as well.
     *
     * @param context_course $context course
     * @return bool
     */
    public static function can_audit(context_course $context): bool {
        return has_all_capabilities(
            ['tool/semesterprep:audit', 'moodle/course:viewhiddenactivities', 'moodle/course:viewhiddensections'],
            $context
        );
    }

    /**
     * May this person change dates and settings with this plugin?
     *
     * @param context_course $context course
     * @return bool
     */
    public static function can_edit(context_course $context): bool {
        return self::can_audit($context)
            && has_all_capabilities(['tool/semesterprep:bulkedit', 'moodle/course:manageactivities'], $context);
    }

    /**
     * May this person undo changes?
     *
     * @param context_course $context course
     * @return bool
     */
    public static function can_rollback(context_course $context): bool {
        return self::can_audit($context)
            && has_all_capabilities(['tool/semesterprep:rollback', 'moodle/course:manageactivities'], $context);
    }

    /**
     * Stops unless the person may see the readiness of the course.
     *
     * @param context_course $context course
     */
    public static function require_audit(context_course $context): void {
        require_all_capabilities(
            ['tool/semesterprep:audit', 'moodle/course:viewhiddenactivities', 'moodle/course:viewhiddensections'],
            $context
        );
        self::require_real_course($context);
    }

    /**
     * Stops unless the person may change dates and settings.
     *
     * @param context_course $context course
     */
    public static function require_edit(context_course $context): void {
        self::require_audit($context);
        require_all_capabilities(['tool/semesterprep:bulkedit', 'moodle/course:manageactivities'], $context);
    }

    /**
     * Stops unless the person may undo changes.
     *
     * @param context_course $context course
     */
    public static function require_rollback(context_course $context): void {
        self::require_audit($context);
        require_all_capabilities(['tool/semesterprep:rollback', 'moodle/course:manageactivities'], $context);
    }

    /**
     * The front page is a course for Moodle, but it has no term.
     *
     * @param context_course $context course
     */
    private static function require_real_course(context_course $context): void {
        if ((int) $context->instanceid === (int) SITEID) {
            throw new \moodle_exception('error_frontpage', 'tool_semesterprep');
        }
    }

    /**
     * Stops unless the person holds the rights of Moodle for each change in the list.
     *
     * The right to use this plugin must not open settings that are closed to the person elsewhere, for example when
     * the gradebook or a single activity is locked by an override.
     *
     * @param context_course $context course
     * @param change\change[] $changes what is about to be written
     */
    public static function require_for_changes(context_course $context, array $changes): void {
        $needed = [];
        $modules = [];
        $switched = array_flip(array_map(fn($change) => $change->field === 'visible' ? $change->cmid : 0, $changes));
        foreach ($changes as $change) {
            // Moodle hides grades together with their activity, so whoever may do the one needs no right for the other.
            $along = $change->field === 'hidden' && $change->cmid && isset($switched[$change->cmid]);
            if ($change->table === 'grade_items' && !$along) {
                $needed['moodle/grade:manage'] = true;
            } else if ($change->table === 'course' || $change->table === 'course_sections') {
                $needed['moodle/course:update'] = true;
            }
            if ($change->cmid) {
                $capability = in_array($change->field, ['visible', 'visibleoncoursepage'])
                    ? 'moodle/course:activityvisibility' : 'moodle/course:manageactivities';
                $modules[$change->cmid][$along ? 'moodle/course:activityvisibility' : $capability] = true;
                if ($change->table === 'quiz' && $change->field === 'grade') {
                    // Moodle has this number on the page for the questions, which asks for a right of its own.
                    $modules[$change->cmid]['mod/quiz:manage'] = true;
                }
            }
        }
        if ($needed) {
            require_all_capabilities(array_keys($needed), $context);
        }
        foreach ($modules as $cmid => $capabilities) {
            $module = context_module::instance($cmid, IGNORE_MISSING);
            if ($module) {
                require_all_capabilities(array_keys($capabilities), $module);
            }
        }
    }

    /**
     * Categories in which the person may see the list of courses.
     *
     * @param string $capability capability to look for
     * @return string[] names by id
     */
    public static function categories(string $capability = 'tool/semesterprep:audit'): array {
        return \core_course_category::make_categories_list($capability);
    }

    /**
     * Course for a web service: checks the login, the course and the rights.
     *
     * @param int $courseid course
     * @param string $need audit, edit or rollback
     * @return array the course record and its context
     */
    public static function course_for_service(int $courseid, string $need): array {
        $course = get_course($courseid);
        $context = context_course::instance($courseid);
        \core_external\external_api::validate_context($context);
        match ($need) {
            'edit' => self::require_edit($context),
            'rollback' => self::require_rollback($context),
            default => self::require_audit($context),
        };
        return [$course, $context];
    }
}
