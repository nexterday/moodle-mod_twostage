@mod @mod_twostage @javascript @accessibility
Feature: Answer a quiz again in a team
  In order to learn from the others while the questions are still fresh
  As a student
  I need one answer sheet for the whole team after my own part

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
    And user "student1" has attempted "Midterm" with responses:
      | slot | response |
      | 1    | True     |
      | 2    | True     |
    And user "student2" has attempted "Midterm" with responses:
      | slot | response |
      | 1    | False    |
      | 2    | True     |
    And the two-stage exam "Midterm in teams" follows the quiz "Midterm" with:
      | scoring    | 2 |
      | reflection | 2 |

  Scenario: A whole exam day from the teams to the results
    Given I am on the "Midterm in teams" "mod_twostage > Exam day" page logged in as "teacher1"
    And I should see "2 of 3 have finished their part"
    When I click on "Form teams" "button"
    And I click on "Form teams" "button" in the "[data-dialog=form]" "css_element"
    Then I should see "Mara Lind" in the "Team 1" "mod_twostage > Team"
    And the page should meet accessibility standards
    And I click on ".twostage-startbtn" "css_element"
    And I click on "Start now" "button"
    And I should see "The team round is running"
    And I log out

    And I am on the "Midterm in teams" "mod_twostage > View" page logged in as "student1"
    And I should see "Nobody is typing"
    And the page should meet accessibility standards
    And I click on "I type" "button"
    And I should see "You are typing"
    And I click on "False" "radio"
    And I should see "Saved" in the ".twostage-bar" "css_element"
    And I click on "Next question" "button"
    And I should see "Question 2 of 2"
    And I click on "True" "radio" in the ".twostage-question[data-slot='2']" "css_element"
    And I click on "Overview" "button"
    And I should see "Every question has an answer"
    And I click on "Hand in" "button" in the ".twostage-overview" "css_element"
    And I click on "Hand in" "button" in the "[data-dialog=handin]" "css_element"
    And I should see "Your team has handed in"
    And I log out

    And the quiz "Midterm" shows its marks and right answers
    And I am on the "Midterm in teams" "mod_twostage > Results" page logged in as "teacher1"
    And I should see "Mara Lind"
    And the page should meet accessibility standards
    And I click on "Show results to students" "button"
    And I click on "Show them now" "button"
    And I should see "Students see the results since"
    And I log out

    And I am on the "Midterm in teams" "mod_twostage > View" page logged in as "student1"
    And I should see "Your result"
    And I should see "Questions your team brought from wrong to right: 1"
    And the page should meet accessibility standards
    And I set the field "What changed your mind?" to "Mass cancels out, p<0.05"
    And I press "Save"
    And I should see "Your note is saved."
    And the field "What changed your mind?" matches value "Mass cancels out, p<0.05"

  Scenario: The clock is over while nobody looks
    Given the two-stage exam "Midterm in teams" has the running team "Team Newton" with "student1, student2"
    When I am on the "Midterm in teams" "mod_twostage > Exam day" page logged in as "teacher1"
    And I click on "End now" "button" in the ".twostage-roundcard" "css_element"
    And I click on "End and hand in" "button"
    Then I should see "All teams have handed in"
    And I am on the "Midterm in teams" "mod_twostage > View" page logged in as "student2"
    And I should see "Your team has handed in"
    And I should not see "Right answer"
