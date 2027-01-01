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
 * Course, quiz, people and teams for the tests.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\tests;

use mod_quiz\quiz_attempt;
use mod_twostage\local\activity;
use mod_twostage\local\round_service;
use mod_twostage\local\sheet;
use question_engine;
use stdClass;

/**
 * Base class of tests that need a quiz somebody has answered.
 */
abstract class round_testcase extends \advanced_testcase {
    /** @var string[] Question type => test question, used when a test names no others. */
    protected const QUESTIONS = ['multichoice' => 'one_of_four', 'truefalse' => 'true', 'shortanswer' => 'frogtoad'];

    /** @var stdClass Course. */
    protected stdClass $course;

    /** @var stdClass Editing teacher. */
    protected stdClass $teacher;

    /** @var stdClass[] Students, from 0. */
    protected array $students = [];

    /** @var stdClass Quiz of the individual part. */
    protected stdClass $quiz;

    /** @var int[] Question ids by place. */
    protected array $questions = [];

    /**
     * Cleans up after each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Creates course, people and quiz.
     *
     * @param int $students Number of students.
     * @param array $questions Question type => test question.
     * @param array $settings Settings of the quiz.
     */
    protected function world(int $students = 4, array $questions = self::QUESTIONS, array $settings = []): void {
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['enablecompletion' => 1]);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->students = [];
        for ($i = 0; $i < $students; $i++) {
            // Names made up by the generator can be the same for two people, and then a test finds the wrong one.
            $number = sprintf('%03d', count($this->students));
            $names = ['firstname' => "Student$number", 'lastname' => "Family$number"];
            $this->students[] = $generator->create_and_enrol($this->course, 'student', $names);
        }
        $closed = [];
        foreach (['during', 'immediately', 'open'] as $phase) {
            foreach (
                ['correctness', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer', 'overallfeedback'] as $what
            ) {
                $closed[$what . $phase] = 0;
            }
        }
        $this->quiz = $generator->create_module('quiz', $settings + $closed + [
            'course' => $this->course->id, 'attempts' => 1, 'sumgrades' => count($questions), 'grade' => 10,
        ]);
        $bank = $generator->get_plugin_generator('core_question');
        $category = $bank->create_question_category([
            'contextid' => \context_module::instance($this->quiz->cmid)->id,
        ]);
        $this->questions = [];
        foreach ($questions as $type => $name) {
            $question = $bank->create_question($type, $name, ['category' => $category->id]);
            $this->questions[count($this->questions) + 1] = (int)$question->id;
            quiz_add_quiz_question($question->id, $this->quiz, 0, 1);
        }
        \mod_quiz\quiz_settings::create($this->quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    }

    /**
     * Lets a student answer the quiz alone.
     *
     * @param stdClass $student Student.
     * @param int[] $right Places answered right, the others stay empty.
     * @param bool $finish Whether the attempt is handed in.
     * @return quiz_attempt
     */
    protected function answer_alone(stdClass $student, array $right = [], bool $finish = true): quiz_attempt {
        $before = $GLOBALS['USER'];
        // The quiz starts an attempt for the current user.
        $this->setUser($student);
        $attempt = $this->getDataGenerator()->get_plugin_generator('mod_quiz')
            ->create_attempt($this->quiz->id, $student->id);
        $object = quiz_attempt::create($attempt->id);
        $data = [];
        foreach ($right as $slot) {
            $data[$slot] = $object->get_question_attempt($slot)->get_correct_response();
        }
        $quba = question_engine::load_questions_usage_by_activity($object->get_uniqueid());
        foreach ($data as $slot => $response) {
            $quba->process_action($slot, $response);
        }
        question_engine::save_questions_usage_by_activity($quba);
        if ($finish) {
            $object = quiz_attempt::create($attempt->id);
            $object->process_submit(time(), false);
            $object->process_grade_submission(time());
        }
        $this->setUser($before);
        return quiz_attempt::create($attempt->id);
    }

    /**
     * Deletes an activity the way the course page does it.
     *
     * @param int $cmid Course module.
     */
    protected function delete_module(int $cmid): void {
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($this->course)->delete($cmid);
        } else {
            course_delete_module($cmid);
        }
    }

