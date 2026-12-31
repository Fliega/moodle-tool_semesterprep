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

/**
 * Download of audit results.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_semesterprep\local\access;
use tool_semesterprep\local\audit\auditor;
use tool_semesterprep\local\export;
use tool_semesterprep\local\portfolio;

$courseid = optional_param('courseid', 0, PARAM_INT);
$categoryid = optional_param('categoryid', 0, PARAM_INT);
$filter = optional_param('filter', 'upcoming', PARAM_ALPHA);
$search = core_text::substr(optional_param('search', '', PARAM_RAW_TRIMMED), 0, 100);
$dataformat = required_param('dataformat', PARAM_ALPHA);

$PAGE->set_url('/admin/tool/semesterprep/export.php', ['courseid' => $courseid, 'categoryid' => $categoryid]);
if ($courseid) {
    $course = get_course($courseid);
    require_login($course);
    access::require_audit(context_course::instance($courseid));
    $audit = auditor::latest($courseid);
    if (!$audit) {
        throw new moodle_exception('error_noaudit', 'tool_semesterprep');
    }
    export::download_course($audit, $dataformat);
} else {
    require_login(null, false);
    $context = \tool_semesterprep\local\audit\profile::context($categoryid);
    $PAGE->set_context($context);
    require_capability('tool/semesterprep:audit', $context);
    export::download_courses(new portfolio($categoryid, $filter, $search), $dataformat);
}
