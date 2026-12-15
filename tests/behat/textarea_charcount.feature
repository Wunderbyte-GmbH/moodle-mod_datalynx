@mod @mod_datalynx @javascript
Feature: Character limit of a datalynx text area
  In order to write within the limit
  As a student
  I need to see how many characters are left while I type, and the limit is checked on save.

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | idnumber | name                   |
      | datalynx | C1     | 12345    | Datalynx Test Instance |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I add to the "Datalynx Test Instance" datalynx the following fields:
      | type     | name    | description | param1 | param2 | param3 | param9 | param10 |
      | textarea | Outline |             |        | 40     | 5      | 10     |         |
      | textarea | Notes   |             |        | 40     | 5      |        |         |
    And I add to "Datalynx Test Instance" datalynx the view of "Grid" type with:
      | name        | Gridview   |
      | description | Behat grid |
    And I follow "Set as default view"
    And I follow "Set as edit view"
    And I log out

  Scenario: The counter follows the text and saving beyond the limit is refused
    When I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Datalynx Test Instance"
    And I follow "Add a new entry"
    Then I should see "10 of 10 characters remaining."
    When I fill in the entry form fields
      | type     | name    | value  |
      | textarea | Outline | abc de |
    Then I should see "4 of 10 characters remaining."
    When I fill in the entry form fields
      | type     | name    | value        |
      | textarea | Outline | abcdefghijkl |
    Then I should see "2 characters too many. Maximum 10 characters."
    And the "aria-invalid" attribute of "//div[@data-field-name='Datalynx field Outline']//textarea" "xpath_element" should contain "true"
    And I should not see "characters remaining" in the "//div[@data-field-name='Datalynx field Notes']" "xpath_element"
    When I press "Save changes"
    Then I should see "Please use at most 10 characters (currently 12)."
    When I fill in the entry form fields
      | type     | name    | value      |
      | textarea | Outline | abcdefghij |
    Then I should see "0 of 10 characters remaining."
    When I press "Save changes"
    And I press "Continue"
    Then I should see "abcdefghij"
