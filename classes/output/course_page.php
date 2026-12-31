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

use context_course;
use moodle_url;
use stdClass;
use tool_semesterprep\local\access;
use tool_semesterprep\local\audit\auditor;
use tool_semesterprep\local\audit\finding;
use tool_semesterprep\local\audit\profile;
use tool_semesterprep\local\audit\rule_registry;
use tool_semesterprep\local\change\matrix;
use tool_semesterprep\local\change\snapshot;
use tool_semesterprep\local\dates\calendar;
use tool_semesterprep\local\dates\date_shifter;
use tool_semesterprep\local\dates\shift_plan;
use tool_semesterprep\local\support;

/**
 * Data for the four tabs of the course page.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_page {
    /** @var context_course context of the course */
    private readonly context_course $context;

    /**
     * Constructor.
     *
     * @param stdClass $course course record
     */
    public function __construct(
        /** @var stdClass course record */
        private readonly stdClass $course,
    ) {
        $this->context = context_course::instance($course->id);
    }

    /**
     * Address of a tab.
     *
     * @param string $tab tab
     * @return string
     */
    private function url(string $tab): string {
        return (new moodle_url('/admin/tool/semesterprep/course.php', ['id' => $this->course->id, 'tab' => $tab]))->out(false);
    }

    /**
     * Tabs this person can open.
     *
     * @return string[]
     */
    public function tabs(): array {
        $tabs = ['overview'];
        if (access::can_edit($this->context)) {
            array_push($tabs, 'dates', 'matrix');
        }
        if (access::can_rollback($this->context)) {
            $tabs[] = 'history';
        }
        return $tabs;
    }

    /**
     * Data for the row of tabs.
     *
     * @param string $active open tab
     * @return array
     */
    public function navigation(string $active): array {
        return ['tabs' => array_map(fn($tab) => [
            'name' => get_string('tab_' . $tab, 'tool_semesterprep'),
            'url' => $this->url($tab),
            'active' => $tab === $active,
        ], $this->tabs())];
    }

    /**
     * Time in the format of the reader.
     *
     * @param int $time time
     * @param bool $short without the name of the day
     * @return string
     */
    private function time(int $time, bool $short = true): string {
        return userdate($time, get_string($short ? 'strftimedatetimeshort' : 'strftimedaydatetime', 'langconfig'));
    }

    /**
     * Overview: score, next step and findings.
     *
     * @return array
     */
    public function overview(): array {
        $audit = auditor::latest((int) $this->course->id);
        $assigned = profile::assigned($this->course);
        $chosen = $audit ? (int) $audit->profileid : (int) ($assigned->id ?? 0);
        $profiles = array_values(array_map(fn($profile) => [
            'id' => $profile->id,
            'name' => $profile->name,
            'selected' => (int) $profile->id === $chosen,
        ], profile::for_course($this->course)));
        $data = [
            'courseid' => $this->course->id,
            'profiles' => $profiles,
            'hasprofiles' => (bool) $profiles,
            'startdate' => $this->course->startdate
                ? userdate($this->course->startdate, get_string('strftimedate', 'langconfig')) : '-',
            'note' => support::note('rules'),
            'hasaudit' => $audit && $audit->summaryjson,
            'running' => $audit && auditor::is_running($audit),
            'next' => $this->next_step(null),
        ];
        if (!$data['hasaudit']) {
            return $data;
        }
        $areas = $this->areas($audit);
        $failed = array_merge(...array_column($areas, 'failed'));
        usort($failed, fn($a, $b) => $b['weight'] <=> $a['weight']);
        $lost = (int) $audit->state === auditor::WAITING && !$data['running'];
        $score = $audit->score === null ? null : round((float) $audit->score, 1);
        return array_merge($data, [
            'areas' => $areas,
            'hasscore' => $score !== null,
            'score' => $score === null ? '-' : format_float($score, 1, true, true),
            'dash' => $score === null ? '0' : number_format($score, 1, '.', ''),
            'minscore' => (int) $audit->minscore,
            'ready' => auditor::is_ready($audit),
            'lost' => $lost,
            'preliminary' => (int) $audit->state === auditor::WAITING,
            'checkedat' => $this->time((int) $audit->timecreated),
            'next' => $this->next_step($failed, auditor::is_ready($audit)),
        ]);
    }

    /**
     * Results by area.
     *
     * @param stdClass $audit row of the audit
     * @return array
     */
    private function areas(stdClass $audit): array {
        $rules = rule_registry::all();
        $areas = [];
        foreach (auditor::results($audit) as $row) {
            $rule = $rules[$row['key']] ?? null;
            // A rule of a plugin that was removed since then keeps its place, but it has no name any more.
            $name = $rule ? $rule->get_name() : $row['key'];
            $status = $row['status'] === 'pending' && $row['total'] > 0 ? 'open' : $row['status'];
            $entry = [
                'key' => $row['key'],
                'name' => $name,
                'description' => $rule ? $rule->get_description() : '',
                'weight' => $row['weight'],
                'pass' => $status === 'pass',
                'fail' => $status === 'fail' || $status === 'open',
                'pending' => $status === 'pending',
                'none' => $status === 'none',
                'waiting' => $row['pending'] ? get_string('waiting', 'tool_semesterprep', $row['pending']) : '',
                'count' => get_string('findings', 'tool_semesterprep', $row['total']),
                'checked' => get_string('thingschecked', 'tool_semesterprep', $row['checked']),
                'tolerated' => $row['tolerance'] ? get_string('tolerated', 'tool_semesterprep', $row['tolerance']) : '',
                'findings' => array_map([finding::class, 'describe'], $row['findings']),
                'notes' => array_map([finding::class, 'describe'], $row['notes']),
                'hasnotes' => (bool) $row['notes'],
                'more' => $row['total'] > count($row['findings'])
                    ? get_string('morefindings', 'tool_semesterprep', $row['total'] - count($row['findings'])) : '',
            ];
            $area = $row['area'];
            $areas[$area]['name'] = get_string('area_' . $area, 'tool_semesterprep');
            $areas[$area]['rules'][] = $entry;
            $areas[$area]['failed'] ??= [];
            if ($status === 'fail') {
                $areas[$area]['failed'][] = $entry;
            }
        }
        $order = array_flip(rule_registry::AREAS);
        uksort($areas, fn($a, $b) => $order[$a] <=> $order[$b]);
        return array_values($areas);
    }

    /**
     * What to do next.
     *
     * @param array|null $failed rules that were not passed, the heaviest first; null if the course was never checked
     * @param bool $ready the score is high enough
     * @return array
     */
    private function next_step(?array $failed, bool $ready = false): array {
        if ($failed === null) {
            return ['text' => get_string('next_check', 'tool_semesterprep')];
        }
        $candates = access::can_edit($this->context);
        if ($candates && in_array('activitydates', array_column($failed, 'key'), true)) {
            return [
                'text' => get_string('next_dates', 'tool_semesterprep'),
                'url' => $this->url('dates'),
                'label' => get_string('tab_dates', 'tool_semesterprep'),
            ];
        }
        if ($failed) {
            return [
                'text' => get_string($ready ? 'next_optional' : 'next_fix', 'tool_semesterprep', $failed[0]['name']),
                'url' => '#semprep-rule-' . $failed[0]['key'],
                'label' => get_string('showfindings', 'tool_semesterprep'),
            ];
        }
        return ['text' => get_string($ready ? 'next_ready' : 'next_wait', 'tool_semesterprep'), 'done' => $ready];
    }

    /**
     * Form for new dates, and the preview once it was filled in.
     *
     * @param array $input newstart, days, unit, calendarid, mode, preview
     * @return array
     */
    public function dates(array $input): array {
        $error = '';
        $preview = null;
        if ($input['preview']) {
            try {
                $preview = $this->preview($input);
            } catch (\moodle_exception $e) {
                $error = $e->getMessage();
            }
        }
        $calendars = array_values(array_map(fn($row) => [
            'id' => $row->id,
            'name' => $row->name,
            'selected' => (int) $row->id === $input['calendarid'],
            'start' => (new date_shifter(\core_date::get_server_timezone_object(), 0))->day((int) $row->termstart),
        ], calendar::all()));
        return [
            'courseid' => $this->course->id,
            'action' => (new moodle_url('/admin/tool/semesterprep/course.php'))->out(false),
            'startday' => shift_plan::start_day($this->course),
            'startdate' => userdate($this->course->startdate, get_string('strftimedate', 'langconfig')),
            'newstart' => $input['newstart'],
            'days' => $input['days'] ?: '',
            'byoffset' => $input['by'] === 'offset',
            'weeks' => $input['unit'] === 'weeks',
            'calendars' => $calendars,
            'hascalendars' => (bool) $calendars,
            'modes' => array_map(fn($mode) => [
                'value' => $mode,
                'name' => get_string('mode_' . $mode, 'tool_semesterprep'),
                'selected' => $mode === $input['mode'],
            ], date_shifter::modes()),
            'error' => $error,
            'preview' => $preview,
            'managecalendars' => has_capability('tool/semesterprep:manageprofiles', \context_system::instance())
                ? (new moodle_url('/admin/tool/semesterprep/calendars.php'))->out(false) : '',
        ];
    }

    /**
     * Table of old and new dates.
     *
     * @param array $input see dates()
     * @return array
     */
    private function preview(array $input): array {
        if ($input['by'] === 'offset') {
            $days = $input['days'] * ($input['unit'] === 'weeks' ? 7 : 1);
            $newstart = '';
        } else {
            $newstart = $input['newstart'];
            $days = shift_plan::days_to($this->course, $newstart);
        }
        $plan = new shift_plan($this->course, $days, $input['calendarid'], $input['mode']);
        $modinfo = get_fast_modinfo($this->course);
        $groups = [];
        $moved = 0;
        foreach ($plan->groups() as $group => $keys) {
            $rows = [];
            foreach ($keys as $key) {
                [$item, $time, $break] = $plan->get($key);
                $moved += $break === null ? 0 : 1;
                $rows[] = [
                    'key' => $key,
                    'label' => $item->get_label(),
                    'old' => $this->time($item->time, false),
                    'new' => $this->time($time, false),
                    'break' => $break === null ? '' : ($break === '' ? get_string('dates_follows', 'tool_semesterprep') : $break),
                    'moved' => $break !== null,
                    'afterterm' => $plan->is_after_term($key),
                ];
            }
            $groups[] = ['name' => $this->group_name($group, $modinfo), 'rows' => $rows];
        }
        return [
            'groups' => $groups,
            'hash' => $plan->hash(),
            'newstart' => $newstart,
            'shift' => $days,
            'calendarid' => $input['calendarid'],
            'mode' => $input['mode'],
            'summary' => get_string('dates_summary', 'tool_semesterprep', [
                'dates' => $plan->count(),
                'days' => sprintf('%+d', $days),
            ]),
            'movedtext' => $moved ? get_string('dates_moved', 'tool_semesterprep', $moved) : '',
            'warnings' => $plan->warnings(),
            'empty' => !array_filter($plan->changes([]), fn($change) => !$change->is_empty()),
        ];
    }

    /**
     * Name of what a group of dates belongs to.
     *
     * @param string $group group of a date
     * @param \course_modinfo $modinfo activities of the course
     * @return string not escaped
     */
    private function group_name(string $group, \course_modinfo $modinfo): string {
        [$type, $id] = array_pad(explode(':', $group), 2, 0);
        if ($type === 'cm') {
            $cm = $modinfo->get_cm($id);
            return format_string($cm->name, true, ['context' => $cm->context, 'escape' => false]);
        }
        if ($type === 'section') {
            $section = $modinfo->get_section_info_by_id($id);
            return html_entity_decode((string) get_section_name($this->course, $section), ENT_QUOTES | ENT_HTML5);
        }
        if ($type === 'grade') {
            $item = \grade_item::fetch(['id' => $id, 'courseid' => $this->course->id]);
            return $item ? html_entity_decode($item->get_name(true), ENT_QUOTES | ENT_HTML5) : get_string('gradeitem', 'grades');
        }
        return get_string('course');
    }

    /**
     * Course matrix.
     *
     * @return array
     */
    public function matrix(): array {
        $matrix = new matrix($this->course);
        $rows = [];
        foreach ($matrix->modules() as $cm) {
            $cells = [];
            foreach ($matrix->cells($cm) as $field => $cell) {
                $cells[] = $this->cell($field, $cell);
            }
            $rows[] = [
                'id' => $cm->id,
                'name' => format_string($cm->name, true, ['context' => $cm->context, 'escape' => false]),
                'type' => $cm->get_module_type_name(false),
                'url' => (new moodle_url('/course/modedit.php', ['update' => $cm->id]))->out(false),
                'cells' => $cells,
            ];
        }
        $canweigh = has_capability('moodle/grade:manage', $this->context);
        $weights = [];
        foreach ($canweigh ? $matrix->categories() : [] as $id => $category) {
            $weights[] = [
                'id' => $id,
                'name' => format_string($category->fullname, true, ['context' => $this->context, 'escape' => false]),
                'weight' => (string) $category->weight,
                'natural' => $category->natural,
                'locked' => (bool) $category->locked,
            ];
        }
        return [
            'courseid' => $this->course->id,
            'rows' => $rows,
            'empty' => !$rows,
            'weights' => $weights,
            'hasweights' => (bool) $weights,
            'fills' => $this->fills(),
        ];
    }

    /**
     * One cell of the matrix.
     *
     * @param string $field column
     * @param array $cell see matrix::cells()
     * @return array
     */
    private function cell(string $field, array $cell): array {
        $options = $cell['options'];
        if ($cell['value'] !== '' && $field !== 'maxgrade' && !in_array($cell['value'], $options, true)) {
            // The present value can be left, but not chosen.
            array_unshift($options, $cell['value']);
        }
        return [
            'field' => $field,
            'label' => get_string('column_' . $field, 'tool_semesterprep'),
            'value' => $cell['value'],
            'text' => $cell['value'] === '' || $field === 'maxgrade' ? $cell['value'] : $this->option_name($field, $cell['value']),
            'isnumber' => $field === 'maxgrade',
            'locked' => $cell['lock'] !== '',
            'reason' => $cell['lock'] === '' ? '' : get_string('lock_' . $cell['lock'], 'tool_semesterprep'),
            'blank' => $cell['lock'] !== '' && $cell['value'] === '',
            'options' => array_map(fn($option) => [
                'value' => $option,
                'name' => $this->option_name($field, $option),
                'selected' => $option === $cell['value'],
            ], $options),
        ];
    }

    /**
     * Name of a value in the matrix.
     *
     * @param string $field column
     * @param string $value value
     * @return string
     */
    private function option_name(string $field, string $value): string {
        if ($field === 'late' && is_numeric($value)) {
            return get_string($value === '1' ? 'cell_late_day' : 'cell_late_days', 'tool_semesterprep', $value);
        }
        return get_string("cell_{$field}_$value", 'tool_semesterprep');
    }

    /**
     * Values that can be set for several rows at once.
     *
     * @return array
     */
    private function fills(): array {
        $values = [
            'visible' => ['show', 'hide'],
            'completion' => ['none', 'manual', 'view', 'grade'],
            'late' => ['always', 'never', '1', '2', '3', '7', '14'],
        ];
        $fills = [];
        foreach ($values as $field => $options) {
            $fills[] = [
                'name' => get_string('column_' . $field, 'tool_semesterprep'),
                'options' => array_map(fn($option) => [
                    'value' => $field . ':' . $option,
                    'name' => $this->option_name($field, $option),
                ], $options),
            ];
        }
        return $fills;
    }

    /**
     * Changes that can be undone.
     *
     * @return array
     */
    public function history(): array {
        global $DB;
        $rows = $DB->get_records('tool_semesterprep_snapshots', ['courseid' => $this->course->id], 'id DESC', '*', 0, 50);
        $users = $DB->get_records_list('user', 'id', array_unique(array_column($rows, 'userid')));
        $names = has_capability('moodle/site:viewfullnames', $this->context);
        $entries = [];
        foreach ($rows as $row) {
            $user = $users[$row->userid] ?? null;
            $entries[] = [
                'id' => $row->id,
                'action' => get_string('action_' . $row->actiontype, 'tool_semesterprep'),
                'count' => get_string('valueschanged', 'tool_semesterprep', $row->changecount),
                'who' => $user ? fullname($user, $names) : get_string('unknownuser'),
                'when' => $this->time((int) $row->timecreated),
                'restored' => $row->restored ? get_string('undoneat', 'tool_semesterprep', $this->time((int) $row->restored)) : '',
                'details' => $this->details($row),
            ];
        }
        $days = (int) get_config('tool_semesterprep', 'keepdays');
        return [
            'courseid' => $this->course->id,
            'entries' => $entries,
            'empty' => !$entries,
            'keep' => $days > 0 ? get_string('history_keep', 'tool_semesterprep', $days) : '',
        ];
    }

    /**
     * Names of what a snapshot has changed.
     *
     * @param stdClass $row snapshot
     * @return string[] at most twelve names
     */
    private function details(stdClass $row): array {
        $modinfo = get_fast_modinfo($this->course);
        $names = [];
        try {
            $changes = snapshot::changes($row);
        } catch (\moodle_exception $e) {
            return [$e->getMessage()];
        }
        foreach ($changes as $change) {
            if ($change->cmid && !isset($names[$change->cmid]) && isset($modinfo->cms[$change->cmid])) {
                $names[$change->cmid] = $this->group_name("cm:$change->cmid", $modinfo);
            }
        }
        $more = count($names) - 12;
        $names = array_slice($names, 0, 12);
        if ($more > 0) {
            $names[] = get_string('andmore', 'tool_semesterprep', $more);
        }
        return $names;
    }
}
