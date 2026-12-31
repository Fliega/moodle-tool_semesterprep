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
 * Settings, and the entries in the site administration.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('courses', new admin_category('tool_semesterprep_pages', new lang_string('pluginname', 'tool_semesterprep')));
$semprepaudit = 'tool/semesterprep:audit';
$semprepprofiles = 'tool/semesterprep:manageprofiles';
foreach (
    ['courses' => ['index', $semprepaudit], 'profiles' => ['profiles', $semprepprofiles],
        'calendars' => ['calendars', $semprepprofiles], 'support' => ['support', $semprepaudit]] as $name => $page
) {
    $ADMIN->add('tool_semesterprep_pages', new admin_externalpage(
        'tool_semesterprep_' . $name,
        new lang_string('tab_' . $name, 'tool_semesterprep'),
        new moodle_url("/admin/tool/semesterprep/$page[0].php"),
        $page[1]
    ));
}

if ($hassiteconfig) {
    $settings = new admin_settingpage('tool_semesterprep', new lang_string('settings', 'tool_semesterprep'));
    $ADMIN->add('tool_semesterprep_pages', $settings);
    if ($ADMIN->fulltree) {
        $text = fn($key) => new lang_string($key, 'tool_semesterprep');
        $settings->add(new admin_setting_heading(
            'tool_semesterprep/nudges',
            $text('setting_nudges'),
            get_string('setting_nudges_desc', 'tool_semesterprep') . ' ' . get_string('support_note_sis', 'tool_semesterprep')
                . ' ' . html_writer::link(
                    \tool_semesterprep\local\support::issue_url('custom_integration'),
                    get_string('support_open', 'tool_semesterprep')
                )
        ));
        $settings->add(new admin_setting_configcheckbox(
            'tool_semesterprep/nudgesenabled',
            $text('setting_nudgesenabled'),
            $text('setting_nudgesenabled_desc'),
            0
        ));
        $settings->add(new admin_setting_configtext(
            'tool_semesterprep/nudgedays',
            $text('setting_nudgedays'),
            $text('setting_nudgedays_desc'),
            '14, 7, 3',
            '/^\s*\d{1,2}(\s*[,;]\s*\d{1,2}){0,9}\s*$/'
        ));
        $settings->add(new admin_setting_heading('tool_semesterprep/links', $text('setting_links'), $text('setting_links_desc')));
        $settings->add(new admin_setting_configtext(
            'tool_semesterprep/linkcachedays',
            $text('setting_linkcachedays'),
            $text('setting_linkcachedays_desc'),
            7,
            '/^([1-9]|[1-8]\d|90)$/',
            4
        ));
        $settings->add(new admin_setting_configtext(
            'tool_semesterprep/linkdelay',
            $text('setting_linkdelay'),
            $text('setting_linkdelay_desc'),
            500,
            '/^(\d{1,3}|[1-9]\d{3}|10000)$/',
            6
        ));
        $settings->add(new admin_setting_heading('tool_semesterprep/words', $text('setting_words'), ''));
        $settings->add(new admin_setting_configtextarea(
            'tool_semesterprep/vaguelinks',
            $text('setting_vaguelinks'),
            $text('setting_vaguelinks_desc'),
            '',
            PARAM_TEXT,
            60,
            2
        ));
        $settings->add(new admin_setting_configtextarea(
            'tool_semesterprep/termwords',
            $text('setting_termwords'),
            $text('setting_termwords_desc'),
            '',
            PARAM_TEXT,
            60,
            2
        ));
        $settings->add(new admin_setting_heading('tool_semesterprep/general', $text('setting_general'), ''));
        $settings->add(new admin_setting_configtext(
            'tool_semesterprep/keepdays',
            $text('setting_keepdays'),
            $text('setting_keepdays_desc'),
            365,
            PARAM_INT,
            6
        ));
        $settings->add(new admin_setting_configcheckbox(
            'tool_semesterprep/supportnotes',
            $text('setting_supportnotes'),
            $text('setting_supportnotes_desc'),
            1
        ));
    }
    $settings = null;
}
