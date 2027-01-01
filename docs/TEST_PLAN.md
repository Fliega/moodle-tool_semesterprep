# Test plan

Tester: ______  Date: ______  Plugin version: ______  Moodle: ______  PHP: ______  Database: ______  Browser: ______

Copy this file before you tick anything. The numbers of the cases stay the same; new cases get new numbers.

## Setup

- A test site with Moodle 4.5 to 5.3 on PostgreSQL, MariaDB or MySQL. Never use a production site: the script below creates
  accounts and courses.
- *Site administration > Development > Debugging*: level DEVELOPER, messages displayed.
- Cron, or the commands below, for links and reminders.

```bash
php admin/tool/semesterprep/tests/fixtures/seed.php --courses=120 --students=40 --big=500 --password='choose one'
```

In Moodle 5.1 and later the path starts with `public/`. The script is only in the repository, not in the ZIP file of a release.

## Test data

| What | Details |
| --- | --- |
| BIO101 "Cell Biology & Genetics" | Course of last term, starts on 7 September 2026: 14 sections, 12 assignments, 12 quizzes, pages with typical faults, two weighted grade categories, 25 submissions and one grade for "Lab report 1" |
| SEM1, SEM2, ... | Small courses that start between 5 days ago and 24 days from now |
| BIG "Large course" | 500 activities in 20 sections |
| Calendar "Spring 2027" | 11 January to 30 April 2027, Presidents' Day on 15 February, Spring break from 15 to 19 March |
| `sptmanager` | Manager of the category "Semester Prep trial" only |
| `sptteacher` | Teacher who edits, in all courses |
| `sptassistant` | Teacher who does not edit, in BIO101 |
| `sptstudent1` to `sptstudent40` | Learners in BIO101 |

Names contain `&`, `<and>` and quotation marks on purpose. They have to appear as written.

## Automatic tests

```bash
vendor/bin/phpunit --testsuite tool_semesterprep_testsuite
vendor/bin/phpunit --testsuite tool_semesterprep_testsuite --filter date_shifter_test
php admin/tool/behat/cli/run.php --tags=@tool_semesterprep
php admin/tool/behat/cli/run.php --tags=@tool_semesterprep --name="A teacher checks a course"
```

The JavaScript tests run in the folder of the plugin and need only Node 22.15 or later:

```bash
node --test 'tests/js/*.test.mjs'
```

All tests pass without skipped tests. On Moodle 5.x, PHPUnit reports deprecations about annotations in comments. Moodle 4.5
still needs these annotations. Style checks run with `moodle-plugin-ci`, as in `.github/workflows/ci.yml`.

## Short round (about 15 minutes)

- [ ] TP-01 As `sptteacher`, open BIO101 > More > Semester Prep and press *Check now*. Score, next step and findings appear.
- [ ] TP-02 Open "Images without a description". The finding names "Microscopes" and its link opens the settings of this page.
- [ ] TP-03 On *Dates*, choose the calendar "Spring 2027". The first day is filled in. *Preview* shows 79 dates.
- [ ] TP-04 A date on 15 February is shown on 22 February, with "Presidents' Day" beside it.
- [ ] TP-05 Press *Move dates* and confirm. Open an assignment: it has the new date.
- [ ] TP-06 On *History*, press *Undo*. The assignment has its old date again.
- [ ] TP-07 On *Course matrix*, hide "Quiz 1", give "Quiz 2" 20 points, save. Both are changed on the course page and in the gradebook.
- [ ] TP-08 "Lab report 1" has no field for the maximum grade, and the reason is written there.
- [ ] TP-09 As `sptstudent1`, there is no *Semester Prep* in the menu of the course.
- [ ] TP-10 As `sptmanager`, open the category > *Semester Prep*, tick three courses and check them. After cron, their scores appear.
- [ ] TP-11 Open the matrix on a phone or 390 pixels wide. Nothing is cut off, and each activity is one block.
- [ ] TP-12 Download the findings as CSV and as PDF. Both open.

## Check

- [ ] TP-20 Each rule finds the fault that BIO101 has for it. *Automatic: rules_test*
- [ ] TP-21 "p<0.05" in the page "Grading" does not end the text for the scanner. *Automatic: html_scanner_test*
- [ ] TP-22 "Fall 2024" is a finding in a course that starts in 2026, "Fall 2027" is not. *Automatic: term_scanner_test*
- [ ] TP-23 A link to an address that does not exist: *Being checked* first, a finding after cron. *Automatic: link_checker_test*
- [ ] TP-24 A link to `http://localhost/` or `http://192.168.1.1/`: not asked if the site forbids it, and listed as not checked.
      *Automatic: link_checker_test*
