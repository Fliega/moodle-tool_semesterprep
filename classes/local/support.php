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

/**
 * Links to the project on GitHub, for the support page and the short notes on other pages.
 *
 * The links open a form with the versions of Moodle and of the plugin filled in. Nothing else about the site is
 * passed on, and nothing is sent before the person presses the button on GitHub.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class support {
    /** @var string address of the project */
    public const PROJECT = 'https://github.com/Fliega/moodle-tool_semesterprep';

    /** @var string page for sponsors */
    private const SPONSORS = 'https://github.com/sponsors/Fliega';

    /** @var string[] notes on other pages and the form each of them opens */
    private const NOTES = [
        'general' => 'feature_request',
        'rules' => 'feature_request',
        'sis' => 'custom_integration',
        'export' => 'custom_integration',
    ];

    /**
     * Address of a form for a new issue.
     *
     * @param string $template feature_request, custom_integration or bug_report
     * @return string
     */
    public static function issue_url(string $template): string {
        global $CFG;
        $version = \core_plugin_manager::instance()->get_plugin_info('tool_semesterprep')->release ?? '';
        $url = new \moodle_url(self::PROJECT . '/issues/new', [
            'template' => $template . '.yml',
            'plugin' => $version,
            'moodle' => (string) $CFG->branch,
        ]);
        return $url->out(false);
    }

    /**
     * Short note for the end of a page.
     *
     * @param string $key one of the notes above
     * @return array|null data for the template support_note, null if the notes are switched off
     */
    public static function note(string $key): ?array {
        if (!get_config('tool_semesterprep', 'supportnotes')) {
            return null;
        }
        return [
            'text' => get_string('support_note_' . $key, 'tool_semesterprep'),
            'url' => self::issue_url(self::NOTES[$key]),
        ];
    }

    /**
     * Data for the support page.
     *
     * @return array
     */
    public static function page(): array {
        return [
            'project' => self::PROJECT,
            'releases' => self::PROJECT . '/releases',
            'feature' => self::issue_url('feature_request'),
            'integration' => self::issue_url('custom_integration'),
            'bug' => self::issue_url('bug_report'),
            'sponsors' => self::SPONSORS,
        ];
    }
}
