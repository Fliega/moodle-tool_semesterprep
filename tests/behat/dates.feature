@tool @tool_semesterprep
Feature: Move the dates of a course to a new term
  In order to reuse a course
  As a teacher
  I need to move all dates at once, around holidays, and undo it

  Background:
    Given the following "courses" exist:
      | fullname     | shortname | startdate                      | enddate                         | enablecompletion |
      | Cell Biology | C1        | ## 7 September 2026 00:00 ##   | ## 18 December 2026 23:59 ##    | 1                |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Ann       | Lee      |
      | student1 | Sam       | Moss     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | name   | course | section | duedate                       | cutoffdate                    |
      | assign   | Essay  | C1     | 1       | ## 12 October 2026 23:59 ##   | ## 14 October 2026 23:59 ##   |
      | assign   | Report | C1     | 1       | ## 26 October 2026 23:59 ##   | 0                             |
    And the following "tool_semesterprep > calendars" exist:
      | name        | start      | end        | breaks                                 |
      | Spring 2027 | 2027-01-11 | 2027-04-30 | Presidents Day:2027-02-15:2027-02-15   |

  @javascript @accessibility
  Scenario: A teacher moves the dates around a holiday and undoes it
    When I am on the "C1" "tool_semesterprep > Dates" page logged in as "teacher1"
    And I set the field "Academic calendar" to "Spring 2027"
    And the field "Date of the first day" matches value "2027-01-11"
    And I press "Preview"
    Then I should see "Days added: +126."
    And I should see "Presidents Day"
    And I should see "Monday, 22 February 2027, 11:59 PM"
    And the page should meet accessibility standards
    And I press "Move dates"
    And I click on "Move dates" "button" in the "Move dates" "dialogue"
    And I should see "The dates were moved. Values changed: 5."
    And I should see "Dates moved"
    And I am on the "Essay" "assign activity" page
    And I should see "Monday, 22 February 2027, 11:59 PM"
    And I am on the "C1" "tool_semesterprep > History" page
    And I press "Undo"
    And I click on "Undo" "button" in the "Undo" "dialogue"
    And I should see "The change was undone. Values put back: 5."
    And I am on the "Essay" "assign activity" page
    And I should see "Monday, 12 October 2026, 11:59 PM"

  @javascript
  Scenario: A teacher leaves out a date and moves by weeks
    When I am on the "C1" "tool_semesterprep > Dates" page logged in as "teacher1"
    And I set the field "Number" to "2"
    And I set the field "Unit" to "weeks"
    And I press "Preview"
    And I should see "Days added: +14."
    And I click on "Select all dates" "checkbox"
    And I press "Move dates"
    And I click on "Move dates" "button" in the "Move dates" "dialogue"
    And I should see "Nothing was selected."
    And I click on "Due date" "checkbox" in the "9 November 2026" "table_row"
    And I press "Move dates"
    And I should see "Dates that will be moved: 1."
    And I click on "Move dates" "button" in the "Move dates" "dialogue"
    Then I should see "Values changed: 1."

  Scenario: The preview works without JavaScript and names mistakes
    When I am on the "C1" "tool_semesterprep > Dates" page logged in as "teacher1"
    And I set the field "Date of the first day" to "2027-02-30"
    And I press "Preview"
    Then I should see "This is not a valid day."
    And I set the field "Date of the first day" to "2026-09-07"
    And I press "Preview"
    And I should see "There is nothing to move"