- [ ] TP-25 A public address that redirects to a forbidden one: not followed. *Automatic: link_checker_test*
- [ ] TP-26 A server that never answers: the task goes on after 15 seconds.
- [ ] TP-27 Repair one fault and check again: the score rises.
- [ ] TP-28 Course without a profile: a hint instead of an error.
- [ ] TP-29 A link to a site with a wrong or expired certificate is a finding.
- [ ] TP-30 A page of 300,000 characters "<" or full stops: the check ends within seconds. *Automatic: html_scanner_test*

## Dates

- [ ] TP-40 Type a first day by hand, with the date picker and with the keyboard, also in a browser with another date format. The
      preview has exactly this day.
- [ ] TP-41 All four ways to treat breaks, for a deadline on 15 February and one in Spring break. *Automatic: date_shifter_test*
- [ ] TP-42 Course that crosses the change to or from summer time: 11:59 PM stays 11:59 PM. *Automatic: date_shifter_test*
- [ ] TP-49 Site in the time zone Europe/Zurich, term until 25 October 2026 (the clocks go back on this day): a deadline at 23:30 on
      this day is not marked as after the term, one at 00:00 on 26 October is. *Automatic: calendar_test, rules_test*
- [ ] TP-43 Leave out one date. It stays, everything else moves. *Automatic: dates.feature*
- [ ] TP-44 Restriction "from 28 September" of "Lab report 3" moves too. *Automatic: applier_test*
- [ ] TP-45 Calendar and timeline of a learner show the new deadlines after the change.
- [ ] TP-46 Somebody changes a deadline between preview and *Move dates*. The page asks for a new preview.
- [ ] TP-47 Double click on the button to confirm: moved once.
- [ ] TP-48 Impossible days such as 30 February: explained. *Automatic: dates.feature*

## Course matrix

- [ ] TP-60 Set *Hidden* in all rows of BIG and save. The message comes within 30 seconds, and *Undo* works.
- [ ] TP-61 Maximum grade 12.5 for an assignment: nothing is saved, the reason is at the cell. *Automatic: matrix.feature*
- [ ] TP-62 Weights with more than 100 % in total are refused. *Automatic: matrix_test*
- [ ] TP-63 Two tabs change the same cell. The second one is told that somebody else changed it.
- [ ] TP-68 Same time zone, deadline on 25 March 2027 at 23:59: choose "Up to 7 days late". The assignment closes on 1 April at 23:59,
      and the matrix still shows "Up to 7 days late". *Automatic: matrix_test*
- [ ] TP-69 Slow the network down, save, and try to change another cell before the answer: not possible. *Automatic: matrix.test.mjs*
- [ ] TP-64 Leave the page with changed cells: the browser asks first.
- [ ] TP-65 Only with the keyboard: tick rows, set a value, save. The field in use is never behind the bar at the bottom.
- [ ] TP-66 Search for an activity: ticks of hidden rows are removed, so that nothing is changed unseen.
- [ ] TP-67 Forbid `mod/quiz:manage` for one quiz: its maximum grade cannot be changed. *Automatic: matrix_test*

## Undo

- [ ] TP-80 Change a value by hand after a bulk change, then undo. This value stays, and the message says so.
      *Automatic: applier_test*
- [ ] TP-81 Delete an activity, then undo an older change. Everything else is put back.
- [ ] TP-82 Undo an undo: the changed state returns.
- [ ] TP-83 Change the maximum grade of an assignment, grade one submission, then undo. The maximum stays, and the message says why.
      The same with a needed grade above the old maximum. *Automatic: matrix_test*
- [ ] TP-84 Hide an activity in the matrix, hide its section on the course page, then undo. The activity stays hidden, also for a
      learner who knows its address. *Automatic: matrix_test*
- [ ] TP-85 Change completion from "viewed" to "by hand", tick it as a learner, then undo. The tick is still there.
      *Automatic: matrix_test*
- [ ] TP-86 Set completion to "has a grade" for an assignment with a grade. After cron it is completed for this learner.
      *Automatic: matrix_test*

## Managers

- [ ] TP-90 `sptmanager` sees only courses of the own category, also after changing `categoryid` in the address.
- [ ] TP-91 Take away `tool/semesterprep:audit` in one subcategory. Its courses disappear from the list and the download.
      *Automatic: portfolio_test*
- [ ] TP-92 Profile of a category: it counts there and below, not elsewhere. *Automatic: profile_test*
- [ ] TP-93 `sptmanager` cannot open *Academic calendars*.
- [ ] TP-94 Switch on reminders and run the task twice. Each teacher of a course below the needed score gets one message, not two.
      Suspended accounts get none. *Automatic: nudge_test*
