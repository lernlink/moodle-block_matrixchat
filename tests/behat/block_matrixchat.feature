@block @block_matrixchat
Feature: Course chat block states
  In order to chat with course participants
  As a user
  I need to see the course chat block in the right state

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname   |
      | teacher1 | Tina      | Teacher    |
      | student1 | Sam       | Student    |
      | student2 | Sue       | Student    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "blocks" exist:
      | blockname  | contextlevel | reference | pagetypepattern | defaultregion |
      | matrixchat | Course       | C1        | course-view-*   | side-pre      |

  Scenario: Teachers get a configuration hint when the course has no Matrix room
    When I am on the "C1" "Course" page logged in as "teacher1"
    Then I should see "This course has no Matrix chat room yet" in the "My chat" "block"

  Scenario: Students do not see the block when the course has no Matrix room
    When I am on the "C1" "Course" page logged in as "student1"
    Then "My chat" "block" should not exist

  Scenario: A participant without a Matrix account is told the chat is being set up
    Given the Matrix communication provider is configured with a fake homeserver
    And the following Matrix course rooms exist:
      | course | roomid             | roomname    |
      | C1     | !room1:example.org | Course chat |
    When I am on the "C1" "Course" page logged in as "student2"
    Then I should see "The chat is being set up" in the "My chat" "block"

  Scenario: Administrators who are not enrolled never see the room content
    Given the Matrix communication provider is configured with a fake homeserver
    And the following Matrix course rooms exist:
      | course | roomid             | roomname    |
      | C1     | !room1:example.org | Course chat |
    When I am on the "C1" "Course" page logged in as "admin"
    Then I should see "only available to enrolled participants" in the "My chat" "block"
    And "Write a message" "field" should not exist in the "My chat" "block"

  @javascript
  Scenario: A participant sees the chat shell and an error when the homeserver is unreachable
    Given the Matrix communication provider is configured with a fake homeserver
    And the following Matrix course rooms exist:
      | course | roomid             | roomname    |
      | C1     | !room1:example.org | Course chat |
    And the following users have Matrix accounts:
      | user     | matrixuserid          |
      | student1 | @student1:example.org |
    When I am on the "C1" "Course" page logged in as "student1"
    Then I should see "Course chat" in the "My chat" "block"
    And "Write a message" "field" should exist in the "My chat" "block"
    And "Attach an image or file" "button" should exist in the "My chat" "block"
    And "Toggle emoji picker" "button" should exist in the "My chat" "block"
    And I should see "The chat server cannot be reached" in the "My chat" "block"
    And "Try again" "button" should exist in the "My chat" "block"

  @javascript
  Scenario: Participants without the upload capability get no attachment buttons
    Given the Matrix communication provider is configured with a fake homeserver
    And the following Matrix course rooms exist:
      | course | roomid             | roomname    |
      | C1     | !room1:example.org | Course chat |
    And the following users have Matrix accounts:
      | user     | matrixuserid          |
      | student1 | @student1:example.org |
    And the following "permission overrides" exist:
      | capability              | permission | role    | contextlevel | reference |
      | block/matrixchat:upload | Prohibit   | student | Course       | C1        |
    When I am on the "C1" "Course" page logged in as "student1"
    Then "Write a message" "field" should exist in the "My chat" "block"
    And "Attach an image or file" "button" should not exist in the "My chat" "block"
    And "Toggle emoji picker" "button" should exist in the "My chat" "block"

  @javascript
  Scenario: Participants switch the notifications about the course chat off and on
    Given the Matrix communication provider is configured with a fake homeserver
    And the following Matrix course rooms exist:
      | course | roomid             | roomname    |
      | C1     | !room1:example.org | Course chat |
    And the following users have Matrix accounts:
      | user     | matrixuserid          |
      | student1 | @student1:example.org |
    And I am on the "C1" "Course" page logged in as "student1"
    When I click on "Notify me about new messages in this chat" "button" in the "My chat" "block"
    Then I should see "Notifications about this chat are off."
    And "button[data-action='toggle-notifications'][aria-pressed='false']" "css_element" should exist in the "My chat" "block"
    And I reload the page
    And "button[data-action='toggle-notifications'][aria-pressed='false']" "css_element" should exist in the "My chat" "block"
    And I click on "Notify me about new messages in this chat" "button" in the "My chat" "block"
    And I should see "You will be notified about new messages in this chat."
    And "button[data-action='toggle-notifications'][aria-pressed='true']" "css_element" should exist in the "My chat" "block"

  Scenario: The notification switch is hidden when the site sends no chat notifications
    Given the Matrix communication provider is configured with a fake homeserver
    And the following Matrix course rooms exist:
      | course | roomid             | roomname    |
      | C1     | !room1:example.org | Course chat |
    And the following users have Matrix accounts:
      | user     | matrixuserid          |
      | student1 | @student1:example.org |
    And the following config values are set as admin:
      | notificationsenabled | 0 | block_matrixchat |
    When I am on the "C1" "Course" page logged in as "student1"
    Then "Notify me about new messages in this chat" "button" should not exist in the "My chat" "block"

  @javascript
  Scenario: The block title can be changed per instance
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I turn editing mode on
    And I configure the "My chat" block
    And I set the field "Block title" to "Kursraum"
    And I press "Save changes"
    Then "Kursraum" "block" should exist

  @javascript
  Scenario: The height a participant gives the message area is remembered until the height setting changes
    Given the Matrix communication provider is configured with a fake homeserver
    And the following Matrix course rooms exist:
      | course | roomid             | roomname    |
      | C1     | !room1:example.org | Course chat |
    And the following users have Matrix accounts:
      | user     | matrixuserid          |
      | student1 | @student1:example.org |
    And I am on the "C1" "Course" page logged in as "student1"
    And the message area of the chat should be 520 pixels high
    When I drag the message area of the chat to a height of 300 pixels
    And I reload the page
    Then the message area of the chat should be 300 pixels high
    # A new height in the block settings applies to everybody again.
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I turn editing mode on
    And I configure the "My chat" block
    And I set the field "Height of the message area" to "400px"
    And I press "Save changes"
    And I am on the "C1" "Course" page logged in as "student1"
    And the message area of the chat should be 400 pixels high
    And I forget the chat heights stored in the browser
