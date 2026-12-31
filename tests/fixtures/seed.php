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
 * Fills a test site with courses for a trial by hand. Never run this on a real site.
 *
 * Usage: php admin/tool/semesterprep/tests/fixtures/seed.php --courses=60 --students=40 --big=500 --password=...
 * Creates the category "Semester Prep trial" with one course full of typical faults, many small ones, one with a large
 * number of activities, and the accounts sptmanager, sptteacher, sptassistant and sptstudent1 to sptstudentN.
 *
 * @package    tool_semesterprep
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options] = cli_get_params(['courses' => 60, 'students' => 40, 'big' => 500, 'password' => '']);
if (strlen($options['password']) < 8) {
    cli_error('Choose a password for the test accounts with --password');
}
if ($DB->record_exists('user', ['username' => 'sptteacher'])) {
    cli_error('The trial data is there already.');
}
\core\session\manager::set_user(get_admin());
$CFG->noemailever = true;
$CFG->debug = 0;
$generator = new testing_data_generator();
$people = [];
$names = ['sptmanager' => ['Maya', 'Okafor'], 'sptteacher' => ['Jonas', 'Keller'], 'sptassistant' => ['Lin', 'Tanaka']];
foreach ($names as $name => [$first, $last]) {
    $people[$name] = $generator->create_user(['username' => $name, 'password' => $options['password'], 'firstname' => $first,
        'lastname' => $last, 'email' => "$name@example.com"]);
}
$students = [];
for ($i = 1; $i <= $options['students']; $i++) {
    $students[] = $generator->create_user(['username' => "sptstudent$i", 'password' => $options['password'],
        'email' => "sptstudent$i@example.com"]);
}

$faculty = $generator->create_category(['name' => 'Semester Prep trial']);
$biology = $generator->create_category(['name' => 'Biology & Chemistry', 'parent' => $faculty->id]);
$managerrole = $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
role_assign($managerrole, $people['sptmanager']->id, context_coursecat::instance($faculty->id));

$start = strtotime('monday september 7 2026');
$week = fn($number, $time = '23:59') => strtotime("+$number weeks $time", $start);

// The main course: a copy of last term, with everything that is usually left behind.
$course = $generator->create_course(['fullname' => 'Cell Biology & Genetics', 'shortname' => 'BIO101', 'category' => $biology->id,
    'startdate' => $start, 'enddate' => $week(15), 'numsections' => 14, 'format' => 'topics', 'enablecompletion' => 1,
    'summary' => 'Lectures and labs of Fall 2026. See the plan of Spring 2025 for the reading list.'], ['createsections' => true]);
