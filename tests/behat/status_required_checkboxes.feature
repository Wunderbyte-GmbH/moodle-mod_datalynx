@mod @mod_datalynx @javascript
Feature: A status format can require checkboxes saved in other views before the final submission
  In order to receive only applications whose earlier steps were completed
  As a teacher
  I need the final submission to be refused while a confirmation of an earlier step is not saved

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | 1        | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity | course | idnumber | name         |
      | datalynx | C1     | dl1      | Applications |
    And I log in as "admin"
    And I am on "Course 1" course homepage
    And I add to the "Applications" datalynx the following fields:
      | type     | name    | description | param1                | param2 | param3 |
      | text     | Title   |             |                       |        |        |
      | checkbox | confirm |             | I confirm the details |        |        |
    And the "Applications" datalynx has the following behaviors:
      | name      | visibleto                            | editableby                     | required |
      | b_confirm | manager,teacher,student,author,guest | manager,teacher,student,author | 1        |
    And the "Applications" datalynx has the following status formats:
      | name       | display | requirechecked | requiremessage                                    |
      | submission | switch  | confirm        | Please save the step with the confirmation first. |
    # Step 1: the entry is a draft from its first save.
    And I add to "Applications" datalynx the view of "Grid" type with:
      | name        | Step 1 |
      | description | Step 1 |
    And I click on "Edit Step 1" "link"
    And I click on "View template" "link"
    # A leading "##" would be taken by the editor for a heading.
    And I set the "id_esection_editor" editor to " ##addnewentry## ##entries## "
    And I press "Save changes"
    And the "Step 1" view of "Applications" datalynx has the entry template "<div>Title: [[Datalynx field Title]] ##status:draft## ##edit##</div>"
    # Step 2: the required confirmation.
    And I add to "Applications" datalynx the view of "Grid" type with:
      | name        | Step 2 |
      | description | Step 2 |
    And the "Step 2" view of "Applications" datalynx has the entry template "<div>Step 2: [[Datalynx field Title]] [[Datalynx field confirm|b_confirm]] ##edit##</div>"
    # The last step with the switch.
    And I add to "Applications" datalynx the view of "Grid" type with:
      | name        | Submit |
      | description | Submit |
    And the "Submit" view of "Applications" datalynx has the entry template "<div>Submit: [[Datalynx field Title]] ##status:submission## ##edit##</div>"
    And I add to "Applications" datalynx the view of "Grid" type with:
      | name        | Overview |
      | description | Overview |
    And the "Overview" view of "Applications" datalynx has the entry template "<div>Overview: [[Datalynx field Title]] Status: ##status##</div>"
    And I log out

  Scenario: The final submission is refused until the confirmation of step 2 is saved
    Given I log in as "student1"
    And I open the "Step 1" view of "Applications" datalynx
    And I follow "Add a new entry"
    And I set the field with xpath "//input[@aria-label='Datalynx field Title']" to "My application"
    And I press "Save changes"
    # Skip step 2 and open the last step in edit mode directly.
    When I open the "Submit" view of "Applications" datalynx
    And I click on the 1st entry "Edit" link
    And I set the field with xpath "//input[@type='checkbox' and contains(@name,'field_status_')]" to "1"
    And I press "Save changes"
    Then I should see "Please save the step with the confirmation first."
    And I open the "Overview" view of "Applications" datalynx
    And I should see "Overview: My application Status: Draft"
    # Complete step 2, then the submission works.
    And I open the "Step 2" view of "Applications" datalynx
    And I click on the 1st entry "Edit" link
    And I set the field with xpath "//input[@type='checkbox' and contains(@name,'field_') and not(contains(@name,'field_status_'))]" to "1"
    And I press "Save changes"
    And I open the "Submit" view of "Applications" datalynx
    And I click on the 1st entry "Edit" link
    And I set the field with xpath "//input[@type='checkbox' and contains(@name,'field_status_')]" to "1"
    And I press "Save changes"
    And I should not see "Please save the step with the confirmation first."
    And I open the "Overview" view of "Applications" datalynx
    And I should see "Overview: My application Status: Final submission"
