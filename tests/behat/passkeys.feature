@auth @auth_passkeys
Feature: Log in with a passkey instead of a password
  In order to log in without typing my password
  As a student
  I need to add a passkey to my account and log in with it

  Background:
    Given passkeys can be used on this site
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Sam       | Student  | student1@example.com |

  @javascript @accessibility
  Scenario: A student adds a passkey and logs in with it
    Given the browser has a passkey device
    And I log in as "student1"
    And I follow "Preferences" in the user menu
    And I follow "Passkeys"
    And I should see "No passkeys yet."
    And the page should meet accessibility standards
    And I set the field "Name" to "Work laptop"
    When I press "Add a passkey"
    Then I should see "Passkey \"Work laptop\" added."
    And I should see "Not used yet" in the "Work laptop" "table_row"
    And I log out
    And I visit "/login/index.php"
    And I click on "Passkey" "link"
    And I should see "Log in with a passkey"
    And the page should meet accessibility standards
    And I press "Use your passkey"
    And I follow "Preferences" in the user menu
    And I follow "Passkeys"
    And I should not see "Not used yet" in the "Work laptop" "table_row"

  Scenario: The login page offers passkeys
    When I visit "/login/index.php"
    And I click on "Passkey" "link"
    Then I should see "Log in with a passkey"
    And I should see "No passkey yet? Log in another way first"
    And "Use your passkey" "button" should exist

  Scenario: An admin removes the passkey of a lost phone
    Given the following "auth_passkeys > passkeys" exist:
      | user     | name      |
      | student1 | Old phone |
    And I log in as "admin"
    And I am on the passkeys page of "student1"
    And I should see "Only the account owner can add passkeys."
    And "Add a passkey" "button" should not exist
    When I click on "Remove" "link" in the "Old phone" "table_row"
    And I press "Remove"
    Then I should see "Passkey \"Old phone\" removed."
    And I should see "Sam Student has no passkeys."

  Scenario: Accounts outside the allowed methods cannot add passkeys
    Given the following config values are set as admin:
      | authmethods | email | auth_passkeys |
    And I log in as "student1"
    When I am on the passkeys page of "student1"
    Then I should see "You cannot add passkeys to this account."
    And "Add a passkey" "button" should not exist

  Scenario: People in a selected role have to add a passkey once their time is over
    Given the following "users" exist:
      | username | firstname | lastname |
      | manager1 | Mia       | Manager  |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And managers need a passkey within "0" days
    When I log in as "manager1"
    Then I should see "Your account needs a passkey. Add one to continue."
    And I am on site homepage
    And I should see "Your account needs a passkey. Add one to continue."
    And the following "auth_passkeys > passkeys" exist:
      | user     | name   |
      | manager1 | Laptop |
    And I follow "Preferences" in the user menu
    And I should see "Preferences" in the "region-main" "region"
    And I should not see "Your account needs a passkey"

  Scenario: People in a selected role are reminded while they still have time
    Given the following "users" exist:
      | username | firstname | lastname |
      | manager1 | Mia       | Manager  |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And managers need a passkey within "14" days
    When I log in as "manager1"
    Then I should see "Your account needs a passkey from"
    And I click on "Add a passkey" "link"
    And I should see "You can go on without one until"
