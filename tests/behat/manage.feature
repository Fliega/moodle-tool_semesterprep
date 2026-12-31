@tool @tool_semesterprep
Feature: Manage profiles, calendars and many courses
  In order to bring all courses into shape before the term
  As a manager
  I need profiles, calendars and an overview of all courses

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

  @javascript @accessibility
  Scenario: An administrator creates, uses and deletes a profile
    Given I am on the "tool_semesterprep > Audit profiles" page logged in as "admin"
    And the page should meet accessibility standards
    When I follow "New profile"
    And I press "Save changes"
    And I should see "New profile"
    And I set the field "Name" to "Short check"
    And I set the field "Score needed (%)" to "95"
    And I set the field "Default for the courses of this category and the categories below it" to "1"
    And the page should meet accessibility standards
    And I press "Save changes"
    Then I should see "Short check"
    And I am on the "C1" "tool_semesterprep > Overview" page
    And the field "Audit profile" matches value "Short check"
    And I am on the "tool_semesterprep > Audit profiles" page
    And I click on "Delete" "button" in the "Short check" "tool_semesterprep > entry"
    And I click on "Delete" "button" in the "Delete" "dialogue"
    And I should see "The profile was deleted."
    And I should not see "Short check"

  @javascript @accessibility
  Scenario: An administrator creates a calendar with a break
    Given I am on the "tool_semesterprep > Academic calendars" page logged in as "admin"
    When I follow "New calendar"
    And the page should meet accessibility standards
    And I set the field "Name" to "Spring 2027"
    And I set the field "First day of the term" to "2027-04-30"
    And I set the field "Last day of the term" to "2027-01-11"
    And I press "Save changes"
    And I should see "The term needs a first and a last day"
    And I set the field "First day of the term" to "2027-01-11"
    And I set the field "Last day of the term" to "2027-04-30"
    And I press "Save changes"
    Then I should see "Spring 2027"
    And I am on the "C1" "tool_semesterprep > Dates" page
    And the "Academic calendar" select box should contain "Spring 2027"

  @javascript @accessibility
  Scenario: An administrator checks the courses of the site in the background
    Given I am on the "tool_semesterprep > Courses" page logged in as "admin"
    And I set the field "Show" to "All courses"
    And I click on "Show" "button" in the ".semprep-bar" "css_element"
    And I should see "Not checked yet" in the "Cell Biology" "table_row"
    And the page should meet accessibility standards
    When I click on "Select Cell Biology" "checkbox"
    And I press "Check selected courses"
    And I should see "Checks scheduled: 1."
    And I should see "Being checked" in the "Cell Biology" "table_row"
    And I run all adhoc tasks
    And I reload the page
    Then I should see "ready" in the "Cell Biology" "table_row"

  @javascript @accessibility
  Scenario: The support page leads to the forms of the project
    Given I am on the "tool_semesterprep > Support" page logged in as "admin"
    Then I should see "Need a custom SIS/CRM integration, custom export format, or new feature? Submit a feature request or sponsorship inquiry on our GitHub repository."
    And "Request an integration" "link" should exist
    And the page should meet accessibility standards
