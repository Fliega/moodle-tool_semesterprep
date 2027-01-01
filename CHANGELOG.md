# Changelog

All notable changes to this plugin are written down here. The format follows [Keep a Changelog](https://keepachangelog.com/),
and versions follow [Semantic Versioning](https://semver.org/).

## [1.0.1] - 2027-01-01

### Fixed

- After a login in another tab, changes in the course matrix can be saved. Before, every attempt was refused with the same message,
  and the page had to be loaded again without the changes.
- Nobody can type into the course matrix while it is being saved. Before, such a change was lost when the page was loaded again.
- "Up to 7 days late" ends at the same time of the day when the clocks change in these days, and it is still recognised after the
  dates were moved over a clock change. Before, the matrix showed "Own date".
- Deadlines on the last evening of a term or course are not marked as too late when the clocks go back on that day.
- Reminders count the days until the start on the calendar. In autumn they could name one day too many.
- A double click on *Move dates*, *Undo* or *Delete* asks once.
- *Move dates* and *Undo* ask their question also when the connection is gone, and then say what is wrong. Before, nothing happened.

## [1.0.0] - 2026-12-31

### Added

- Readiness check of a course with 13 rules: broken links, five accessibility rules, five rules on the structure, dates
  outside of the course and mentions of earlier terms
- Audit profiles with weights, tolerance and needed score, for the site or a course category
- Links to other sites are checked in the background, with a pause between requests and shared results
- Dates of a course moved to a new term, with preview, academic calendars and four ways to treat holidays
- Course matrix: visibility, completion, late work, maximum grades and weights of grade categories on one page
- Undo for every change made with the plugin
- List of courses with their readiness for managers, with checks in the background
- Reminders to teachers before the term starts, off after the installation
- Downloads of findings and of the course list in the formats of Moodle
- Web services, events and two hooks for other plugins
- Support page with forms for faults, features and integrations

[1.0.0]: https://github.com/Fliega/moodle-tool_semesterprep/releases/tag/v1.0.0
