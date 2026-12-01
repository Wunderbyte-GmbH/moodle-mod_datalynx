@mod @mod_datalynx @datalynx_rides @javascript
Feature: Search rides on the ride sharing board
  In order to find a ride that takes me where I want to go
  As a passenger
  I need the search of "Fahrt suchen" to list exactly the offers along my route and on my day

  # The rides are told apart by their departure time. The page loads its entries by AJAX
  # (mod_datalynx#345): the search must narrow those as well, also though the view forces its filter.
  # The places come from the test geocoder; the test router connects the stops in a straight line,
  # along which Baden lies 1.5 km off the route from Wien to Graz.
  Background:
    Given the following config values are set as admin:
      | router   | behat | mod_datalynx |
      | geocoder | behat | mod_datalynx |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "mod_datalynx > ride boards" exist:
      | course | variant       | name         |
      | C1     | fahrtenschein | Mitfahrbörse |
    And the following "users" exist:
      | username   | firstname | lastname  | email                  |
      | driver1    | Dora      | Driver    | driver1@example.com    |
      | passenger1 | Paul      | Passenger | passenger1@example.com |
    And the following "course enrolments" exist:
      | user       | course | role    |
      | driver1    | C1     | student |
      | passenger1 | C1     | student |
    And the following "mod_datalynx > rides" exist:
      | board        | driver     | from  | to   | days | time  | detour | type    |
      | Mitfahrbörse | driver1    | wien  | graz | 7    | 08:00 | 5      | offer   |
      | Mitfahrbörse | driver1    | wien  | graz | 14   | 12:45 | 5      | offer   |
      | Mitfahrbörse | driver1    | graz  | wien | 7    | 17:30 | 5      | offer   |
      | Mitfahrbörse | driver1    | baden | linz | 7    | 09:15 | 5      | offer   |
      | Mitfahrbörse | driver1    | wien  | graz | -1   | 10:30 | 5      | offer   |
      | Mitfahrbörse | passenger1 | wien  | graz | 7    | 06:45 | 5      | request |
    And I am on the "Mitfahrbörse" "datalynx activity" page logged in as "passenger1"
    And I follow "Fahrt suchen"

  Scenario: Without a search the page lists the upcoming offers only
    Then I should see "08:00" in the "[data-region='grid-view-browser']" "css_element"
    And I should see "12:45" in the "[data-region='grid-view-browser']" "css_element"
    And I should see "17:30" in the "[data-region='grid-view-browser']" "css_element"
    And I should see "09:15" in the "[data-region='grid-view-browser']" "css_element"
    # A ride in the past and a request never show.
    And I should not see "10:30" in the "[data-region='grid-view-browser']" "css_element"
    And I should not see "06:45" in the "[data-region='grid-view-browser']" "css_element"

  Scenario Outline: A search by route lists the offers in that direction, also where the passenger boards on the way
    When I click on "Search" "link" in the ".datalynx-customfilter" "css_element"
    And I set the following fields to these values:
      | Travelling from | <from>  |
      | Travelling to   | <to>    |
      | Within (km)     | 5 km    |
      | Travelling on   | <date>  |
    And I press "Search"
    Then I should see "<found>" in the "[data-region='grid-view-browser']" "css_element"
    And I should not see "<other1>" in the "[data-region='grid-view-browser']" "css_element"
    And I should not see "<other2>" in the "[data-region='grid-view-browser']" "css_element"
    And I should not see "<other3>" in the "[data-region='grid-view-browser']" "css_element"
    # Neither the ride in the past nor the request of the passenger.
    And I should not see "10:30" in the "[data-region='grid-view-browser']" "css_element"
    And I should not see "06:45" in the "[data-region='grid-view-browser']" "css_element"

    Examples:
      | from  | to   | date        | found | other1 | other2 | other3 |
      | Wien  | Graz | disabled    | 08:00 | 17:30  | 09:15  | 10:30  |
      | Wien  | Graz | disabled    | 12:45 | 17:30  | 09:15  | 10:30  |
      | Wien  | Graz | ##+7 days## | 08:00 | 12:45  | 17:30  | 09:15  |
      | Wien  | Graz | ##+14 days##| 12:45 | 08:00  | 17:30  | 09:15  |
      | Baden | Graz | disabled    | 08:00 | 17:30  | 09:15  | 10:30  |
      | Graz  | Wien | disabled    | 17:30 | 08:00  | 12:45  | 09:15  |
      | Baden | Linz | ##+7 days## | 09:15 | 08:00  | 12:45  | 17:30  |

  Scenario Outline: A search no offer goes along lists nothing
    When I click on "Search" "link" in the ".datalynx-customfilter" "css_element"
    And I set the following fields to these values:
      | Travelling from | <from>  |
      | Travelling to   | <to>    |
      | Within (km)     | 5 km    |
      | Travelling on   | <date>  |
    And I press "Search"
    Then I should see "There are no entries to display." in the "[data-region='grid-view-browser']" "css_element"
    And I should not see "08:00" in the "[data-region='grid-view-browser']" "css_element"
    And I should not see "12:45" in the "[data-region='grid-view-browser']" "css_element"
    And I should not see "17:30" in the "[data-region='grid-view-browser']" "css_element"
    And I should not see "09:15" in the "[data-region='grid-view-browser']" "css_element"

    Examples:
      | from | to   | date        |
      | Wien | Linz | disabled    |
      | Wien | Graz | ##+3 days## |
      | Linz | Baden| disabled    |
