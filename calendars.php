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
 * Academic calendars.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_semesterprep\local\dates\calendar;
use tool_semesterprep\output\admin_page;

require_login(null, false);

$edit = optional_param('edit', -1, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$url = new moodle_url('/admin/tool/semesterprep/calendars.php');
$page = new admin_page('calendars', $url, 0, 'tool/semesterprep:manageprofiles', true);
$existing = $edit > 0 ? calendar::get($edit) : null;

$error = '';
$input = null;
if ($action === 'delete' && $existing) {
    require_sesskey();
    calendar::delete((int) $existing->id);
    redirect($url, get_string('calendar_deleted', 'tool_semesterprep'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($action === 'save') {
    require_sesskey();
    $input = $page->read_calendar();
    $error = calendar::check($input['name'], $input['start'], $input['end'], $input['breaks']);
    if ($error === '') {
        calendar::save((int) ($existing->id ?? 0), $input['name'], $input['start'], $input['end'], $input['breaks']);
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$showform = $edit >= 0;
$data = $showform ? $page->calendar_form($existing, $input, $error) : $page->calendars();

echo $page->header();
echo $OUTPUT->render_from_template($showform ? 'tool_semesterprep/calendar_form' : 'tool_semesterprep/calendars', $data);
echo $page->footer('sis');
