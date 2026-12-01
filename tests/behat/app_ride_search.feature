@mod @mod_datalynx @datalynx_rides @app @javascript
Feature: Search rides on the ride sharing board in the Moodle App
  In order to find a ride on my phone
  As a passenger
  I need the search of "Fahrt suchen" in the app to list exactly the offers along my route

  # Runs in the Moodle App (local_moodleappbehat and an app container). The rides are told apart by
  # their departure time. The app looks up the typed addresses with the test geocoder; the test router
  # connects the stops in a straight line, along which Baden lies 1.5 km off the route from Wien to Graz.
  # The search by day is covered by ride_search.feature (web) and ride_search_app_test (app).
  Background:
    Given the following config values are set as admin:
      | router   | behat | mod_datalynx |
      | geocoder | behat | mod_datalynx |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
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

  Scenario: Search by route: the direction counts, boarding on the way is found, the ride type is fixed
    Given I entered the course "Course 1" as "passenger1" in the app
    And I press "Mitfahrbörse" in the app
    # "Fahrt suchen" is also the heading of its tile on the start page; the view menu is unambiguous.
    And I set the field "View" to "Fahrt suchen" in the app
    # The upcoming offers only: no ride in the past, no request.
    Then I should find "Showing 4 of 4 entries" in the app
    And I should find "Set by this page" in the app
    And I should find "Fahrtangebot" in the app
    But I should not find "10:30" in the app
    And I should not find "06:45" in the app

    When I set the field "Travelling from" to "Wien" in the app
    And I set the field "Travelling to" to "Graz" in the app
    And I press "Apply" in the app
    Then I should find "Showing 2 of 2 entries" in the app
    And I should find "08:00" in the app
    And I should find "12:45" in the app
    But I should not find "17:30" in the app
    And I should not find "09:15" in the app
    And I should not find "10:30" in the app
    And I should not find "06:45" in the app

    # The other direction.
    When I set the field "Travelling from" to "Graz" in the app
    And I set the field "Travelling to" to "Wien" in the app
    And I press "Apply" in the app
    Then I should find "Showing 1 of 1 entries" in the app
    And I should find "17:30" in the app
    But I should not find "08:00" in the app
    And I should not find "12:45" in the app

    # Boarding on the way: Baden lies on the route from Wien to Graz.
    When I set the field "Travelling from" to "Baden" in the app
    And I set the field "Travelling to" to "Graz" in the app
    And I press "Apply" in the app
    Then I should find "Showing 2 of 2 entries" in the app
    And I should find "08:00" in the app
    And I should find "12:45" in the app
    But I should not find "17:30" in the app
    And I should not find "09:15" in the app

    When I set the field "Travelling from" to "Baden" in the app
    And I set the field "Travelling to" to "Linz" in the app
    And I press "Apply" in the app
    Then I should find "Showing 1 of 1 entries" in the app
    And I should find "09:15" in the app
    But I should not find "08:00" in the app

    # No offer goes from Wien to Linz.
    When I set the field "Travelling from" to "Wien" in the app
    And I set the field "Travelling to" to "Linz" in the app
    And I press "Apply" in the app
    Then I should find "There are no entries to display." in the app
    And I should not find "08:00" in the app
    And I should not find "12:45" in the app
    And I should not find "17:30" in the app
    And I should not find "09:15" in the app

    When I press "Clear" in the app
    Then I should find "Showing 4 of 4 entries" in the app
