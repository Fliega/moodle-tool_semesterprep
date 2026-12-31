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
 * Readiness of a course: overview, dates, matrix and history.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_semesterprep\local\access;
use tool_semesterprep\output\course_page;

$id = required_param('id', PARAM_INT);
$tab = optional_param('tab', 'overview', PARAM_ALPHA);

$course = get_course($id);
$context = context_course::instance($id);
$PAGE->set_url('/admin/tool/semesterprep/course.php', ['id' => $id, 'tab' => $tab]);
require_login($course);
access::require_audit($context);

$page = new course_page($course);
if (!in_array($tab, $page->tabs(), true)) {
    // Somebody who may look but not change gets the refusal of Moodle, with the name of the missing right.
    $tab === 'history' ? access::require_rollback($context) : access::require_edit($context);
    throw new moodle_exception('invalidparameter', 'debug');
}

$PAGE->set_pagelayout('incourse');
$name = format_string($course->shortname, true, ['context' => $context]);
$PAGE->set_title(get_string('pluginname', 'tool_semesterprep') . ': ' . $name);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->set_secondary_active_tab('tool_semesterprep');

if ($tab === 'dates') {
    $data = $page->dates([
        'preview' => optional_param('preview', false, PARAM_BOOL),
        'by' => optional_param('by', 'start', PARAM_ALPHA),
        'newstart' => optional_param('newstart', '', PARAM_RAW_TRIMMED),
        'days' => optional_param('days', 0, PARAM_INT),
        'unit' => optional_param('unit', 'days', PARAM_ALPHA),
        'calendarid' => optional_param('calendarid', 0, PARAM_INT),
        'mode' => optional_param('mode', 'sameweekday', PARAM_ALPHA),
    ]);
} else {
    $data = $page->$tab();
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_semesterprep/tabs', $page->navigation($tab));
echo $OUTPUT->render_from_template('tool_semesterprep/course_' . $tab, $data);
if ($tab === 'overview' && $data['hasaudit']) {
    echo $OUTPUT->download_dataformat_selector(
        get_string('export_course', 'tool_semesterprep'),
        '/admin/tool/semesterprep/export.php',
        'dataformat',
        ['courseid' => $id]
    );
    $note = \tool_semesterprep\local\support::note('export');
    echo $note ? $OUTPUT->render_from_template('tool_semesterprep/support_note', $note) : '';
}
echo $OUTPUT->footer();
