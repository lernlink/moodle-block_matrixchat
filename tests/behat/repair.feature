@block @block_matrixchat
Feature: Recreate missing course rooms
  In order to get the course chats working again after the Matrix homeserver was replaced
  As an administrator
  I need a maintenance page that only acts on rooms the homeserver does not know

  Scenario: The page explains that Matrix is not configured
    Given I log in as "admin"
    When I navigate to "Plugins > Blocks > Matrix course chat: recreate missing rooms" in site administration
    Then I should see "Recreate missing course rooms"
    And I should see "The communication subsystem or the Matrix provider is not configured."
    And I should not see "Recreate missing rooms ("

  Scenario: The settings page links to the maintenance page
    Given I log in as "admin"
    When I navigate to "Plugins > Blocks > Course chat (Matrix)" in site administration
    And I follow "recreate missing course rooms"
    Then I should see "Recreate missing course rooms"

  Scenario: The settings page links to the settings of the Matrix provider
    Given the following config values are set as admin:
      | enablecommunicationsubsystem | 1 |
    And I log in as "admin"
    When I navigate to "Plugins > Blocks > Course chat (Matrix)" in site administration
    And I follow "Matrix communication provider"
    Then I should see "Homeserver URL"

  Scenario: Without the communication subsystem the settings page links to the page that enables it
    Given I log in as "admin"
    When I navigate to "Plugins > Blocks > Course chat (Matrix)" in site administration
    Then I should see "The communication subsystem is not enabled yet"
    And I follow "experimental settings"
    And I should see "Enable communication providers"