$generator->enrol_user($people['sptteacher']->id, $course->id, 'editingteacher');
$generator->enrol_user($people['sptassistant']->id, $course->id, 'teacher');
foreach ($students as $student) {
    $generator->enrol_user($student->id, $course->id, 'student');
}
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$pages = [
    'Welcome' => '<h3>Welcome</h3><p>Office hours start in September 2025. <a href="https://example.com/">Department</a></p>',
    'Reading list' => '<h3>Books</h3><h5>Week 1</h5><p>Read <a href="https://example.com/missing-page-2024">click here</a> and'
        . ' <a href="http://nonexistent.invalid/book">the online book</a>.</p>',
    'Microscopes' => '<p><img src="@@PLUGINFILE@@/cell.png"> <img src="@@PLUGINFILE@@/lost.png" alt="Lost figure"></p>',
    'Safety in the lab' => '<p style="color:#bbbbbb;background-color:#ffffff">Wear goggles at all times.</p>'
        . '<p><a href="/mod/page/view.php?id=99999999">Rules</a> <a href="https://example.org/"></a></p>',
    'Grading' => '<p>Grades follow the academic year 2024/25. "p<0.05" counts as significant.</p>',
];
$section = 1;
foreach ($pages as $name => $content) {
    $page = $generator->create_module('page', ['course' => $course->id, 'name' => $name, 'content' => $content,
        'section' => $section++]);
    if ($name === 'Microscopes') {
        foreach (['cell.png', 'unused-photo.png'] as $file) {
            get_file_storage()->create_file_from_string(['contextid' => context_module::instance($page->cmid)->id,
                'component' => 'mod_page', 'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => $file], $png);
        }
    }
}
$condition = json_encode(['op' => '&', 'showc' => [true], 'c' => [['type' => 'date', 'd' => '>=', 't' => $week(3, '08:00')]]]);
$assignments = [];
for ($i = 1; $i <= 12; $i++) {
    $assignments[] = $generator->create_module('assign', ['course' => $course->id, 'name' => "Lab report $i",
        'section' => $i, 'allowsubmissionsfromdate' => $week($i - 1, '08:00'), 'duedate' => $week($i),
        'cutoffdate' => $i % 3 ? $week($i) + 2 * DAYSECS : 0, 'gradingduedate' => $week($i + 1), 'grade' => $i % 4 ? 100 : 20,
        'visible' => $i === 7 ? 0 : 1, 'availability' => $i === 3 ? $condition : null, 'completion' => $i % 2]);
    $generator->create_module('quiz', ['course' => $course->id, 'name' => "Quiz $i", 'section' => $i,
        'timeopen' => $week($i - 1, '09:00'), 'timeclose' => $week($i - 1, '20:00') + 4 * DAYSECS, 'grade' => 10]);
}
$generator->create_module('forum', ['course' => $course->id, 'name' => 'Questions <and> answers', 'duedate' => $week(10),
    'cutoffdate' => $week(11), 'section' => 1]);
$generator->create_module('lesson', ['course' => $course->id, 'name' => 'Mitosis step by step', 'available' => $week(2),
    'deadline' => $week(4), 'section' => 2]);
$generator->create_module('workshop', ['course' => $course->id, 'name' => 'Poster review', 'submissionstart' => $week(8),
    'submissionend' => $week(9), 'assessmentstart' => $week(9), 'assessmentend' => $week(10), 'section' => 9]);

// Weights: homework and exams.
foreach (['Homework' => 40, 'Exams' => 60] as $name => $weight) {
    $category = $generator->create_grade_category(['courseid' => $course->id, 'fullname' => $name]);
    $item = grade_item::fetch(['itemtype' => 'category', 'iteminstance' => $category->id, 'courseid' => $course->id]);
    $module = $name === 'Homework' ? 'assign' : 'quiz';
    foreach (grade_item::fetch_all(['itemmodule' => $module, 'courseid' => $course->id]) as $child) {
        $child->set_parent($category->id);
    }
    $item->aggregationcoef2 = $weight / 100;
    $item->weightoverride = 1;
    $item->update();
}

// Work of learners: these activities must not get another maximum grade.
$assigngenerator = $generator->get_plugin_generator('mod_assign');
foreach (array_slice($students, 0, 25) as $student) {
    $assigngenerator->create_submission(['cmid' => $assignments[0]->cmid, 'userid' => $student->id, 'onlinetext' => 'Report']);
}
grade_update('mod/assign', $course->id, 'mod', 'assign', $assignments[0]->id, 0, ['userid' => $students[0]->id, 'rawgrade' => 80]);

grade_regrade_final_grades($course->id);

// Many courses, of which some start soon.
for ($i = 1; $i <= $options['courses']; $i++) {
    $begin = time() + ($i % 30 - 5) * DAYSECS;
    $small = $generator->create_course(['fullname' => "Seminar $i", 'shortname' => "SEM$i", 'startdate' => $begin,
        'enddate' => $begin + 100 * DAYSECS, 'numsections' => 3, 'enablecompletion' => 1,
        'category' => $i % 2 ? $faculty->id : $biology->id], ['createsections' => true]);
    $generator->create_module('page', ['course' => $small->id, 'name' => 'Plan', 'section' => 1,
        'content' => $i % 3 ? '<p>Plan of Fall 2025</p>' : '<p>Plan</p>']);
    $generator->create_module('assign', ['course' => $small->id, 'name' => 'Essay', 'section' => 2,
        'duedate' => $i % 4 ? $begin + 30 * DAYSECS : $begin - 200 * DAYSECS]);
    $generator->enrol_user($people['sptteacher']->id, $small->id, 'editingteacher');
}

// One very large course.
if ($options['big']) {
    $big = $generator->create_course(
        ['fullname' => 'Large course', 'shortname' => 'BIG', 'startdate' => $start,
        'enddate' => $week(15), 'numsections' => 20, 'category' => $faculty->id, 'enablecompletion' => 1],
        ['createsections' => true]
    );
    $generator->enrol_user($people['sptteacher']->id, $big->id, 'editingteacher');
    for ($i = 0; $i < $options['big']; $i++) {
        $type = ['assign', 'page', 'forum', 'quiz'][$i % 4];
        $generator->create_module($type, ['course' => $big->id, 'name' => ucfirst($type) . " $i", 'section' => 1 + $i % 20,
            'duedate' => $week($i % 14), 'timeclose' => $week($i % 14), 'content' => '<p>Text ' . str_repeat('word ', 200) . '</p>',
            'intro' => '<p>See <a href="https://example.com/' . ($i % 50) . '">chapter ' . $i . '</a></p>']);
    }
}

\tool_semesterprep\local\dates\calendar::save(0, 'Spring 2027', '2027-01-11', '2027-04-30', [
    ['name' => 'Presidents\' Day', 'start' => '2027-02-15', 'end' => '2027-02-15'],
    ['name' => 'Spring break', 'start' => '2027-03-15', 'end' => '2027-03-19'],
]);
rebuild_course_cache(0, true);
cli_writeln("Trial data created: course $course->id" . (isset($big) ? ", large course $big->id" : ''));
