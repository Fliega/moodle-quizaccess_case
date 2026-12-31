@mod @mod_quiz @quizaccess @quizaccess_case
Feature: Time limits and locks for pages of a case
  In order to give learners information step by step
  As a teacher
  I need pages that close after a time or when learners leave them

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
  Scenario: A page that was left is closed, and the exhibit goes on over the next page
    Given I am on the "Case exam" "quiz activity" page logged in as teacher1
    When I follow "Case pages"
    And I click on "lock" "checkbox" in the ".qacase-card:nth-of-type(1)" "css_element"
    And I click on "keep" "checkbox" in the ".qacase-card:nth-of-type(2)" "css_element"
    And I reload the page
    Then the field "lock" matches value "1"
    And the field "keep" matches value "1"
    When I am on the "Case exam" "quiz activity" page logged in as student1
    Then I should see "Some pages close when you leave them."
    And I should not see "Case pages"
    When I click on "Attempt quiz" "button" in the "region-main" "region"
    Then I should see "This page closes when you leave it."
    When I click on "True" "radio" in the "Restrict fluids?" "question"
    And I press "Next page"
    Then I should see "Stop the thiazide?"
    And I should see "years old"
    When I press "Previous page"
    Then I should see "Page 1 is closed. You are now on the next open page."
    And I should not see "Restrict fluids?"
    And I should see "Stop the thiazide?"

  @javascript
  Scenario: The page changes by itself when its time is over, and answers are saved
    Given I am on the "Case exam" "quiz activity" page logged in as teacher1
    And I follow "Case pages"
    And I set the field "minutes" in the ".qacase-card:nth-of-type(1)" "css_element" to "0.4"
    And I press the tab key
    And I reload the page
    When I am on the "Case exam" "quiz activity" page logged in as student1
    Then I should see "Some pages have their own time limit."
    When I click on "Attempt quiz" "button" in the "region-main" "region"
    Then I should see "Time for this page:"
    When I click on "True" "radio" in the "Restrict fluids?" "question"
    And I wait "25" seconds
    Then I should see "Stop the thiazide?"
    When I press "Finish attempt ..."
    Then I should see "Answer saved" in the "1" "table_row"

  @javascript
  Scenario: Two quick changes are both saved
    Given I am on the "Case exam" "quiz activity" page logged in as teacher1
    When I follow "Case pages"
    And I set the field "minutes" in the ".qacase-card:nth-of-type(1)" "css_element" to "3"
    And I click on "lock" "checkbox" in the ".qacase-card:nth-of-type(1)" "css_element"
    And I reload the page
    Then the field "minutes" matches value "3"
    And the field "lock" matches value "1"

  @javascript
  Scenario: The rule of one page is used for all pages
    Given I am on the "Case exam" "quiz activity" page logged in as teacher1
    When I follow "Case pages"
    And I set the field "minutes" in the ".qacase-card:nth-of-type(1)" "css_element" to "4"
    And I press the tab key
    And I click on "Use time limit and lock for all pages" "button" in the ".qacase-card:nth-of-type(1)" "css_element"
    And I reload the page
    Then the field with xpath "//*[@data-page='1']//input[@name='minutes']" matches value "4"
    And the field with xpath "//*[@data-page='2']//input[@name='minutes']" matches value "4"

  @javascript
  Scenario: A rule that is refused during an exam does not stay on the page
    Given I am on the "Case exam" "quiz activity" page logged in as student1
    And I click on "Attempt quiz" "button" in the "region-main" "region"
    And I should see "Restrict fluids?"
    When I am on the "Case exam" "quiz activity" page logged in as teacher1
    And I follow "Case pages"
    And I set the field "minutes" in the ".qacase-card:nth-of-type(1)" "css_element" to "3"
    And I press the tab key
    Then I should see "Learners are working on this quiz"
    And I should not see "error_running"
    And the field "minutes" matches value ""

  @javascript @accessibility
  Scenario: Everybody can set the rules
    Given I am on the "Case exam" "quiz activity" page logged in as teacher1
    When I follow "Case pages"
    Then the "region-main" "region" should meet accessibility standards
