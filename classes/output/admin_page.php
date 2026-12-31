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

namespace tool_semesterprep\output;

use moodle_url;
use stdClass;
use tool_semesterprep\local\access;
use tool_semesterprep\local\audit\auditor;
use tool_semesterprep\local\audit\profile;
use tool_semesterprep\local\audit\rule_registry;
use tool_semesterprep\local\dates\calendar;
use tool_semesterprep\local\dates\date_shifter;
use tool_semesterprep\local\portfolio;
use tool_semesterprep\local\support;

/**
 * Pages for the site and for categories: courses, profiles, calendars and support.
 *
 * The page asks for the login. The constructor checks the right, so nothing is shown before this object exists.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_page {
    /** @var int category that is shown, 0 for the whole site */
    public readonly int $categoryid;

    /** @var \context context of the page */
    private readonly \context $context;

    /**
     * Constructor: rights and layout.
     *
     * @param string $tab name of the page
     * @param moodle_url $url address of the page
     * @param int $categoryid category, 0 for the whole site
     * @param string $capability right that is needed in the category
     * @param bool $siteonly the page exists for the whole site only
     */
    public function __construct(
        /** @var string name of the page */
        private readonly string $tab,
        moodle_url $url,
        int $categoryid,
        /** @var string right that is needed in the category */
        private readonly string $capability,
        bool $siteonly = false,
    ) {
        global $PAGE;
        $PAGE->set_url($url);
        $PAGE->set_context(\context_system::instance());
        if (!$categoryid && !$siteonly && !has_capability($capability, \context_system::instance())) {
            // Managers of a single category come here from a bookmark: show them the first one of theirs.
            $categoryid = (int) (array_key_first(access::categories($capability)) ?? 0);
            $url->param('categoryid', $categoryid);
        }
        $this->categoryid = $categoryid;
        $this->context = profile::context($categoryid);
        $PAGE->set_context($this->context);
        require_capability($capability, $this->context);
        $PAGE->set_pagelayout('admin');
        $title = get_string('pluginname', 'tool_semesterprep');
        $PAGE->set_title(get_string('tab_' . $tab, 'tool_semesterprep') . ': ' . $title);
        $PAGE->set_heading($title);
    }

    /**
     * Header of the page with the tabs.
     *
     * @return string
     */
    public function header(): string {
        global $OUTPUT;
        $tabs = ['courses' => 'index', 'profiles' => 'profiles', 'calendars' => 'calendars', 'support' => 'support'];
        $list = [];
        foreach ($tabs as $tab => $script) {
            if (!$this->can_open($tab)) {
                continue;
            }
            $params = $tab === 'calendars' ? [] : ['categoryid' => $this->categoryid];
            $list[] = [
                'name' => get_string('tab_' . $tab, 'tool_semesterprep'),
                'url' => (new moodle_url("/admin/tool/semesterprep/$script.php", $params))->out(false),
                'active' => $tab === $this->tab,
            ];
        }
        return $OUTPUT->header() . $OUTPUT->render_from_template('tool_semesterprep/tabs', ['tabs' => $list]);
    }

    /**
     * May this person open another of the pages?
     *
     * @param string $tab name of the page
     * @return bool
     */
    private function can_open(string $tab): bool {
        return match ($tab) {
            'calendars' => has_capability('tool/semesterprep:manageprofiles', \context_system::instance()),
            'profiles' => has_capability('tool/semesterprep:manageprofiles', $this->context),
            default => has_capability('tool/semesterprep:audit', $this->context),
        };
    }

    /**
     * End of the page with a short note.
     *
     * @param string $note key of the note
     * @return string
     */
    public function footer(string $note): string {
        global $OUTPUT;
        $data = support::note($note);
        return ($data ? $OUTPUT->render_from_template('tool_semesterprep/support_note', $data) : '') . $OUTPUT->footer();
    }

    /**
     * Choice of categories.
     *
     * @param int $selected chosen category
     * @return array
     */
    private function category_options(int $selected): array {
        $options = [];
        if (has_capability($this->capability, \context_system::instance())) {
            $options[] = ['id' => 0, 'name' => get_string('wholesite', 'tool_semesterprep'), 'selected' => !$selected];
        }
        foreach (access::categories($this->capability) as $id => $name) {
            // The list of Moodle comes with entities, the template escapes again.
            $name = html_entity_decode($name, ENT_QUOTES | ENT_HTML5);
            $options[] = ['id' => $id, 'name' => $name, 'selected' => $id === $selected];
        }
        return $options;
    }

    /**
     * List of courses.
     *
     * @param portfolio $portfolio list
     * @param int $total number of courses
     * @param string $filter chosen filter
     * @param string $search text searched for
     * @param int $page number of the page
     * @return array
     */
    public function courses(portfolio $portfolio, int $total, string $filter, string $search, int $page): array {
        $rows = [];
        foreach ($portfolio->courses($page * portfolio::PER_PAGE, portfolio::PER_PAGE) as $course) {
            $score = $course->score === null ? null : round((float) $course->score, 1);
            $rows[] = [
                'id' => $course->id,
                'name' => format_string($course->fullname, true, ['context' => $this->context, 'escape' => false]),
                'shortname' => format_string($course->shortname, true, ['context' => $this->context, 'escape' => false]),
                'category' => format_string($course->categoryname, true, ['context' => $this->context, 'escape' => false]),
                'hidden' => !$course->visible,
                'url' => (new moodle_url('/admin/tool/semesterprep/course.php', ['id' => $course->id]))->out(false),
                'start' => $course->startdate ? userdate($course->startdate, get_string('strftimedate', 'langconfig')) : '-',
                'hasscore' => $score !== null,
                'score' => $score === null ? '' : format_float($score, 1, true, true),
                'ready' => $score !== null && auditor::is_ready($course),
                'minscore' => $course->minscore,
                'nothing' => $course->checked && $score === null,
                'checked' => $course->checked ? userdate($course->checked, get_string('strftimedatetimeshort', 'langconfig')) : '',
                'waiting' => $course->waiting,
            ];
        }
        return [
            'action' => (new moodle_url('/admin/tool/semesterprep/index.php'))->out(false),
            'sesskey' => sesskey(),
            'categoryid' => $this->categoryid,
            'categories' => $this->category_options($this->categoryid),
            'filter' => $filter,
            'filters' => array_map(fn($name) => [
                'value' => $name,
                'name' => get_string('filter_' . $name, 'tool_semesterprep'),
                'selected' => $name === $filter,
            ], portfolio::FILTERS),
            'search' => $search,
            'rows' => $rows,
            'empty' => !$rows,
            'total' => get_string('coursesfound', 'tool_semesterprep', $total),
            'nudgesoff' => !get_config('tool_semesterprep', 'nudgesenabled')
                && has_capability('moodle/site:config', $this->context),
            'settings' => (new moodle_url('/admin/settings.php', ['section' => 'tool_semesterprep']))->out(false),
        ];
    }

    /**
     * List of profiles this person can see here: those of the category, of the ones below, and of the site.
     *
     * @return array
     */
    public function profiles(): array {
        global $DB;
        $names = access::categories('tool/semesterprep:manageprofiles');
        $site = has_capability('tool/semesterprep:manageprofiles', \context_system::instance());
        $rows = [];
        foreach ($DB->get_records('tool_semesterprep_profiles', null, 'categoryid, name, id') as $profile) {
            $category = (int) $profile->categoryid;
            $canedit = $category ? isset($names[$category]) : $site;
            if (!$canedit && $category) {
                continue;
            }
            $rules = array_filter(profile::rules($profile), fn($rule) => !empty($rule['enabled']));
            $params = ['categoryid' => $this->categoryid, 'edit' => $profile->id];
            $rows[] = [
                'id' => $profile->id,
                'name' => $profile->name,
                'description' => $profile->description,
                'category' => $category ? html_entity_decode($names[$category], ENT_QUOTES | ENT_HTML5)
                    : get_string('wholesite', 'tool_semesterprep'),
                'minpassscore' => (int) $profile->minpassscore,
                'rules' => count($rules),
                'isdefault' => (bool) $profile->isdefault,
                'canedit' => $canedit,
                'url' => (new moodle_url('/admin/tool/semesterprep/profiles.php', $params))->out(false),
            ];
        }
        $new = new moodle_url('/admin/tool/semesterprep/profiles.php', ['categoryid' => $this->categoryid, 'edit' => 0]);
        return ['rows' => $rows, 'empty' => !$rows, 'new' => $new->out(false)] + $this->form_basics('profiles');
    }

    /**
     * Address and session key for a form.
     *
     * @param string $script page without ".php"
     * @return array
     */
    private function form_basics(string $script): array {
        return [
            'action' => (new moodle_url("/admin/tool/semesterprep/$script.php"))->out(false),
            'sesskey' => sesskey(),
            'categoryid' => $this->categoryid,
        ];
    }

    /**
     * Form for a profile.
     *
     * @param stdClass|null $profile row, null for a new one
     * @param string $error message
     * @return array
     */
    public function profile_form(?stdClass $profile, string $error): array {
        $settings = $profile ? profile::rules($profile) : [];
        $areas = [];
        foreach (rule_registry::all() as $key => $rule) {
            // In a new profile all rules are ticked. In an existing one a rule that was added since then is not.
            $setting = $settings[$key] ?? ['enabled' => !$profile, 'weight' => 3, 'tolerance' => 0];
            $area = rule_registry::area($rule);
            $areas[$area]['name'] = get_string('area_' . $area, 'tool_semesterprep');
            $areas[$area]['rules'][] = [
                'key' => $key,
                'name' => $rule->get_name(),
                'description' => $rule->get_description(),
            ] + $setting;
        }
        return [
            'id' => (int) ($profile->id ?? 0),
            'name' => $profile->name ?? '',
            'description' => $profile->description ?? '',
            'minpassscore' => (int) ($profile->minpassscore ?? 80),
            'isdefault' => !empty($profile->isdefault),
            'categories' => $this->category_options((int) ($profile->categoryid ?? $this->categoryid)),
            'areas' => array_values($areas),
            'error' => $error,
            'cancel' => (new moodle_url('/admin/tool/semesterprep/profiles.php', ['categoryid' => $this->categoryid]))->out(false),
        ] + $this->form_basics('profiles');
    }

    /**
     * Reads the form for a profile. Session key and rights were checked by the page.
     *
     * @param stdClass|null $profile row, null for a new one
     * @param int $categoryid chosen category
     * @return stdClass row with the new values
     */
    public function read_profile(?stdClass $profile, int $categoryid): stdClass {
        $enabled = optional_param_array('enabled', [], PARAM_BOOL);
        $weights = optional_param_array('weight', [], PARAM_INT);
        $tolerances = optional_param_array('tolerance', [], PARAM_INT);
        // Settings of rules whose plugin is missing at the moment are kept.
        $rules = $profile ? profile::rules($profile) : [];
        foreach (array_keys(rule_registry::all()) as $key) {
            $rules[$key] = [
                'enabled' => !empty($enabled[$key]),
                'weight' => $weights[$key] ?? 1,
                'tolerance' => $tolerances[$key] ?? 0,
            ];
        }
        return (object) [
            'id' => $profile->id ?? 0,
            'name' => \core_text::substr(required_param('name', PARAM_RAW_TRIMMED), 0, 255),
            'description' => \core_text::substr(optional_param('description', '', PARAM_RAW_TRIMMED), 0, 2000),
            'categoryid' => $categoryid,
            'minpassscore' => required_param('minpassscore', PARAM_INT),
            'isdefault' => optional_param('isdefault', false, PARAM_BOOL),
            'rulesjson' => json_encode($rules),
        ];
    }

    /**
     * List of calendars.
     *
     * @return array
     */
    public function calendars(): array {
        $format = get_string('strftimedate', 'langconfig');
        $zone = \core_date::get_server_timezone();
        $rows = [];
        foreach (calendar::all() as $calendar) {
            $rows[] = [
                'id' => $calendar->id,
                'name' => $calendar->name,
                'start' => userdate($calendar->termstart, $format, $zone),
                'end' => userdate($calendar->termend, $format, $zone),
                'breaks' => array_column(calendar::breaks($calendar), 'name'),
                'url' => (new moodle_url('/admin/tool/semesterprep/calendars.php', ['edit' => $calendar->id]))->out(false),
            ];
        }
        $new = new moodle_url('/admin/tool/semesterprep/calendars.php', ['edit' => 0]);
        return ['rows' => $rows, 'empty' => !$rows, 'new' => $new->out(false)] + $this->form_basics('calendars');
    }

    /**
     * Form for a calendar.
     *
     * @param stdClass|null $calendar row, null for a new one
     * @param array|null $input what the person has typed, if it had a mistake
     * @param string $error key of the message
     * @return array
     */
    public function calendar_form(?stdClass $calendar, ?array $input, string $error): array {
        if (!$input && $calendar) {
            $shifter = new date_shifter(\core_date::get_server_timezone_object(), 0);
            $input = [
                'name' => $calendar->name,
                'start' => $shifter->day((int) $calendar->termstart),
                'end' => $shifter->day((int) $calendar->termend),
                'breaks' => calendar::breaks($calendar),
            ];
        }
        $input ??= ['name' => '', 'start' => '', 'end' => '', 'breaks' => []];
        // Some empty rows, so that the form can be used without JavaScript.
        $empty = ['name' => '', 'start' => '', 'end' => ''];
        $rows = array_merge($input['breaks'], array_fill(0, 3, $empty));
        foreach ($rows as $number => $row) {
            $rows[$number] = ['number' => $number + 1] + $row;
        }
        return [
            'id' => (int) ($calendar->id ?? 0),
            'name' => $input['name'],
            'start' => $input['start'],
            'end' => $input['end'],
            'breaks' => $rows,
            'error' => $error === '' ? '' : get_string($error, 'tool_semesterprep'),
            'cancel' => (new moodle_url('/admin/tool/semesterprep/calendars.php'))->out(false),
        ] + $this->form_basics('calendars');
    }

    /**
     * Reads the form for a calendar. Session key and rights were checked by the page.
     *
     * @return array name, start, end, breaks
     */
    public function read_calendar(): array {
        $names = optional_param_array('breakname', [], PARAM_RAW_TRIMMED);
        $starts = optional_param_array('breakstart', [], PARAM_RAW_TRIMMED);
        $ends = optional_param_array('breakend', [], PARAM_RAW_TRIMMED);
        $breaks = [];
        foreach ($starts as $number => $start) {
            $end = $ends[$number] ?? '';
            $name = $names[$number] ?? '';
            if ($start === '' && $end === '' && $name === '') {
                continue;
            }
            // One day off needs only the first field.
            $breaks[] = ['name' => $name, 'start' => $start, 'end' => $end === '' ? $start : $end];
        }
        return [
            'name' => required_param('name', PARAM_RAW_TRIMMED),
            'start' => required_param('start', PARAM_RAW_TRIMMED),
            'end' => required_param('end', PARAM_RAW_TRIMMED),
            'breaks' => $breaks,
        ];
    }
}
