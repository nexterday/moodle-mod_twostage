<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Steps for the two-stage exam.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// The class is loaded by name without an autoloader.
require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode;
use mod_quiz\question\display_options;
use mod_twostage\local\activity;
use mod_twostage\local\round_service;

/**
 * Steps for the two-stage exam.
 */
class behat_mod_twostage extends behat_base {
    /**
     * Names for parts of the pages.
     *
     * @return behat_component_named_selector[]
     */
    public static function get_partial_named_selectors(): array {
        return [
            new behat_component_named_selector('Team', [
                "//*[contains(concat(' ', @class, ' '), ' twostage-team ')][.//h4[contains(normalize-space(.), %locator%)]]",
            ]),
        ];
    }

    /**
     * Turns "the "Part 2" "mod_twostage > Exam day" page" into an address.
     *
     * @param string $type Exam day, Projector, Rehearsal, Marking, Results, Questions or View.
     * @param string $identifier Name of the activity.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $pages = [
            'exam day' => 'conduct', 'projector' => 'screen', 'rehearsal' => 'rehearse', 'marking' => 'mark',
            'results' => 'report', 'questions' => 'questions', 'view' => 'view',
        ];
        $page = $pages[strtolower($type)] ?? throw new Exception("Unknown page: $type");
        return new moodle_url("/mod/twostage/$page.php", ['id' => $this->named($identifier)->cm->id]);
    }

    /**
     * Creates a two-stage exam for a quiz.
     *
     * @Given /^the two-stage exam "([^"]*)" follows the quiz "([^"]*)" with:$/
     * @param string $name Name.
     * @param string $quiz Name of the quiz.
     * @param TableNode $settings Settings in two columns.
     */
    public function the_two_stage_exam_follows_the_quiz_with(string $name, string $quiz, TableNode $settings): void {
        global $DB;
        $row = $DB->get_record('quiz', ['name' => $quiz], '*', MUST_EXIST);
        $this->generator()->create_instance(
            ['course' => $row->course, 'quizid' => $row->id, 'name' => $name] + $settings->getRowsHash()
        );
    }

    /**
     * Before the team round nobody may see right answers in the quiz. Afterwards the teacher opens them.
     *
     * @Given /^the quiz "([^"]*)" (hides|shows) its marks and right answers$/
     * @param string $name Name of the quiz.
     * @param string $what Whether they are hidden.
     */
    public function the_quiz_hides_or_shows_its_answers(string $name, string $what): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/lib.php');
        $quiz = $DB->get_record('quiz', ['name' => $name], '*', MUST_EXIST);
        $quiz->attempts = 1;
        $when = $what === 'hides' ? display_options::AFTER_CLOSE : display_options::IMMEDIATELY_AFTER
            | display_options::LATER_WHILE_OPEN | display_options::AFTER_CLOSE;
        foreach (['correctness', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer', 'overallfeedback'] as $part) {
            $quiz->{'review' . $part} = $when;
        }
        $DB->update_record('quiz', $quiz);
        quiz_grade_item_update($quiz);
    }

    /**
     * Puts people into a team.
     *
     * @Given /^the two-stage exam "([^"]*)" has the (waiting|running) team "([^"]*)" with "([^"]*)"$/
     * @param string $name Name of the activity.
     * @param string $state Whether the clock runs already.
     * @param string $team Name of the team.
     * @param string $users User names with commas.
     */
    public function the_two_stage_exam_has_the_team(string $name, string $state, string $team, string $users): void {
        global $DB;
        $activity = $this->named($name);
        $ids = array_map(
            fn($user) => $DB->get_field('user', 'id', ['username' => trim($user)], MUST_EXIST),
            explode(',', $users)
        );
        $row = $this->generator()->create_team(['twostageid' => $activity->id(), 'name' => $team, 'users' => $ids]);
        if ($state === 'running') {
            round_service::prepare($activity, $row);
            round_service::start($activity, [$row]);
        }
    }

    /**
     * Opens pages the current person has no right to. Each has to say so, and not just stay empty.
     *
     * @Then /^these pages of the two-stage exam "([^"]*)" are refused:$/
     * @param string $name Name of the activity.
     * @param TableNode $pages Names of pages as in resolve_page_instance_url().
     */
    public function these_pages_are_refused(string $name, TableNode $pages): void {
        $session = $this->getSession();
        foreach ($pages->getRows() as [$page]) {
            $session->visit($this->locate_path($this->resolve_page_instance_url($page, $name)->out_as_local_url(false)));
            $text = $session->getPage()->getText();
            if (!str_contains($text, 'you do not currently have permissions')) {
                throw new \Behat\Mink\Exception\ExpectationException("$page was not refused.", $session);
            }
        }
        // Moodle looks for errors after each step, and this one was expected.
        $session->visit($this->locate_path('/'));
    }

    /**
     * Activity by its name.
     *
     * @param string $name Name.
     * @return activity
     */
    private function named(string $name): activity {
        global $DB;
        return activity::from_id((int)$DB->get_field('twostage', 'id', ['name' => $name], MUST_EXIST));
    }

    /**
     * Data generator of the plugin.
     *
     * @return mod_twostage_generator
     */
    private function generator(): mod_twostage_generator {
        return testing_util::get_data_generator()->get_plugin_generator('mod_twostage');
    }
}
