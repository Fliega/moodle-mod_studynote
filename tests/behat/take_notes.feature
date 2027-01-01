@mod @mod_studynote @javascript
Feature: Take notes next to an activity
  In order to learn from what I read
  As a student
  I need a notebook on every page of the course

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ada      | Ada       | Lovelace | ada@example.com |
    And the following "courses" exist:
      | fullname            | shortname |
      | Distributed systems | C1        |
      | Empty course        | C2        |
    And the following "course enrolments" exist:
      | user | course | role    |
      | ada  | C1     | student |
      | ada  | C2     | student |
    And the following "activities" exist:
      | activity  | course | section | name       | idnumber | content                                                                    |
      | page      | C1     | 1       | Raft       | raft     | <p>When the leader heartbeat times out, followers become candidates.</p> |
      | page      | C2     | 1       | Lonely     | lonely   | <p>Nothing here</p>                                                        |
      | studynote | C1     | 0       | Notebook   | notebook |                                                                            |

  @accessibility
  Scenario: A note is saved by itself and is there on the next visit
    Given the following "mod_studynote > prompts" exist:
      | studynote | activity | prompttext               |
      | notebook  | raft     | Why are terms necessary? |
    And I am on the "Raft" "page activity" page logged in as "ada"
    When I open the study notebook
    Then I should see "Why are terms necessary?" in the "prompt" "mod_studynote > Region"
    And I should see "You have no notes here yet."
    And I set the field "Text of the note" to "<p>Terms order the leaders.</p>"
    And I should see "Saved and synced" in the "status" "mod_studynote > Region"
    And I should see "Terms order the leaders." in the "notes" "mod_studynote > Region"
    And I should see "Private draft" in the "notes" "mod_studynote > Region"
    And the ".mod-studynote-drawer .drawerheader" "css_element" should meet accessibility standards
    And the "notes" "mod_studynote > Region" should meet accessibility standards
    And the ".mod-studynote-footer" "css_element" should meet accessibility standards
    # The drawer stays open from page to page.
    And I reload the page
    And I should see "Terms order the leaders." in the "notes" "mod_studynote > Region"
    # A draft kept by the editor would come back as a second note.
    And the field "Text of the note" matches value ""
    And I click on "Edit" "button" in the "notes" "mod_studynote > Region"
    And I should see "You are editing an existing note."
    And I set the field "Text of the note" to "<p>Terms are a logical clock.</p>"
    And I should see "Terms are a logical clock." in the "notes" "mod_studynote > Region"
    And I should not see "Terms order the leaders." in the "notes" "mod_studynote > Region"
    And I press "Close notebook"
    And ".mod-studynote-drawer.show" "css_element" should not exist

  Scenario: Text that is not saved yet survives leaving the page
    Given I am on the "Raft" "page activity" page logged in as "ada"
    And I open the study notebook
    And I set the field "Text of the note" to "<p>Written in a hurry</p>"
    When I am on the "Notebook" "studynote activity" page
    # The request may arrive after the one for this page.
    And I reload the page
    Then I should see "Written in a hurry" in the "list" "mod_studynote > Region"

  Scenario Outline: The notebook and the course index stand beside the text
    Given I am on the "Raft" "page activity" page logged in as "ada"
    And I change window size to "<size>"
    When I open the study notebook
    Then the text of the page should be free
    And I click on "Close course index" "button"
    And the text of the page should be free

    Examples:
      | size      |
      | 1440x900  |
      | 1920x1080 |

  Scenario: Selected text becomes a quote
    Given I am on the "Raft" "page activity" page logged in as "ada"
    When I select the words "followers become candidates" on the page
    And I click on "Save quote to notebook" "button"
    Then I should see "followers become candidates" in the "quote" "mod_studynote > Region"
    And I should see "followers become candidates" in the "notes" "mod_studynote > Region"
    And I click on "Add new note" "button"
    And I should see "• Raft" in the "source" "mod_studynote > Region"
    And "quote" "mod_studynote > Region" should not be visible
    And I select the words "leader heartbeat" on the page
    And I click on "Quote selection" "button"
    And I should see "leader heartbeat" in the "quote" "mod_studynote > Region"
    And I click on "Remove quote" "button"
    And "quote" "mod_studynote > Region" should not be visible

  Scenario: The button for quotes keeps clear of the buttons of other plugins
    Given I am on the "Raft" "page activity" page logged in as "ada"
    And another plugin shows bars above and below selected text
    When I select the words "followers become candidates" on the page
    Then the button for quotes should be free
    And I click on "Save quote to notebook" "button"
    And I should see "followers become candidates" in the "quote" "mod_studynote > Region"

  Scenario: The button of the notebook lies below the open course index of a phone
    Given I log in as "ada"
    And I change window size to "390x844"
    And I am on the "Raft" "page activity" page
    When I click on "Open course index" "button"
    Then the button of the notebook should be covered
    And I click on "Close course index" "button"
    And I open the study notebook
    And I should see "You have no notes here yet."
    # The notebook lies above the dark layer behind it.
    And I press "Close notebook"
    And ".mod-studynote-drawer.show" "css_element" should not exist

  Scenario: A time stamp leads back to the position in a recording
    Given I am on the "Raft" "page activity" page logged in as "ada"
    And the page has a recording of "90" seconds at second "72"
    And I open the study notebook
    When I click on "Stamp time" "button"
    Then I should see "[01:12]" in the "notes" "mod_studynote > Region"
    And I move the recording to second "5"
    And I click on ".mod-studynote-meta .mod-studynote-stamp" "css_element"
    And the recording should be at second "72"

  Scenario: Notes are shared, taken back, turned into flashcards and deleted
    Given the following "mod_studynote > notes" exist:
      | studynote | user | activity | content             | quotedtext       |
      | notebook  | ada  | raft     | A timeout starts it | What starts it?  |
    And I am on the "Notebook" "studynote activity" page logged in as "ada"
    When I click on "Share for grading" "button" in the "list" "mod_studynote > Region"
    Then I should see "Shared for grading" in the "list" "mod_studynote > Region"
    And I click on "Make private" "button" in the "list" "mod_studynote > Region"
    And I should see "Private draft" in the "list" "mod_studynote > Region"
    And I click on "Make flashcard" "button" in the "list" "mod_studynote > Region"
    And I should see "Remove flashcard" in the "list" "mod_studynote > Region"
    And I click on "Study flashcards" "button" in the "page" "mod_studynote > Region"
    And I should see "What starts it?" in the "Study flashcards" "dialogue"
    And I should not see "A timeout starts it" in the "Study flashcards" "dialogue"
    And I click on "Show answer" "button" in the "Study flashcards" "dialogue"
    And I should see "A timeout starts it" in the "Study flashcards" "dialogue"
    And I click on "Repeat" "button" in the "Study flashcards" "dialogue"
    And I click on "Show answer" "button" in the "Study flashcards" "dialogue"
    And I click on "I knew it" "button" in the "Study flashcards" "dialogue"
    And I should see "You have studied all cards in this round." in the "Study flashcards" "dialogue"
    And I click on "Close" "button" in the "Study flashcards" "dialogue"
    And I click on "Study flashcards" "button" in the "page" "mod_studynote > Region"
    And I should see "No flashcard is due today."
    And I click on "Close" "button" in the "Study flashcards" "dialogue"
    And I click on "Delete" "button" in the "list" "mod_studynote > Region"
    And I click on "Delete" "button" in the "Delete" "dialogue"
    And I should see "You have no notes yet."

  Scenario: Courses without a notebook have no drawer, and AI is not offered without a provider
    Given I am on the "Lonely" "page activity" page logged in as "ada"
    And ".mod-studynote-toggle" "css_element" should not exist
    When I am on the "Raft" "page activity" page
    And I open the study notebook
    Then I should not see "Moodle AI study assistant"

  Scenario: A learner with a plain text area can write notes
    Given the following "user preferences" exist:
      | user | preference | value    |
      | ada  | htmleditor | textarea |
    And I am on the "Raft" "page activity" page logged in as "ada"
    And I open the study notebook
    When I set the field "Text of the note" to "Plain words"
    Then I should see "Plain words" in the "notes" "mod_studynote > Region"

  Scenario: Text that could not be stored is not given up when the page is left
    Given the following "user preferences" exist:
      | user | preference | value    |
      | ada  | htmleditor | textarea |
    And I am on the "Raft" "page activity" page logged in as "ada"
    And I open the study notebook
    And I set the field "Text of the note" to "First words"
    And I should see "First words" in the "notes" "mod_studynote > Region"
    When the page cannot reach the site
    And I set the field "Text of the note" to "Words without a connection"
    Then I should see "Not saved" in the "status" "mod_studynote > Region"
    And the browser should ask before the page is left

  Scenario: Two windows with the same note lose no text
    Given the following "user preferences" exist:
      | user | preference | value    |
      | ada  | htmleditor | textarea |
    And the following "mod_studynote > notes" exist:
      | studynote | user | activity | content   | isshared |
      | notebook  | ada  | raft     | Old words | 1        |
    And I am on the "Raft" "page activity" page logged in as "ada"
    And I open the study notebook
    And I click on "Edit" "button" in the "notes" "mod_studynote > Region"
    # The drawer is still open there.
    And I open a tab named "Second" on the "Raft" "page activity" page
    And I click on "Edit" "button" in the "notes" "mod_studynote > Region"
    And I set the field "Text of the note" to "Words of the second window"
    And I should see "Saved and synced" in the "status" "mod_studynote > Region"
    And I switch to the main window
    When I set the field "Text of the note" to "Words of the first window"
    Then I should see "Your text is now a private note of its own." in the "status" "mod_studynote > Region"
    And I should see "Words of the first window" in the "notes" "mod_studynote > Region"
    And I should see "Words of the second window" in the "notes" "mod_studynote > Region"

  Scenario: A note is saved after the login has ended and somebody has logged in again
    Given the following "users" exist:
      | username        | firstname | lastname    |
      | marybrindlewood | Mary      | Brindlewood |
    And the following "course enrolments" exist:
      | user            | course | role    |
      | marybrindlewood | C1     | student |
    And the following "user preferences" exist:
      | user            | preference | value    |
      | marybrindlewood | htmleditor | textarea |
    And I am on the "Raft" "page activity" page logged in as "marybrindlewood"
    And I open the study notebook
    And I open a tab named "Second" on the "Homepage" page
    And I log out
    And I switch to the main window
    When I set the field "Text of the note" to "Terms & leaders, n<3"
    Then I should see "You are no longer logged in." in the "status" "mod_studynote > Region"
    And the field "Text of the note" matches value "Terms & leaders, n<3"
    And I switch to "Second" tab
    And I log in as "marybrindlewood"
    And I switch to the main window
    # The notebook tries again every 10 seconds.
    And I wait "11" seconds
    And I should see "Saved and synced" in the "status" "mod_studynote > Region"
    And I reload the page
    And I should see "Terms & leaders" in the "notes" "mod_studynote > Region"
