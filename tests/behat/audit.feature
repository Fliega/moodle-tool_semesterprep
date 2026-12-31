@tool @tool_semesterprep
Feature: Check whether a course is ready for the term
  In order to start the term without broken content
  As a teacher
  I need to see what is wrong and where I can repair it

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
      | activity | name    | course | section | content                                            |
      | page     | Welcome | C1     | 1       | <h2>Plan</h2><p>Fall 2020</p><img src="map.png">   |

  @javascript @accessibility
  Scenario: A teacher checks a course, repairs a fault and checks again
    Given the following "tool_semesterprep > profiles" exist:
      | name        | rules             | isdefault |
      | Short check | imagealt,pastyear | 1         |
    When I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Semester Prep" in current page administration
    Then I should see "Check the course to see what is left to do."
    And I press "Check now"
    And I should see "The course was checked."
    And I should see "Not ready yet"
    And I should see "0 %"
    And I should see "Findings: 1" in the "Images without a description" "tool_semesterprep > rule"
    And the page should meet accessibility standards
    And I click on "Images without a description" "text" in the "Images without a description" "tool_semesterprep > rule"
    And I click on "Welcome" "link" in the "Images without a description" "tool_semesterprep > rule"
    And I set the field "Page content" to "<h2>Plan</h2><p>See the map.</p>"
    And I press "Save and return to course"
    And I am on the "C1" "tool_semesterprep > Overview" page
    And I press "Check now"
    And I should see "Ready for the term"
    And I should see "Everything was passed. Nothing is left to do."

  Scenario: Only teachers find the page in the menu of the course
    When I am on the "C1" "Course" page logged in as "student1"
    Then I should not see "Semester Prep"
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I should see "Semester Prep"
