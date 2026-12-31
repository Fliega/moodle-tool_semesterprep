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
 * Support, roadmap and custom integrations.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_semesterprep\local\support;
use tool_semesterprep\output\admin_page;

require_login(null, false);

$categoryid = optional_param('categoryid', 0, PARAM_INT);
$url = new moodle_url('/admin/tool/semesterprep/support.php', ['categoryid' => $categoryid]);
$page = new admin_page('support', $url, $categoryid, 'tool/semesterprep:audit');

echo $page->header();
echo $OUTPUT->render_from_template('tool_semesterprep/support', support::page());
echo $OUTPUT->footer();
