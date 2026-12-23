@local @local_josler
Feature: Open the Josler settings and the Josler connection page
  In order to connect my Moodle site to Josler
  As an administrator
  I need to open the Josler settings and the Josler connection page

  Scenario: An administrator opens the Josler settings
    Given I log in as "admin"
    When I navigate to "Plugins > Local plugins > Josler > Josler settings" in site administration
    Then I should see "Environment"
    And I should see "Client ID"
    And I should see "Client secret"

  Scenario: An administrator opens the Josler connection page before anything is set
    Given I log in as "admin"
    When I navigate to "Plugins > Local plugins > Josler > Josler connection" in site administration
    Then I should see "Josler connection"
    And I should see "Not configured"
    And I should see "Enter the client ID and the client secret in the Josler settings first."
    And "Test connection" "button" should not exist
    And "Disconnect" "button" should not exist
