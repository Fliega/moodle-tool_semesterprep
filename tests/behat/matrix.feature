@tool @tool_semesterprep
Feature: Change many activities in the course matrix
  In order to prepare a course quickly
  As a teacher
  I need to change the settings of many activities on one page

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
      | activity | name  | course | section | duedate                     | grade |
      | assign   | Essay | C1     | 1       | ## 12 October 2026 23:59 ## | 100   |
      | assign   | Talk  | C1     | 1       | ## 19 October 2026 23:59 ## | 100   |
      | page     | Notes | C1     | 1       | 0                           | 0     |

  @javascript @accessibility
  Scenario: A teacher fills several rows, saves and undoes it
    When I am on the "C1" "tool_semesterprep > Course matrix" page logged in as "teacher1"
    And I click on "Select Essay" "checkbox"
    And I click on "Select Notes" "checkbox"
    And I set the field "Visibility: Notes" to "Hidden"
    And I set the field "Set in selected rows" to "Never"
    And I click on "Set in selected rows" "button"
    Then I should see "Rows filled in: 1. Rows where this is not possible: 1."
    And I should see "Cells changed: 2"
    And I set the field "Maximum grade: Talk" to "40"
    And I should see "Cells changed: 3"
    And the page should meet accessibility standards
    And I press "Save changes"
    And I should see "Your changes were saved."
    And the field "Maximum grade: Talk" matches value "40"
    And the field "Late work: Essay" matches value "Never"
    And the field "Visibility: Notes" matches value "Hidden"
    And I am on the "C1" "tool_semesterprep > History" page
    And I press "Undo"
    And I click on "Undo" "button" in the "Undo" "dialogue"
    And I should see "The change was undone."
    And I am on the "C1" "tool_semesterprep > Course matrix" page
    And the field "Maximum grade: Talk" matches value "100"
    And the field "Visibility: Notes" matches value "Shown"

  @javascript
  Scenario: Impossible values are refused and explained, and changes can be discarded
    When I am on the "C1" "tool_semesterprep > Course matrix" page logged in as "teacher1"
    And I set the field "Visibility: Notes" to "Hidden"
    And I set the field "Maximum grade: Essay" to "12.5"
    And I press "Save changes"
    Then I should see "Nothing was saved."
    And I should see "This value is not possible here."
    And the field "Visibility: Notes" matches value "Hidden"
    And I press "Discard changes"
    And the field "Visibility: Notes" matches value "Shown"
    And the field "Maximum grade: Essay" matches value "100"
    And I should not see "Cells changed"
    And I set the field "Find activity" to "tal"
    And "Talk" "link" in the ".semprep-matrix" "css_element" should be visible
    And "Essay" "link" in the ".semprep-matrix" "css_element" should not be visible

  @javascript
  Scenario: The edits stay on the page when the login has ended
    When I am on the "C1" "tool_semesterprep > Course matrix" page logged in as "teacher1"
    And I set the field "Visibility: Notes" to "Hidden"
    And the session of "teacher1" ends beside Semester Prep
    And I press "Save changes"
    Then I should see "Your session has ended."
    And the field "Visibility: Notes" matches value "Hidden"
    And I should see "Cells changed: 1"