- [ ] TP-97 Same time zone, a course that starts on 2 November 2026. A reminder of 20 October says "Days left: 13".
      *Automatic: nudge_test*
- [ ] TP-95 Course named "Cell Biology & Genetics": the name is right in the message, the subject and the download.
- [ ] TP-96 Course named `<img src="x">`: the HTML and the PDF file show the name as text. *Automatic: portfolio_test*

```bash
php admin/cli/scheduled_task.php --execute='\tool_semesterprep\task\preterm_nudge_task'
php admin/cli/adhoc_task.php --execute --classname='\tool_semesterprep\task\async_link_audit_task'
```

## Failures

- [ ] TP-100 Stop the web server, then save the matrix. The page says that there was no answer and keeps the cells.
- [ ] TP-101 The same with error 503, and with a server that does not answer at all (message after two minutes).
- [ ] TP-102 Log out in another tab, then save. The page says that the session has ended. Log in again in the other tab, come back
      and save.
- [ ] TP-107 As TP-102, but another person logs in in the other tab. The matrix is not saved in the name of this person.
      *Automatic: request.test.mjs*
- [ ] TP-108 Switch the network off on *History* and press *Undo*. The question comes, then a message that the server did not answer.
      *Automatic: pages.test.mjs*
- [ ] TP-109 Run the task for completion twice, with an activity deleted in between. The result is the same. *Automatic: matrix_test*
- [ ] TP-103 Take the right to edit away while the matrix is open, then save. The missing right is named and nothing is changed.
- [ ] TP-104 Uninstall the plugin: its tables and settings are gone, the courses stay as they are.
- [ ] TP-105 Delete a course that was checked and changed: nothing of it is left in the tables. *Automatic: cleanup_test*
- [ ] TP-106 Export and delete the data of `sptteacher` with the privacy tool. *Automatic: privacy_test*

## Appearance

- [ ] TP-120 All pages at 390, 768, 1366 and 1920 pixels, light and dark (Moodle 5.3): no text cut off, columns in line.
- [ ] TP-121 Support page: each button opens the right form, with the versions filled in.
- [ ] TP-122 With a screen reader: score, state of each rule and messages after saving are read out.

## Real test

The trial that is described under *Quality* in the [README](../README.md), written down so that it can be repeated.

1. Install the plugin on Moodle 4.5, 5.0 and 5.3 and create the test data with 120 small courses and 500 activities in BIG.
2. Open each page as `sptstudent1`, `sptassistant`, `sptteacher`, `sptmanager` and administrator. The rights are as in the table of
   capabilities, also for addresses typed by hand and for downloads.
3. Go through the cases for dates, matrix and undo with BIO101 and BIG in Chrome and Firefox.
4. Cause the failures TP-100 to TP-102 and TP-63.
5. Run the tasks for links and reminders.
6. Look at the log of PHP and the console of the browser. Both have to be free of messages of this plugin.

Limits for a pass: pages of BIG open in less than 5 seconds, a change of 500 cells takes less than 30 seconds, and the number of
database queries of a page does not grow with the number of activities once the caches are filled.

Measured with version 1.0.0 on 31 December 2026: Moodle 5.3 with PostgreSQL 17 and PHP 8.3 in a container on a computer with 10
cores, caches filled, one person at a time.

| What | Figure |
| --- | --- |
| Pages of BIG (500 activities) | 0.7 to 1.4 seconds |
| Check of BIG | about 1 second |
| Hide all 500 activities of BIG | 7.0 seconds |
| Undo this | 5.0 seconds |
| Database queries of a page | 2 to 14, the same for BIO101 and BIG |
| Most memory of a page | 43 MB |
| Reminders for the small courses | 57 messages in the first run, none in the second |
| Address of a server that never answers | given up after 15 seconds |

## Tracing a fault

- *Site administration > Reports > Logs*, component *Semester Prep*: checks, changes and undone changes with their person.
- *Site administration > Server > Tasks > Task logs*: classes `async_link_audit_task`, `completion_task`, `preterm_nudge_task`, `cleanup_task`.
- Table `tool_semesterprep_links`: last state of each address. *Ask again for addresses that did not work* ignores stored faults.
- Table `tool_semesterprep_snapshots`: one row for each change.
- A check stays at *Being checked*: cron does not run, or the task failed. After two hours the page offers a new check.
- Links are "not checked": the site blocks the address under *Site administration > General > Security > HTTP security*.

A report of a fault needs the versions of plugin, Moodle, PHP and database, the steps, and the messages with debugging on.
