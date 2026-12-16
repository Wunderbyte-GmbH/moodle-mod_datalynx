@mod @mod_datalynx @javascript
Feature: Edit rule availability conditions in the AJAX modal
  In order to build conditional event notification rules
  As a teacher
  I need to add a condition source field and have its comparison value widgets appear dynamically.

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | course | idnumber | name         |
      | datalynx | C1     | 12345    | RuleTest     |
    # Since Moodle 5.2 autocomplete suggestions open in a fixed-position popup; in the default window it
    # reaches below the viewport and clicks on its items are intercepted.
    And I change window size to "large"
    And I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I add to the "RuleTest" datalynx the following fields:
      | type     | name       | description | param1               | param2 | param3 |
      | text     | SourceText |             |                      |        |        |
      | checkbox | Choices    |             | myoption,otheroption |        |        |
    And I am on "Course 1" course homepage
    And I follow "RuleTest"
    And I click on ".nav-item [title='Manage']" "css_element"
    And I follow "Rules"
    And I click on "Dismiss this notification" "button"

  Scenario: Add a rule condition and have its operator/value widgets load dynamically
    When I set the field "Add a rule" to "Event notification"
    Then I should see "General"
    And I set the field "Name" to "TestRule"
    And I set the field "Entry updated" to "1"
    And I set the field "searchandor0" to "AND"
    And I set the field "searchfield0" to "Datalynx field SourceText"
    And I set the field "searchoperator0" to "equal"
    And I set the field with xpath "//div[contains(@id, 'fgroup_id_customsearcharr0')]//input[@type='text']" to "mycondition"
    And I open the autocomplete suggestions list with room below it
    And I click on "Datalynx field SourceText" item in the autocomplete list
    And I press "Save changes"
    And I follow "TestRule"
    And I should see "General"
    And I should see "Datalynx field SourceText" in the ".form-autocomplete-selection" "css_element"
    And I click on "span[id^='form_autocomplete_selection-']" "css_element" in the ".form-autocomplete-selection" "css_element"
    And I should not see "Datalynx field SourceText" in the ".form-autocomplete-selection" "css_element"
    # Typing narrows the suggestions: "Status" is further down the list, inside its own scroll area.
    And I set the field "Only trigger when these field values change" to "Status"
    And I press "Save changes"
    Then I should see "TestRule"
    And I follow "TestRule"
    Then I should see "General"
    Then I should see "Status" in the ".form-autocomplete-selection" "css_element"
    And the field "searchandor0" matches value "AND"
    And the field "searchfield0" matches value "Datalynx field SourceText"
    And the field "searchoperator0" matches value "equal"
    And the field with xpath "//div[contains(@id, 'fgroup_id_customsearcharr0')]//input[@type='text']" matches value "mycondition"

  Scenario: Add a checkbox "is exactly" rule condition and verify it persists
    When I set the field "Add a rule" to "Event notification"
    Then I should see "General"
    And I set the field "Name" to "CheckboxRule"
    And I set the field "Entry updated" to "1"
    And I set the field "searchandor0" to "AND"
    And I set the field "searchfield0" to "Datalynx field Choices"
    And I set the field "searchoperator0" to "exactly"
    And I click on "//div[contains(@id, 'fgroup_id_customsearcharr0')]//span[contains(@class, 'form-autocomplete-downarrow')]" "xpath_element"
    And I click on "myoption" item in the autocomplete list
    And I press "Save changes"
    Then I should see "CheckboxRule"
    And I follow "CheckboxRule"
    Then I should see "General"
    And the field "searchandor0" matches value "AND"
    And the field "searchfield0" matches value "Datalynx field Choices"
    And the field "searchoperator0" matches value "exactly"
    And I should see "myoption" in the "//div[contains(@id, 'fgroup_id_customsearcharr0')]" "xpath_element"
