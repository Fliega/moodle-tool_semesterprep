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
 * Audit profiles.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_semesterprep\local\audit\profile;
use tool_semesterprep\output\admin_page;

require_login(null, false);

$categoryid = optional_param('categoryid', 0, PARAM_INT);
$edit = optional_param('edit', -1, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$url = new moodle_url('/admin/tool/semesterprep/profiles.php', ['categoryid' => $categoryid]);
$page = new admin_page('profiles', $url, $categoryid, 'tool/semesterprep:manageprofiles');

// The right is asked where the profile is, not where the list was opened.
$existing = $edit > 0 ? profile::get($edit) : null;
if ($existing) {
    require_capability('tool/semesterprep:manageprofiles', profile::context((int) $existing->categoryid));
}

$error = '';
if ($action === 'delete' && $existing) {
    require_sesskey();
    profile::delete((int) $existing->id);
    redirect($url, get_string('profile_deleted', 'tool_semesterprep'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($action === 'save') {
    require_sesskey();
    $target = required_param('category', PARAM_INT);
    require_capability('tool/semesterprep:manageprofiles', profile::context($target));
    $existing = $page->read_profile($existing, $target);
    if ($existing->name === '') {
        $error = get_string('error_name', 'tool_semesterprep');
    } else {
        profile::save($existing, profile::rules($existing));
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$showform = $edit >= 0;
$data = $showform ? $page->profile_form($existing, $error) : $page->profiles();

echo $page->header();
echo $OUTPUT->render_from_template($showform ? 'tool_semesterprep/profile_form' : 'tool_semesterprep/profiles', $data);
echo $page->footer('rules');
