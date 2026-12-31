# Listing for the Moodle plugins directory

## Name

Semester Prep: course rollover, dates and course checks

## Short summary

Prepare Moodle courses for a new term: find broken links and accessibility issues, shift all course dates around holidays, bulk edit activities on one page, and undo any change. For teachers, instructional designers and managers.

## Description

Semester Prep is an admin tool for the weeks before a term starts. A course that was copied from last semester brings old due dates, broken links and texts such as "Fall 2024" with it. This plugin finds them, moves the dates, and shows managers which courses are ready.

### Course readiness check

- 13 rules: broken links, unused files, images without alt text, heading order, empty links, vague link texts, colour contrast, empty sections, hidden activities with due dates, missing rubrics, completion tracking, dates outside of the course, and mentions of past terms
- Each finding links to the place where it can be repaired
- Audit profiles with weights and a pass score, for the site or for a course category
- External links are checked in the background by cron, with a pause between requests

### Shift course dates to a new semester

- Move all dates to a new start date, or by days or weeks
- Covers assignment, quiz, forum, lesson, workshop, choice, feedback, database, SCORM and BigBlueButton, access restrictions by date, dates in the gradebook, and the course start and end
- Academic calendars with holidays and breaks: a deadline that would fall into spring break moves to the same weekday after it
- Preview of every old and new date before anything changes

### Bulk edit activities

- Visibility, activity completion, late submissions, maximum grade and gradebook category weights on one page
- Set one value in many rows at once
- Settings that must not be changed, for example because grades exist, are locked and say why

### Undo

- Every bulk change is stored and can be undone with one click
- Values that somebody has changed since then stay as they are

### For managers and administrators

- List of all courses of a category with their score
- Reminders to teachers 14, 7 and 3 days before the start if a course is not ready. Off after the installation
- Export to CSV, Excel, PDF and other formats
- Web services, for example to save term dates from a student information system
- Hooks for other plugins to add their own rules and date fields

### Quick start

1. Install the plugin. Three audit profiles are ready to use, and one is the default for the site.
2. Add the holidays of your term under Site administration > Courses > Semester Prep > Academic calendars.
3. Open a course and choose Semester Prep in the course menu (under More). Press Check now.

### Permissions

By default, editing teachers and managers check courses, move dates, use the matrix and undo changes in their courses. Managers edit audit profiles of their category, and academic calendars if they manage the whole site. The rights of Moodle are checked for each change as well. Students and non-editing teachers do not see the plugin.

### Privacy and GDPR

The plugin stores who started a check, who made a change and who got a reminder. The Moodle Privacy API is implemented with export and deletion. The server asks the addresses that are linked in a course whether they work; other servers see the address of your Moodle server, but no data about people. The support page has links to forms on GitHub that contain only the versions of the plugin and of Moodle.

### Limits

- Date overrides for single users or groups are not moved. The preview shows how many there are.
- Dates of third-party activities are moved only if their plugin registers them with a hook.
- The accessibility rules find typical issues in texts. They do not replace an audit by a person.
- Past terms are recognised in English. Names in other languages can be added in the settings.

## Tags

course rollover, semester, date shift, due dates, link checker, accessibility, bulk edit, course audit

## Links

- Source code: https://github.com/Fliega/moodle-tool_semesterprep
- Documentation: https://github.com/Fliega/moodle-tool_semesterprep#readme
- Issue tracker: https://github.com/Fliega/moodle-tool_semesterprep/issues
