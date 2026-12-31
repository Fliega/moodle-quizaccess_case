@mod @mod_quiz @quizaccess @quizaccess_case
Feature: Exhibit and questions side by side
  In order to read and answer without scrolling back and forth
  As a student
  I need the exhibit next to the questions

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tara      | Berg     | teacher1@example.com |
      | student1 | Ann       | Lee      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Nursing  | NUR301    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | NUR301 | editingteacher |
      | student1 | NUR301 | student        |
    And the following "activities" exist:
      | activity | name      | course | idnumber |
      | quiz     | Case exam | NUR301 | quiz1    |
    And the following "question categories" exist:
      | contextlevel    | reference | name  |
      | Activity module | quiz1     | Cases |
    And the following "questions" exist:
      | questioncategory | qtype     | name       | template | questiontext       |
      | Cases            | exhibit   | Case A & B | case     |                    |
      | Cases            | truefalse | Fluids     | true     | Restrict fluids?   |
      | Cases            | truefalse | Drug       | true     | Stop the thiazide? |
    And quiz "Case exam" contains the following questions:
      | question   | page | maxmark |
      | Case A & B | 1    | 0       |
      | Fluids     | 1    | 1       |
      | Drug       | 2    | 1       |

  @javascript
  Scenario: The line between exhibit and questions moves with the keyboard
    Given I am on the "Case exam" "quiz activity" page logged in as student1
    When I press "Attempt quiz"
    Then ".qacase-pane-left .qexh" "css_element" should exist
    And "[role=separator][aria-valuenow='50']" "css_element" should exist
    When I click on ".qacase-splitter" "css_element"
    And I press the right key
    Then "[role=separator][aria-valuenow='50']" "css_element" should not exist

  @javascript
  Scenario: A small screen shows one part at a time
    Given I am on the "Case exam" "quiz activity" page logged in as student1
    When I press "Attempt quiz"
    And I change window size to "390x844"
    Then I should see "years old"
    And I should not see "Restrict fluids?"
    When I click on "Questions" "button" in the ".qacase-panes" "css_element"
    Then I should see "Restrict fluids?"
    And I should not see "years old"

  @javascript
  Scenario: A teacher turns layout and watermark off for one quiz
    Given I am on the "Case exam" "quiz activity editing" page logged in as teacher1
    And I expand all fieldsets
    And I set the following fields to these values:
      | id_caseenabled   | 0 |
      | id_casewatermark | 0 |
    And I press "Save and display"
    When I am on the "Case exam" "quiz activity" page logged in as student1
    And I press "Attempt quiz"
    Then I should see "years old"
    And ".qacase-pane-left" "css_element" should not exist
    And ".qexh-watermark" "css_element" should not exist

  @javascript
  Scenario: Teachers see the reading report, learners do not
    Given user "student1" has attempted "Case exam" with responses:
      | slot | response |
      | 2    | True     |
      | 3    | True     |
    When I am on the "Case exam" "quiz activity" page logged in as student1
    Then I should not see "Reading report"
    When I am on the "Case exam" "quiz activity" page logged in as teacher1
    And I follow "Reading report"
    Then I should see "Finished attempts: 1"
    And I should see "Working time by question"

  @javascript @accessibility
  Scenario: Everybody can use the workspace
    Given I am on the "Case exam" "quiz activity" page logged in as student1
    When I press "Attempt quiz"
    Then the ".qacase" "css_element" should meet accessibility standards

  @javascript
  Scenario: A teacher reads the exhibit in the review, not its response history
    Given user "student1" has attempted "Case exam" with responses:
      | slot | response |
      | 2    | True     |
    And I am on the "Case exam > student1 > Attempt 1" "mod_quiz > Attempt review" page logged in as teacher1
    Then I should see "years old"
    And ".qacase-pane-left .history" "css_element" should not be visible
    And ".qacase-pane-left .comment" "css_element" should not be visible

  @javascript
  Scenario: A teacher links a passage to a question, and the learner finds it in the review
    Given user "student1" has attempted "Case exam" with responses:
      | slot | response |
      | 2    | True     |
      | 3    | False    |
    And I am on the "Case exam > student1 > Attempt 1" "mod_quiz > Attempt review" page logged in as teacher1
    When I click on "Use selected text as evidence" "button" in the "Restrict fluids?" "question"
    Then I should see "Select a passage in the exhibit first."
    When I select the passage "years old" in the exhibit
    And I click on "Use selected text as evidence" "button" in the "Restrict fluids?" "question"
    Then I should see "Evidence saved."
    When I am on the "Case exam > student1 > Attempt 1" "mod_quiz > Attempt review" page logged in as student1
    Then "Use selected text as evidence" "button" should not exist
    And "Show evidence" "button" should not exist in the "Stop the thiazide?" "question"
    When I click on "Show evidence" "button" in the "Restrict fluids?" "question"
    Then "//mark[contains(@class, 'qexh-evidence')][.='years old']" "xpath_element" should be visible

  @javascript
  Scenario: With separate groups a teacher reads only about the own group
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher2 | Sam       | Okoro    | teacher2@example.com |
      | teacher3 | Mia       | Lang     | teacher3@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | teacher2 | NUR301 | teacher |
      | teacher3 | NUR301 | teacher |
    And the following "groups" exist:
      | name   | course | idnumber | participation |
      | Ward 1 | NUR301 | w1       | 1             |
      | Choir  | NUR301 | choir    | 0             |
    And the following "group members" exist:
      | user     | group |
      | student1 | w1    |
      | teacher2 | w1    |
      | student1 | choir |
      | teacher3 | choir |
    And the following "role capability" exists:
      | role                          | teacher |
      | quizaccess/case:viewtelemetry | allow   |
    And user "student1" has attempted "Case exam" with responses:
      | slot | response |
      | 2    | True     |
    And I am on the "Case exam" "quiz activity editing" page logged in as teacher1
    And I expand all fieldsets
    And I set the field "Group mode" to "Separate groups"
    And I press "Save and display"
    When I am on the "Case exam" "quiz activity" page logged in as teacher2
    And I follow "Reading report"
    Then I should see "Finished attempts: 1"
    When I am on the "Case exam" "quiz activity" page logged in as teacher3
    And I follow "Reading report"
    Then I should see "Nobody has finished this quiz yet."
