@mod @mod_studynote @javascript
Feature: Review the notes that learners share
  In order to help learners think
  As a teacher
  I need prompts, a review queue and grades

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
      | ben      | Ben       | Carter   | ben@example.com |
      | tom      | Tom       | Teacher  | tom@example.com |
    And the following "courses" exist:
      | fullname            | shortname | enablecompletion |
      | Distributed systems | C1        | 1                |
    And the following "course enrolments" exist:
      | user | course | role           |
      | ada  | C1     | student        |
      | ben  | C1     | student        |
      | tom  | C1     | editingteacher |
    And the following "activities" exist:
      | activity  | course | section | name     | idnumber | grade | completion | completionshared |
      | page      | C1     | 1       | Raft     | raft     |       | 0          |                  |
      | studynote | C1     | 0       | Notebook | notebook | 100   | 2          | 1                |

  Scenario: A teacher writes a prompt from the drawer
    Given I am on the "Raft" "page activity" page logged in as "tom"
    And I open the study notebook
    And I should see "There is no prompt for this activity."
    When I click on "Add prompt" "link"
    And I set the field "Reflection prompt" to "Compare Raft with Paxos."
    And I press "Save changes"
    Then I should see "The prompt was saved."
    And I should see "Compare Raft with Paxos."
    And I am on the "Raft" "page activity" page logged in as "ada"
    And I open the study notebook
    And I should see "Compare Raft with Paxos." in the "prompt" "mod_studynote > Region"

  @accessibility
  Scenario: Feedback and grade reach the learner, private drafts stay private
    Given the following "mod_studynote > notes" exist:
      | studynote | user | activity | content            | isshared |
      | notebook  | ada  | raft     | Shared by Ada      | 1        |
      | notebook  | ada  | raft     | Secret of Ada      | 0        |
      | notebook  | ben  | raft     | Shared by Ben      | 1        |
    And I am on the "Notebook" "studynote activity" page logged in as "tom"
    And I should see "Shared by Ada"
    And I should see "Shared by Ben"
    And I should not see "Secret of Ada"
    And the "review" "mod_studynote > Region" should meet accessibility standards
    When I set the field "Learner" to "Ada Lovelace"
    And I press "Filter"
    Then I should not see "Shared by Ben"
    And I set the field "Your feedback" to "Explain the term as well."
    And I press "Save feedback"
    And I should see "Feedback saved"
    And I set the field "Grade Ada Lovelace" to "85"
    And I press "Save grade"
    And I should see "Grade saved"
    And I set the field "Grade Ada Lovelace" to "101"
    And I press "Save grade"
    And I should see "This grade is outside of the allowed range."
    And I am on the "Notebook" "studynote activity" page
    And I should not see "Shared by Ada"
    And I am on the "Notebook" "studynote activity" page logged in as "ada"
    And I should see "Explain the term as well."
    And I should see "85"
    And I should see "Secret of Ada"
    And I should not see "Shared by Ben"

  Scenario: Sharing a note completes the activity
    Given the following "mod_studynote > notes" exist:
      | studynote | user | activity | content       |
      | notebook  | ada  | raft     | Ready to send |
    And I am on the "Notebook" "studynote activity" page logged in as "ada"
    And the "Share notes for grading: 1" completion condition of "Notebook" is displayed as "todo"
    When I click on "Share for grading" "button" in the "list" "mod_studynote > Region"
    And I should see "Make private"
    And I reload the page
    Then the "Share notes for grading: 1" completion condition of "Notebook" is displayed as "done"

  Scenario: A teacher adds a study notebook to a course
    Given I log in as "tom"
    When I add a studynote activity to course "C1" section "1" and I fill the form with:
      | Name | Second notebook |
    And I am on the "Second notebook" "studynote activity" page
    Then I should see "There are no shared notes that match the filter."

  Scenario: A teacher whose login has ended comes back to the prompt and not to an error
    Given the following "users" exist:
      | username      | firstname | lastname |
      | tobiasfernley | Tobias    | Fernley  |
    And the following "course enrolments" exist:
      | user          | course | role           |
      | tobiasfernley | C1     | editingteacher |
    And the following "user preferences" exist:
      | user          | preference | value    |
      | tobiasfernley | htmleditor | textarea |
    And I am on the "Raft" "page activity" page logged in as "tobiasfernley"
    And I open the study notebook
    And I click on "Add prompt" "link"
    And I open a tab named "Second" on the "Homepage" page
    And I log out
    And I switch to the main window
    When I set the field "Reflection prompt" to "Compare Raft with Paxos."
    And I press "Save changes"
    And I set the field "Username" to "tobiasfernley"
    And I set the field "Password" to "tobiasfernley"
    And I press "Log in"
    Then I should see "Reflection prompt for Raft"
    And I set the field "Reflection prompt" to "Compare Raft with Paxos."
    And I press "Save changes"
    And I should see "The prompt was saved."
