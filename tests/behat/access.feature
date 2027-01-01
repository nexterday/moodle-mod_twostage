@mod @mod_twostage
Feature: Keep the pages of a two-stage exam apart
  In order to keep an exam fair
  As a teacher
  I need students to see only what belongs to them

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

  Scenario: A student opens the pages for staff
    When I am on the "PHYS1" course page logged in as "student1"
    Then these pages of the two-stage exam "Midterm in teams" are refused:
      | Exam day  |
      | Projector |
      | Rehearsal |
      | Marking   |
      | Results   |
      | Questions |

  Scenario: Somebody who still has to answer alone sees no question
    When I am on the "Midterm in teams" "mod_twostage > View" page logged in as "student3"
    Then I should see "First on your own"
    And I should not see "In a vacuum"
