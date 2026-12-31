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
 * Courses of a category and how ready they are.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_semesterprep\local\portfolio;
use tool_semesterprep\output\admin_page;

require_login(null, false);

$categoryid = optional_param('categoryid', 0, PARAM_INT);
$filter = optional_param('filter', 'upcoming', PARAM_ALPHA);
$search = optional_param('search', '', PARAM_RAW_TRIMMED);
$pagenumber = max(0, optional_param('page', 0, PARAM_INT));
$filter = in_array($filter, portfolio::FILTERS, true) ? $filter : 'upcoming';
$search = core_text::substr($search, 0, 100);

$params = ['categoryid' => $categoryid, 'filter' => $filter, 'search' => $search];
$url = new moodle_url('/admin/tool/semesterprep/index.php', $params);
$page = new admin_page('courses', $url, $categoryid, 'tool/semesterprep:audit');
$portfolio = new portfolio($page->categoryid, $filter, $search);

if (optional_param('audit', false, PARAM_BOOL)) {
    require_sesskey();
    $all = optional_param('all', false, PARAM_BOOL);
    $ids = optional_param_array('courses', [], PARAM_INT);
    if ($all || $ids) {
        core_php_time_limit::raise(300);
        [$done, $skipped] = $portfolio->schedule($all ? null : $ids, (int) $USER->id);
        $message = get_string('audits_scheduled', 'tool_semesterprep', $done);
        $message .= $skipped ? ' ' . get_string('audits_skipped', 'tool_semesterprep', $skipped) : '';
        $type = $done ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING;
        redirect($url, $message, null, $type);
    }
    redirect($url, get_string('nothingselected', 'tool_semesterprep'), null, \core\output\notification::NOTIFY_WARNING);
}

$total = $portfolio->count();
$data = $page->courses($portfolio, $total, $filter, $search, $pagenumber);

echo $page->header();
echo $OUTPUT->render_from_template('tool_semesterprep/courses', $data);
echo $OUTPUT->paging_bar($total, $pagenumber, portfolio::PER_PAGE, $url);
if ($total) {
    echo $OUTPUT->download_dataformat_selector(
        get_string('export_courses', 'tool_semesterprep'),
        '/admin/tool/semesterprep/export.php',
        'dataformat',
        ['categoryid' => $page->categoryid, 'filter' => $filter, 'search' => $search]
    );
}
echo $page->footer('export');
