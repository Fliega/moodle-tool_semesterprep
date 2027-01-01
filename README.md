<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Semester Prep. The dates are old. The holidays are new. Three dates of autumn 2026 move to spring 2027. Two of them would fall on Presidents' Day and into the spring break, and move one week further."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-tool_semesterprep/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md#usage"><img src="docs/images/button-usage.svg" width="118" alt="First check"></a>
<a href="docs/reference.md#for-developers"><img src="docs/images/button-developers.svg" width="150" alt="For developers"></a>
</p>

You copied the course from last term. Its 79 dates came along, and so did a dead link and a page that says "Welcome to Fall
2026". Semester Prep adds one page to each course of Moodle 4.5 to 5.3 where you put this right before learners find it.

1. **Check.** 13 rules look at links, accessibility, structure and dates. You get a score, and what to repair first. Texts are not
   rewritten: each finding leads to the place where you change it.
2. **Move.** Enter the new first day and choose the calendar of the term. The preview shows every old and new date, and you can leave
   out single ones.
3. **Undo**, if it was wrong. Every change is in the history. What somebody has changed since then stays as it is.

<img src="docs/screenshots/dates.png" alt="Preview of new dates. A reminder moves to 22 February instead of 15 February, with the note Presidents' Day">

<details>
<summary><b>The settings of all activities on one page</b></summary>

<br>

The course matrix shows visibility, completion, late work and maximum grade of all activities. Set one value in many rows and
save everything together. A cell that must not be changed says why, for example because there are grades already.

</details>

<details>
<summary><b>Many courses at once</b>, for managers</summary>

<br>

A list shows how ready the courses of a category are. Profiles decide which rules count and which score is needed. Teachers can
get a reminder 14, 7 and 3 days before the start if their course is below it; reminders are off after the installation.

</details>

<details>
<summary><b>What stays behind</b>: exceptions for single people, and dates of plugins it does not know</summary>

<br>

- The preview says how many exceptions of dates there are for people and groups. They are not moved.
- Dates of other activity plugins move only if the plugin [names them](docs/reference.md#for-developers).
- Names of terms are recognised in English. Add those of your language in the settings.
- Some sites refuse automatic requests, so a link can be reported although it opens in a browser.
- The accessibility rules find typical faults. They do not replace an audit by a person.

</details>

**Install:** upload the ZIP under *Site administration > Plugins > Install plugins* (folder `admin/tool/semesterprep`, from Moodle
5.1 `public/admin/tool/semesterprep`). Cron has to run for links and reminders. The page is in the course menu under *More*.

## Quality

<details>
<summary>142 unit tests, and a course with 500 activities. Not tried on real phones, with a screen reader, or by many people at once.</summary>

<br>

| What | How much (version 1.0.1; rows marked * are from 1.0.0) |
|---|---|
| Unit tests | 142 tests with 3,734 checks, on Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 12 scenarios with 202 steps in Chrome on Moodle 4.5 and 5.3, with accessibility checks; in Firefox with version 1.0.0 |
| JavaScript tests | 26 tests in Node.js 22, among them an ended login and changes during saving |
| Security * | every page, web service, task and download checked for rights, foreign rows, escaping, requests to the own network and very large input |
| Load * | 500 activities: pages open in 0.7 to 1.4 seconds, hiding all takes 7 seconds, undoing it 5 seconds |
| Outages * | server refuses, answers with 502 or 503, or does not answer; ended session; two tabs that change the same cell |
| Appearance * | 390 to 1920 pixels wide, light and dark |

Each security fault that was found has a test of its own. The [test plan](docs/TEST_PLAN.md) lets you repeat all of it on your
own site.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty
