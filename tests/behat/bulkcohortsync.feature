@tool @tool_bulkcohortsync @javascript
Feature: Bulk cohort synchronisation and bulk course materials upload
  In order to save time configuring courses
  As a site administrator
  I need to bulk enrol cohorts across courses and upload course materials across categories

  Background:
    Given the following "categories" exist:
      | name           | category | idnumber |
      | Sync Term      | 0        | SYNCTERM |
      | Materials Term | 0        | MATTERM  |
    And the following "courses" exist:
      | fullname         | shortname | category |
      | Computer Science | CS101     | SYNCTERM |
      | Mathematics 101  | MAT101    | MATTERM  |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Alice     | Learner  | student1@example.com |
    And the following "cohorts" exist:
      | name       | idnumber | visible |
      | Batch 2026 | B2026    | 1       |
    And the following "cohort members" exist:
      | user     | cohort |
      | student1 | B2026  |
    And I log in as "admin"
    And I navigate to "Courses > Bulk Cohort Course Sync" in site administration

  Scenario: Bulk sync cohorts to selected courses via interactive web interface
    Given I should see "Sync Term"
    And I should see "Batch 2026"
    When I click on "//div[contains(concat(' ', normalize-space(@class), ' '), ' cat-header ')][contains(., 'Sync Term')]/*[not(contains(concat(' ', normalize-space(@class), ' '), ' cat-select-link '))][1]" "xpath_element"
    Then I should see "Computer Science"
    When I click on "//*[contains(concat(' ', normalize-space(@class), ' '), ' course-item ')][contains(., 'CS101')]//input[@type='checkbox']" "xpath_element"
    And I click on "//*[contains(concat(' ', normalize-space(@class), ' '), ' cohort-item ')][contains(., 'B2026')]//input[@type='checkbox']" "xpath_element"
    Then I should see "1" in the "#courses-counter" "css_element"
    And I should see "1" in the "#cohorts-counter" "css_element"
    When I click on "//button[contains(concat(' ', normalize-space(@class), ' '), ' sync-btn ') and contains(., 'Sync Cohorts to Courses')]" "xpath_element"
    Then I should see "Batch 2026" in the ".log-container" "css_element"
    And I should see "Computer Science" in the ".log-container" "css_element"
    And I am on the "Computer Science" "enrolled users" page
    And I should see "Alice Learner" in the "participants" "table"

  @_file_upload
  Scenario: Upload files and URLs in bulk to courses in a category
    Given I click on "Bulk Course Materials" "link"
    When I set the field "Select Category:" to "Materials Term"
    Then I should see "Mathematics 101 (MAT101)"
    When I expand all fieldsets
    And I set the field "Material Title" to "Week 1 Syllabus"
    And I upload "admin/tool/bulkcohortsync/tests/fixtures/sample_syllabus.txt" file to "Upload File" filemanager
    And I set the field "URL Link" to "https://example.com/week1"
    And I press "Upload & Apply Materials in Bulk"
    Then I should see "Week 1 Syllabus" in the ".log-container" "css_element"
    And I am on the "MAT101" "Course" page
    And I should see "Week 1 Syllabus"
    And I should see "Week 1 Syllabus (Link)"
