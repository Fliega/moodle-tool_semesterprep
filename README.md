# Semester Prep for Moodle

An admin tool that checks whether courses are ready for the next term, moves their dates around holidays, and changes the
settings of many activities on one page. Every change can be undone.

[![CI](https://github.com/Fliega/moodle-tool_semesterprep/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-tool_semesterprep/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-tool_semesterprep?include_prereleases&label=release)](https://github.com/Fliega/moodle-tool_semesterprep/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Quality](#quality) · [Installation](#installation) · [Usage](#usage) ·
[For developers](#for-developers) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Overview of a course with its readiness, the next step and the findings of each rule](docs/screenshots/overview.png)

## Overview

A course that is copied from last term brings its old deadlines, dead links and texts such as "Fall 2024" with it. Teachers find
them one by one, and often learners find them first.

Semester Prep adds one page to each course. It says how ready the course is, what to repair first, and where. The dates of the
whole course move to the new term in one step, with a preview and without landing in a holiday. Managers see the readiness of all
their courses in one list.

## Features

**Check a course**

- 13 rules in four areas: links, accessibility, structure, dates and terms
- Profiles for the site or a course category: which rules count, how much each one weighs, how many findings are tolerated, and
  which score a course needs. Three profiles are there after the installation
- Each finding links to the place where it can be repaired
- Links to other sites are checked in the background, with a pause between requests. The result of an address is shared by all
  courses for some days

| Area | Rules |
| --- | --- |
| Links | Broken links |
| Accessibility | Images without a description, order of headings, links without a text, vague link texts, contrast of colours |
| Structure | Empty sections, hidden activities with dates, missing rubrics, completion, unused files |
| Dates and terms | Dates outside of the course, mentions of earlier terms |

**Move the dates**

- To a new first day, or by a number of days or weeks
- Assignments, quizzes, forums, lessons, workshops, choices, feedback, databases, SCORM packages and BigBlueButton rooms, the dates
  of restrictions of access, dates in the gradebook, and the course itself
- Academic calendars with holidays and breaks. A date that would fall into a break moves to the same weekday after it, to the next
  day after it, or stays. Alternatively, all later dates move by the length of the break
- A preview shows the old and the new date of everything. Single dates can be left out

![Preview of new dates with the names of the holidays that moved some of them further](docs/screenshots/dates.png)

**Change many activities**

- Visibility, completion, late work and maximum grade of all activities, and the weights of grade categories, on one page
- One value can be set in many rows at once
- Cells that must not be changed say why, for example because there are grades already
- All changes are saved together, or none of them

![Course matrix with changed cells and the bar for saving](docs/screenshots/matrix.png)

**Undo**

- Every change made with the plugin is listed on the History tab and can be undone
- Values that somebody has changed since then stay as they are
- What would do harm by now is left alone and reported: a maximum grade once there are grades, activities that learners have
  ticked, and activities in a section that was hidden in the meantime

**For managers**

- List of the courses of a category with score and last check, filtered by courses that are not ready or were never checked
- Checks for many courses in the background
- Reminders to teachers, by default 14, 7 and 3 days before the start, if their course is below the needed score. They are off
  after the installation
- Downloads of the findings and of the list in the formats of Moodle, such as CSV, Excel and PDF

![List of courses with their readiness](docs/screenshots/courses.png)

## Compatibility

| | |
| --- | --- |
| Component | `tool_semesterprep` |
| Install path | `admin/tool/semesterprep` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL 8.4 (tested) |
| Release | 1.0.0 (stable) |
| Dependencies | None |

Cron has to run for checks of links, for reminders, and to work out completion again after its conditions were changed.

## Quality

Figures of version 1.0.0:

| What | How much |
| --- | --- |
| Unit tests | 135 tests with 3,713 checks, on Moodle 4.5, 5.0 and 5.3, each with PostgreSQL, MariaDB and MySQL |
| Browser tests | 11 scenarios with 191 steps, on Moodle 4.5 and 5.3 in Chrome and Firefox, on 5.0 in Chrome, with checks for accessibility |
| Security | Every page, web service, task and download checked for rights, foreign rows, escaping, requests to the own network and very large input. Each fault that was found has a test of its own |
| Load | A course with 500 activities: pages open in 0.7 to 1.4 seconds, hiding all of them takes 7 seconds and undoing it 5 seconds |
| Outages | Server refuses, answers with 502 or 503, or does not answer; ended session; two tabs that change the same cell |
| Appearance | All pages at widths from 390 to 1920 pixels, light and dark |

Not tested: real phones and screen readers. Load was measured with one person at a time. The figures do not replace a trial on your
own site. How to repeat the tests: [test plan](docs/TEST_PLAN.md).

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-tool_semesterprep/releases) and upload it under
   *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `admin/tool/semesterprep`
   (`public/admin/tool/semesterprep` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Look at *Site administration > Courses > Semester Prep*: the profile *Standard course* is the default for the whole site.

## Usage

**As a teacher**

1. Open the course and choose *Semester Prep* in the menu of the course (under *More*).
2. Press *Check now* and follow the next step at the top.
3. On *Dates*, enter the new first day, choose the calendar of the term and press *Preview*. Then press *Move dates*.
4. On *Course matrix*, change visibility, completion, late work and grades, and save.
5. If something went wrong, open *History* and press *Undo*.

**As an administrator**

1. Create a calendar for each term under *Academic calendars*.
2. Adjust the profiles, or create one for a category. The default of the nearest category counts for a course.
3. Check the courses of the list, look at the results, and then switch on the reminders in the settings.

## Settings

| Setting | After the installation |
| --- | --- |
| Send reminders | Off |
| Days before the start | 14, 7, 3 |
| Trust results for (links) | 7 days |
| Pause between requests to the same server | 500 milliseconds |
| More vague link texts, more names of terms | Empty. English texts are known already; add those of your languages here |
| Keep results for | 365 days |
| Show notes about support | On |

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `tool/semesterprep:audit` | Editing teacher, manager | See the readiness of a course and start a check |
| `tool/semesterprep:bulkedit` | Editing teacher, manager | Move dates and use the course matrix |
| `tool/semesterprep:rollback` | Editing teacher, manager | Undo changes |
| `tool/semesterprep:manageprofiles` | Manager | Profiles of a category; for the whole site also calendars |

The rights of Moodle count as well. Who may not hide an activity on the course page cannot hide it here either.

## Security and privacy

- Addresses in courses are asked by the server, and only through the security settings of the site for outgoing requests, also
  after a redirect. Nothing but the status of the answer is shown.
- Other servers see the address of your Moodle server. No data about people are sent.
- The plugin stores who started a check, who changed something and who got a reminder. The Privacy API is implemented with export
  and deletion.
- The links to GitHub contain the versions of the plugin and of Moodle, nothing else about your site. No request is sent to GitHub
  before somebody follows a link.

## Known limitations

- Exceptions of dates for single people or groups are not moved. The preview says how many there are.
- Dates of other activity plugins are only moved if the plugin names them, see [For developers](#for-developers).
- The contrast rule knows only colours that are written into the text, not those of the theme.
- Terms such as "Fall 2024" are recognised in English. Names in other languages can be added in the settings.
- Texts of a course are read up to 1 MB each and 20 MB in total.
- Some sites refuse automatic requests. Links to them can be reported although they open in a browser, or are listed as not
  checked.
- The accessibility rules find typical faults in texts. They do not replace an audit by a person.
- Results of checks and the history of changes are not part of a course backup, because they belong to the course on this site.
- The pages are made for the browser. The Moodle App does not show them.

## For developers

**Own rules and dates.** Two hooks let other plugins add to the check and to the dates:

```php
// db/hooks.php of your plugin.
$callbacks = [
    [
        'hook' => \tool_semesterprep\hook\register_rules::class,
        'callback' => [\local_example\hook_callbacks::class, 'rules'],
    ],
    [
        'hook' => \tool_semesterprep\hook\register_date_fields::class,
        'callback' => [\local_example\hook_callbacks::class, 'dates'],
    ],
];
```

```php
// classes/hook_callbacks.php of your plugin.
public static function rules(\tool_semesterprep\hook\register_rules $hook): void {
    // Your class implements \tool_semesterprep\local\audit\rule.
    $hook->add_rule(new \local_example\syllabus_rule());
}

public static function dates(\tool_semesterprep\hook\register_date_fields $hook): void {
    $hook->add_field('example', 'timeclose', \tool_semesterprep\local\dates\date_fields::DUE, 'closes');
}
```

**Web services.** The service *Semester Prep* is installed switched off and only for named users. It offers functions to start and
read checks, list profiles and calendars, save a calendar (for example from a student information system), preview and move dates,
change settings, and list and undo changes. All of them start with `tool_semesterprep_`; their parameters are documented under
*Site administration > Server > Web services > API Documentation*.

**Events.** `audit_completed`, `bulk_update_executed` and `snapshot_restored` in the namespace `\tool_semesterprep\event`.

## Support and contributing

- Questions, bug reports, features and custom integrations: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md), [test plan](docs/TEST_PLAN.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)
- Notes on upgrades: [UPGRADING.md](UPGRADING.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