    /**
     * Creates the activity.
     *
     * @param array $settings Settings.
     * @return activity
     */
    protected function activity(array $settings = []): activity {
        $instance = $this->getDataGenerator()->create_module('twostage', $settings + [
            'course' => $this->course->id, 'quizid' => $this->quiz->id,
        ]);
        return activity::from_id((int)$instance->id);
    }

    /**
     * Creates a team.
     *
     * @param activity $activity Activity.
     * @param int[] $numbers Numbers of the students.
     * @param array $more Columns of the team.
     * @return stdClass
     */
    protected function team(activity $activity, array $numbers, array $more = []): stdClass {
        return $this->getDataGenerator()->get_plugin_generator('mod_twostage')->create_team($more + [
            'twostageid' => $activity->id(),
            'users' => array_map(fn($number) => (int)$this->students[$number]->id, $numbers),
        ]);
    }

    /**
     * Everybody answers alone, one team is formed and has started.
     *
     * @param array $settings Settings of the activity.
     * @param array $questions Questions of the quiz.
     * @return array Activity and team.
     */
    protected function running(array $settings = [], array $questions = self::QUESTIONS): array {
        $this->world(4, $questions);
        foreach ($this->students as $student) {
            $this->answer_alone($student);
        }
        $activity = $this->activity($settings);
        $team = $this->team($activity, [0, 1, 2]);
        round_service::prepare($activity, $team);
        round_service::start($activity, [$team]);
        return [$activity, $this->row($team)];
    }

    /**
     * Present row of a team.
     *
     * @param stdClass $team Team.
     * @return stdClass
     */
    protected function row(stdClass $team): stdClass {
        global $DB;
        return $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
    }

    /**
     * Form fields a browser would send for an answer.
     *
     * @param stdClass $team Team.
     * @param int $slot Place.
     * @param array|null $response Answer in the terms of the question, null for the right one.
     * @return array
     */
    protected function fields(stdClass $team, int $slot, ?array $response = null): array {
        global $DB;
        $usageslot = $DB->get_field('twostage_answer', 'usageslot', ['teamid' => $team->id, 'slot' => $slot]);
        $qa = sheet::load($this->row($team))->get_question_attempt($usageslot);
        $response ??= $qa->get_correct_response();
        $fields = [];
        foreach ($response as $name => $value) {
            $fields[$qa->get_field_prefix() . $name] = (string)$value;
        }
        $fields[$qa->get_control_field_name('sequencecheck')] = $qa->get_sequence_check_count();
        return $fields;
    }

    /**
     * Student 0 has two of three right alone, student 1 all, students 2 and 3 none. The team has all right.
     *
     * @param array $settings Settings of the activity.
     * @param bool $right Whether the team answers right.
     * @return array Activity and team.
     */
    protected function ended(array $settings = [], bool $right = true): array {
        $this->world(4);
        $this->answer_alone($this->students[0], [1, 2]);
        $this->answer_alone($this->students[1], [1, 2, 3]);
        $this->answer_alone($this->students[2]);
        $this->answer_alone($this->students[3], [1]);
        $activity = $this->activity($settings + ['scoring' => activity::SCORING_COMBINED]);
        $team = $this->team($activity, [0, 1, 2]);
        round_service::prepare($activity, $team);
        round_service::start($activity, [$team]);
        if ($right) {
            $quba = sheet::load($this->row($team));
            foreach ($quba->get_slots() as $slot) {
                $quba->process_action($slot, $quba->get_correct_response($slot));
            }
            \question_engine::save_questions_usage_by_activity($quba);
        }
        round_service::end($activity, [$team]);
        $activity->refresh();
        $this->hide_quiz_marks(false);
        return [$activity, $this->row($team)];
    }

    /**
     * Hides the marks of the quiz or shows them.
     *
     * @param bool $hide Whether to hide them.
     */
    protected function hide_quiz_marks(bool $hide): void {
        \grade_item::fetch(['itemmodule' => 'quiz', 'iteminstance' => $this->quiz->id])->set_hidden((int)$hide);
    }
}
