# Listing for the Moodle Marketplace

## Name

Semester Prep: course rollover, dates and course checks

## Short summary

Course rollover for Moodle: move all dates of a copied course to the new term and around holidays, find broken links and accessibility faults, edit many activities on one page, and undo it. For teachers and managers, Moodle 4.5 to 5.3.

## Description

15 February 2027 is a Monday. In the United States it is also Presidents' Day, and nobody will be there to hand in an essay.

You notice such things late when you copy a course from last term. The dates have to move, all of them, and some land on a holiday. Semester Prep does this for you and finds other leftovers too. It adds a page to every Moodle course, for teachers who prepare their course and for managers who look after many.

**Moving one course**

The old course began on 7 September 2026, the new one begins on 11 January 2027. That is 18 weeks. The essay was due on Monday, 12 October, so it would now be due on 15 February.

But you chose the calendar for spring, and the holiday is in it. So the preview says 22 February, with the name of the holiday beside it. A report that would be due on Friday, 19 March, in the middle of spring break, moves to 26 March. If you prefer the first day after the break, or want to leave dates where they are, choose that instead.

You see every old and new date before anything happens, and you can take single ones out. Then press Move dates. If it was wrong, open the history and undo it. What a colleague has changed in the meantime stays as it is.

**What else came along with the copy?**

A dead link, perhaps, and a page that says "Welcome to Fall 2026". The check looks for such things with 13 rules: broken links, pictures without a description, headings in the wrong order, empty sections, hidden activities with a due date and some more. You get a score and see what to repair first. The plugin does not rewrite your texts. Each finding takes you to the place where you can.

**Thirty activities, one page**

On the course matrix you see the visibility, completion, late work and maximum grade of all activities. You can set a value in many rows and save once. If something must not be changed, for example a maximum grade when there are grades already, the cell tells you why.

**If you look after a whole faculty**

You get a list of courses with their scores. Teachers can be reminded 14, 7 and 3 days before the start if their course is not ready. This is off after the installation, and I would leave it off until you have looked at the first results yourself.

**Dates it does not move**

Exceptions for single students or groups stay where they are; the preview says how many there are. Activities from additional plugins move only if their plugin tells Semester Prep about its dates. The usual activities of Moodle are covered, from assignment and quiz to BigBlueButton.

Names of terms are recognised in English. For other languages, add the words in the settings. And some websites refuse automatic requests, so a link may be reported although it opens for you.

The accessibility rules find common faults. They do not replace a person who checks the course.

**Starting before the next term**

1. Install the plugin and check that cron runs. It is needed for links and reminders.
2. Enter the holidays under Site administration > Courses > Semester Prep > Academic calendars. Only a manager for the whole site can do this.
3. Open a course and choose Semester Prep in its menu, under More.

It does not depend on any other plugin. I tried it with a course of 500 activities, in Chrome and Firefox, but not on real phones or with a screen reader.

**Requests to other websites, and names it stores**

To test a link, your server opens the address. The other website sees your server, not your students. The plugin remembers who started a check, who changed something and who got a reminder. This can be exported and deleted through the Privacy API.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Semester Prep. The dates are old. The holidays are new. Three dates of autumn 2026 move to spring 2027. Two of them would fall on Presidents' Day and into the spring break, and move one week further.
2. The check of a course before the term: 17.9 percent ready, with a list of findings such as broken links and images without a description.
3. All dates of a course on one page, the old one beside the new one for the next term. A date on a public holiday is marked.
4. The course matrix: visibility, completion, late work and maximum grade of all activities in one table. Changed cells are marked before saving.
5. All courses at a glance with their readiness in percent, so that one sees which ones still need work.

## Tags

course rollover, semester, date shift, due dates, link checker, accessibility, bulk edit, course audit

## Links

- Source code: https://github.com/Fliega/moodle-tool_semesterprep
- Documentation: https://github.com/Fliega/moodle-tool_semesterprep#readme
- Issue tracker: https://github.com/Fliega/moodle-tool_semesterprep/issues
