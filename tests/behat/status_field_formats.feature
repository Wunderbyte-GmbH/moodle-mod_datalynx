@mod @mod_datalynx @javascript
Feature: Status field formats save the status of an entry hidden in a form
  In order to have entries that others see only after their final submission
  As a teacher
  I need forms that save an entry as draft or as final submission without showing the switch

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | 1        | student1@example.com |
      | student2 | Student   | 2        | student2@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
      | student2 | C1     | student |
    And the following "activities" exist:
      | activity | course | idnumber | name         |
      | datalynx | C1     | dl1      | Applications |
    And I log in as "admin"
    And I am on "Course 1" course homepage
    And I add to the "Applications" datalynx the following fields:
      | type | name  | description | param1 | param2 | param3 |
      | text | Title |             |        |        |        |
    # Step 1 of the form: the entry is a draft from its first save.
    And I add to "Applications" datalynx the view of "Grid" type with:
      | name        | Step 1 |
      | description | Step 1 |
    And I click on "Edit Step 1" "link"
    And I click on "View template" "link"
    # A leading "##" would be taken by the editor for a heading.
    And I set the "id_esection_editor" editor to " ##addnewentry## ##entries## "
    And I press "Save changes"
    And the "Step 1" view of "Applications" datalynx has the entry template "<div>Title: [[Datalynx field Title]] ##status:draft## ##edit##</div>"
    # The last step: saving it is the submission.
    And I add to "Applications" datalynx the view of "Grid" type with:
      | name        | Submit |
      | description | Submit |
    And the "Submit" view of "Applications" datalynx has the entry template "<div>Submit: [[Datalynx field Title]] ##status:final## ##edit##</div>"
    And I add to "Applications" datalynx the view of "Grid" type with:
      | name        | Overview |
      | description | Overview |
    And the "Overview" view of "Applications" datalynx has the entry template "<div>Overview: [[Datalynx field Title]] Status: ##status##</div>"
    And I log out

  Scenario: The entry is a draft after step 1 and visible to others after the submission
    Given I log in as "student1"
    And I open the "Step 1" view of "Applications" datalynx
    And I follow "Add a new entry"
    # The hidden format shows no switch.
    And "//input[@data-status-toggle='1']" "xpath_element" should not exist
    And I set the field with xpath "//input[@aria-label='Datalynx field Title']" to "My application"
    And I press "Save changes"
    And I open the "Overview" view of "Applications" datalynx
    And I should see "Overview: My application Status: Draft"
    And I log out
    When I log in as "student2"
    And I open the "Overview" view of "Applications" datalynx
    Then I should not see "My application"
    And I log out
    And I log in as "student1"
    And I open the "Submit" view of "Applications" datalynx
    And I click on the 1st entry "Edit" link
    And I press "Save changes"
    And I open the "Overview" view of "Applications" datalynx
    And I should see "Overview: My application Status: Final submission"
    And I log out
    And I log in as "student2"
    And I open the "Overview" view of "Applications" datalynx
    And I should see "Overview: My application"
