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

namespace tool_semesterprep\local\audit;

use cm_info;
use context_course;
use stdClass;
use tool_semesterprep\local\dates\date_collector;

/**
 * Everything the rules read from a course. It is loaded once and shared by all rules.
 *
 * Texts are read with one query for each kind of activity, however many activities there are.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_content {
    /** @var array texts besides the description: module => [table, column of the activity, title, text, file area] */
    private const TEXTS = [
        'book' => ['book_chapters', 'bookid', 'title', 'content', 'chapter'],
        'lesson' => ['lesson_pages', 'lessonid', 'title', 'contents', 'page_contents'],
    ];

    /** @var int longest text that is read, longer ones are cut */
    public const MAX_HTML = 1000000;

    /** @var int bytes of all texts of a course that are looked at */
    private const MAX_ALL = 20000000;

    /** @var stdClass course record */
    public readonly stdClass $course;

    /** @var context_course context of the course */
    public readonly context_course $context;

    /** @var \course_modinfo activities and sections */
    public readonly \course_modinfo $modinfo;

    /** @var text_item[]|null texts */
    private ?array $texts = null;

    /** @var array|null what the scanner has found in the texts, see scan() */
    private ?array $scan = null;

    /** @var array|null embedded files, see files() */
    private ?array $files = null;

    /** @var array|null dates, see dates() */
    private ?array $dates = null;

    /** @var int bytes of all texts so far */
    private int $size = 0;

    /**
     * Constructor.
     *
     * @param stdClass $course course record
     */
    public function __construct(stdClass $course) {
        $this->course = $course;
        $this->context = context_course::instance($course->id);
        \context_helper::preload_course($course->id);
        $this->modinfo = get_fast_modinfo($course);
    }

    /**
     * Activities, without those that are being deleted and those that never appear on the course page.
     *
     * @return cm_info[] by id
     */
    public function modules(): array {
        return array_filter($this->modinfo->cms, function (cm_info $cm): bool {
            // Question banks are activities since Moodle 5.0, but learners never see them.
            $listed = !method_exists($cm, 'is_of_type_that_can_display') || $cm->is_of_type_that_can_display();
            return $listed && !$cm->deletioninprogress;
        });
    }

    /**
     * Plain name of an activity.
     *
     * @param cm_info $cm activity
     * @return string not escaped
     */
    public function module_name(cm_info $cm): string {
        return format_string($cm->name, true, ['context' => $cm->context, 'escape' => false]);
    }

    /**
     * Plain name of a section.
     *
     * @param \section_info $section section
     * @return string not escaped
     */
    public function section_name(\section_info $section): string {
        $name = html_entity_decode((string) get_section_name($this->course, $section), ENT_QUOTES | ENT_HTML5);
        return trim($name) === '' ? get_string('section') . ' ' . $section->section : $name;
    }

    /**
     * Dates of the course.
     *
     * @return \tool_semesterprep\local\dates\date_item[]
     */
    public function dates(): array {
        return $this->dates ??= (new date_collector($this->course))->get_items();
    }

    /**
     * All texts teachers have written.
     *
     * @return text_item[]
     */
    public function texts(): array {
        if ($this->texts === null) {
            $this->texts = [];
            $id = $this->course->id;
            $this->add_text(
                get_string('coursesummary'),
                $this->course->summary,
                "/course/edit.php?id=$id",
                [$this->context->id, 'course', 'summary', 0]
            );
            foreach ($this->modinfo->get_section_info_all() as $section) {
                $this->add_text(
                    $this->section_name($section),
                    $section->summary,
                    "/course/editsection.php?id=$section->id",
                    [$this->context->id, 'course', 'section', (int) $section->id]
                );
            }
            $bymodule = [];
            foreach ($this->modules() as $cm) {
                $bymodule[$cm->modname][$cm->instance] = $cm;
            }
            foreach ($bymodule as $modname => $cms) {
                $this->add_module_texts($modname, $cms);
            }
        }
        return $this->texts;
    }

    /**
     * Texts of all activities of one kind.
     *
     * @param string $modname module
     * @param cm_info[] $cms activities by instance
     */
    private function add_module_texts(string $modname, array $cms): void {
        global $DB;
        $columns = $DB->get_columns($modname);
        $wanted = array_intersect(['intro', 'content', 'activity', 'externalurl'], array_keys($columns));
        if ($wanted) {
            $rows = $DB->get_recordset_list($modname, 'id', array_keys($cms), 'id', 'id, ' . implode(', ', $wanted));
            foreach ($rows as $row) {
                $this->add_instance_texts($cms[$row->id], $row);
            }
            $rows->close();
        }
        if (isset(self::TEXTS[$modname])) {
            [$table, $parent, $title, $text, $area] = self::TEXTS[$modname];
            $rows = $DB->get_recordset_list($table, $parent, array_keys($cms), 'id', "id, $parent, $title, $text");
            foreach ($rows as $row) {
                $cm = $cms[$row->$parent];
                $path = $modname === 'book' ? "/mod/book/edit.php?cmid=$cm->id&id=$row->id"
                    : "/mod/lesson/editpage.php?id=$cm->id&pageid=$row->id&edit=1";
                $name = format_string($row->$title, true, ['context' => $cm->context, 'escape' => false]);
                $this->add_text(
                    $this->module_name($cm) . ' / ' . $name,
                    $row->$text,
                    $path,
                    [$cm->context->id, 'mod_' . $modname, $area, (int) $row->id]
                );
            }
            $rows->close();
        }
    }

    /**
     * Texts in the row of an activity.
     *
     * @param cm_info $cm activity
     * @param stdClass $row its row
     */
    private function add_instance_texts(cm_info $cm, stdClass $row): void {
        $name = $this->module_name($cm);
        $path = "/course/modedit.php?update=$cm->id";
        $component = 'mod_' . $cm->modname;
        $this->add_text($name, $row->intro ?? '', $path, [$cm->context->id, $component, 'intro', 0]);
        if ($cm->modname === 'page') {
            $this->add_text($name, $row->content ?? '', $path, [$cm->context->id, $component, 'content', 0]);
        } else if ($cm->modname === 'assign') {
            $this->add_text($name, $row->activity ?? '', $path, [$cm->context->id, $component, 'activityattachment', 0]);
        } else if ($cm->modname === 'url') {
            $this->add_text($name, $row->externalurl ?? '', $path, [0, '', '', 0], true);
        }
    }

    /**
     * Adds a text if there is one.
     *
     * @param string $place where it is
     * @param string|null $html content
     * @param string $path where it can be edited
     * @param array $files context, component, area and item of its files
     * @param bool $islink the content is a plain address
     */
    private function add_text(string $place, ?string $html, string $path, array $files, bool $islink = false): void {
        // An area without text can still hold files that nobody sees any more, so empty texts stay in the list.
        $html = (string) $html;
        $limit = min(self::MAX_HTML, max(0, self::MAX_ALL - $this->size));
        $cut = strlen($html) > $limit;
        if ($cut) {
            $html = mb_strcut($html, 0, $limit, 'UTF-8');
        }
        $this->size += strlen($html);
        $this->texts[] = new text_item($place, $html, $path, ...[...$files, $islink, $cut]);
    }

    /**
     * Runs the scanner over all texts, once.
     *
     * @return array list of ['item' => text_item, 'faults' => fault => list, 'counts' => thing => number, 'links' => string[]]
     */
    public function scan(): array {
        if ($this->scan === null) {
            $scanner = new html_scanner();
            $this->scan = [];
            foreach ($this->texts() as $item) {
                if (!$item->islink && trim($item->html) !== '') {
                    $this->scan[] = ['item' => $item] + $scanner->scan($item->html);
                }
            }
        }
        return $this->scan;
    }

    /**
     * Files teachers have put into texts, by the area they belong to.
     *
     * @return array file key of the text => list of [path and name, size]
     */
    public function files(): array {
        global $DB;
        if ($this->files === null) {
            $areas = [];
            foreach ($this->texts() as $item) {
                if ($item->filearea !== '') {
                    $areas[$item->component . '/' . $item->filearea] = [$item->component, $item->filearea];
                }
            }
            $this->files = [];
            $like = $DB->sql_like('ctx.path', ':path');
            foreach ($areas as [$component, $filearea]) {
                // One area at a time, because the table of files has an index that starts with these two columns.
                $rows = $DB->get_recordset_sql(
                    "SELECT f.id, f.contextid, f.itemid, f.filepath, f.filename, f.filesize
                       FROM {files} f
                       JOIN {context} ctx ON ctx.id = f.contextid
                      WHERE f.component = :component AND f.filearea = :filearea AND f.filename <> '.'
                            AND (ctx.id = :id OR $like)
                   ORDER BY f.id",
                    ['component' => $component, 'filearea' => $filearea, 'id' => $this->context->id,
                        'path' => $this->context->path . '/%']
                );
                foreach ($rows as $row) {
                    $key = "$row->contextid/$component/$filearea/$row->itemid";
                    $this->files[$key][] = [$row->filepath . $row->filename, (int) $row->filesize];
                }
                $rows->close();
            }
        }
        return $this->files;
    }
}
