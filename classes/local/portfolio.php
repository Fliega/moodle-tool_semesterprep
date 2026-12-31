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

use stdClass;

/**
 * List of the courses of a category with their newest audit.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class portfolio {
    /** @var string[] which courses are shown */
    public const FILTERS = ['upcoming', 'notready', 'unchecked', 'all'];

    /** @var int courses on one page */
    public const PER_PAGE = 50;

    /** @var int most courses that are checked with one click */
    public const MAX_AUDITS = 1000;

    /** @var string condition for the query */
    private string $where;

    /** @var array values of the condition */
    private array $params;

    /**
     * Constructor.
     *
     * @param int $categoryid category, 0 for the whole site
     * @param string $filter one of the filters
     * @param string $search part of the name
     */
    public function __construct(int $categoryid, string $filter, string $search) {
        global $DB;
        $conditions = ['c.id <> :site'];
        $this->params = ['site' => SITEID];
        if ($categoryid) {
            $path = \core_course_category::get($categoryid)->path;
            $conditions[] = '(cc.id = :category OR ' . $DB->sql_like('cc.path', ':path') . ')';
            $this->params += ['category' => $categoryid, 'path' => $path . '/%'];
        }
        // A right can be taken away again for a category further down.
        [$in, $allowed] = $this->in_categories('tool/semesterprep:audit', 'audit');
        $conditions[] = "c.category $in";
        [$hidden, $params] = $this->in_categories('moodle/course:viewhiddencourses', 'hidden');
        $conditions[] = "(c.visible = 1 OR c.category $hidden)";
        $this->params += $allowed + $params;
        if ($closed = $this->closed_courses()) {
            [$out, $params] = $DB->get_in_or_equal($closed, SQL_PARAMS_NAMED, 'closed', false);
            $conditions[] = "c.id $out";
            $this->params += $params;
        }
        if ($search !== '') {
            $like = '%' . $DB->sql_like_escape($search) . '%';
            $conditions[] = '(' . $DB->sql_like('c.fullname', ':full', false, false)
                . ' OR ' . $DB->sql_like('c.shortname', ':short', false, false) . ')';
            $this->params += ['full' => $like, 'short' => $like];
        }
        if ($filter === 'upcoming') {
            $conditions[] = 'c.startdate > :now';
            $this->params['now'] = time();
        } else if ($filter === 'unchecked') {
            $conditions[] = 'a.id IS NULL';
        } else if ($filter === 'notready') {
            // The same as in auditor::is_ready(), which rounds to one digit.
            $conditions[] = 'a.score < a.minscore - 0.05';
        }
        $this->where = implode(' AND ', $conditions);
    }

    /**
     * Courses in which a right was taken away from the person although the category allows it.
     *
     * @return int[]
     */
    private function closed_courses(): array {
        global $DB;
        $ids = $DB->get_fieldset_sql(
            "SELECT DISTINCT ctx.instanceid
               FROM {role_capabilities} rc
               JOIN {context} ctx ON ctx.id = rc.contextid
              WHERE ctx.contextlevel = ? AND rc.permission < 0 AND rc.capability IN (?, ?)",
            [CONTEXT_COURSE, 'tool/semesterprep:audit', 'moodle/course:viewhiddencourses']
        );
        return array_filter($ids, function ($id) use ($DB): bool {
            $context = \context_course::instance($id, IGNORE_MISSING);
            return $context && (!has_capability('tool/semesterprep:audit', $context)
                || (!has_capability('moodle/course:viewhiddencourses', $context)
                    && !$DB->get_field('course', 'visible', ['id' => $id])));
        });
    }

    /**
     * Condition for the categories in which the person holds a right.
     *
     * @param string $capability capability
     * @param string $prefix start of the names of the parameters
     * @return array SQL and parameters
     */
    private function in_categories(string $capability, string $prefix): array {
        global $DB;
        return $DB->get_in_or_equal(array_keys(access::categories($capability)), SQL_PARAMS_NAMED, $prefix, true, 0);
    }

    /**
     * Common part of the queries. The newest finished audit counts, one that is still running does not hide it.
     *
     * @return string
     */
    private function from(): string {
        return "FROM {course} c
                JOIN {course_categories} cc ON cc.id = c.category
           LEFT JOIN (SELECT courseid, MAX(id) AS id
                        FROM {tool_semesterprep_audits}
                       WHERE state = 1
                    GROUP BY courseid) newest ON newest.courseid = c.id
           LEFT JOIN {tool_semesterprep_audits} a ON a.id = newest.id
               WHERE $this->where";
    }

    /**
     * Number of courses.
     *
     * @return int
     */
    public function count(): int {
        global $DB;
        return $DB->count_records_sql('SELECT COUNT(c.id) ' . $this->from(), $this->params);
    }

    /**
     * Courses with their newest audit.
     *
     * @param int $from first row
     * @param int $limit number of rows
     * @return stdClass[] by course: id, fullname, shortname, startdate, category, score, minscore, checked, waiting
     */
    public function courses(int $from, int $limit): array {
        global $DB;
        $rows = $DB->get_records_sql(
            'SELECT c.id, c.fullname, c.shortname, c.startdate, c.category, c.visible, cc.name AS categoryname, a.score,
                    a.minscore, a.timecreated AS checked ' . $this->from() . ' ORDER BY c.startdate DESC, c.fullname, c.id',
            $this->params,
            $from,
            $limit
        );
        if ($rows) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($rows));
            $waiting = $DB->get_records_select_menu(
                'tool_semesterprep_audits',
                "courseid $in AND state = 0 AND timecreated > ?",
                array_merge($params, [time() - 2 * HOURSECS]),
                '',
                'courseid, id'
            );
            foreach ($rows as $row) {
                $row->waiting = isset($waiting[$row->id]);
            }
        }
        return $rows;
    }

    /**
     * Schedules audits for courses of this list.
     *
     * @param int[]|null $ids chosen courses, null for all of the list
     * @param int $userid who asked for it
     * @return int[] number of scheduled audits, and of courses left out because no profile is the default
     */
    public function schedule(?array $ids, int $userid): array {
        $courses = $this->courses(0, self::MAX_AUDITS);
        if ($ids !== null) {
            $courses = array_intersect_key($courses, array_flip($ids));
        }
        $done = $skipped = 0;
        $profiles = [];
        foreach ($courses as $course) {
            // The nearest profile is the same for all courses of a category.
            $category = (int) $course->category;
            $profiles[$category] ??= audit\profile::assigned($course) ?? false;
            $allowed = access::can_audit(\context_course::instance($course->id));
            if ($profiles[$category] && $allowed) {
                audit\auditor::schedule((int) $course->id, $profiles[$category], $userid);
                $done++;
            } else {
                $skipped++;
            }
        }
        return [$done, $skipped];
    }
}
