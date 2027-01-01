@mod @mod_twostage @javascript @accessibility
Feature: Prepare a two-stage exam
  In order to run the day without surprises
  As a teacher
  I need to choose a quiz, see what is missing and try the round

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Dana      | Weber    |
      | student1 | Mara      | Lind     |
      | student2 | Ben       | Costa    |
      | student3 | Aylin     | Novak    |
    And the following "courses" exist:
      | fullname  | shortname |
      | Physics 1 | PHYS1     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | PHYS1  | editingteacher |
      | student1 | PHYS1  | student        |
      | student2 | PHYS1  | student        |
      | student3 | PHYS1  | student        |
    And the following "activities" exist:
      | activity | name    | course | idnumber | preferredbehaviour |
      | quiz     | Midterm | PHYS1  | midterm  | deferredfeedback   |
    And the following "question categories" exist:
      | contextlevel    | reference | name      |
      | Activity module | midterm   | Mechanics |
    And the following "questions" exist:
      | questioncategory | qtype     | name    | questiontext                                                  | correctanswer |
      | Mechanics        | truefalse | Falling | In a vacuum a heavy ball falls faster than a light one.       | 0             |
      | Mechanics        | truefalse | Energy  | At twice the speed the kinetic energy is four times as large. | 1             |
    And quiz "Midterm" contains the following questions:
      | question | page |
      | Falling  | 1    |
      | Energy   | 1    |
    And the quiz "Midterm" hides its marks and right answers

  Scenario: Create the activity with the form
    Given the following "user preferences" exist:
      | user     | preference | value    |
      | teacher1 | htmleditor | textarea |
    And I am on the "PHYS1" "Course" page logged in as "teacher1"
    And I add a twostage activity to course "PHYS1" section "1"
    And I should see "Midterm"
    And the page should meet accessibility standards
    When I set the field "Name" to "Midterm in teams"
    And I press "Save and display"
    Then I should see "Exam day"
    And I should see "Rehearsal"
    And the page should meet accessibility standards

  Scenario: Try the round without students
    Given the two-stage exam "Midterm in teams" follows the quiz "Midterm" with:
      | scoring | 1 |
    And I am on the "Midterm in teams" "mod_twostage > Rehearsal" page logged in as "teacher1"
    When I press "Start a rehearsal"
    And I click on "I type" "button"
    And I should see "You are typing" in the ".twostage-bar" "css_element"
    And I click on "False" "radio"
    Then I should see "Saved" in the ".twostage-bar" "css_element"
    And I am on the "Midterm in teams" "mod_twostage > Rehearsal" page
    And I press "End now"
    And I should see "The rehearsal has been handed in"
    And the page should meet accessibility standards
    And I press "Delete the rehearsal"
    And I should see "Try it before your students do"

  Scenario: Complete the activity by taking part
    Given the following "courses" exist:
      | fullname  | shortname | enablecompletion |
      | Physics 2 | PHYS2     | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | PHYS2  | editingteacher |
    And the following "activities" exist:
      | activity | name | course | idnumber |
      | quiz     | Test | PHYS2  | test     |
    And the two-stage exam "Test in teams" follows the quiz "Test" with:
      | completion         | 2 |
      | completiontookpart | 1 |
    When I am on the "PHYS2" "Course" page logged in as "teacher1"
    Then "Test in teams" should have the "Take part in the team round" completion condition
