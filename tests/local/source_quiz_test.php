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
 * Tests for everything that is read from the quiz.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\tests\round_testcase;

/**
 * Progress, results, questions and risky settings of the quiz.
 *
 * @covers \mod_twostage\local\source_quiz
 * @covers \mod_twostage\local\question_picker
 */
#[\PHPUnit\Framework\Attributes\CoversClass(source_quiz::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(question_picker::class)]
final class source_quiz_test extends round_testcase {
    /**
     * Not started, writing, late and finished are told apart.
     */
    public function test_progress(): void {
        global $DB;
        $this->world(4);
        $this->answer_alone($this->students[0], [], false);
        $this->answer_alone($this->students[1]);
        $late = $this->answer_alone($this->students[2], [], false);
        $DB->set_field('quiz_attempts', 'state', 'overdue', ['id' => $late->get_attemptid()]);
        $quiz = source_quiz::of($this->activity());
        $ids = array_map(fn($student) => (int)$student->id, $this->students);
        $states = array_map(fn($row) => $row->state, $quiz->progress($ids));
        $this->assertSame(
            [source_quiz::WRITING, source_quiz::DONE, source_quiz::OVERDUE, source_quiz::NONE],
            array_values($states)
        );
        $this->assertTrue($quiz->is_done($ids[1]));
        $this->assertFalse($quiz->is_done($ids[2]));
    }

    /**
     * Somebody who finished once and writes again is writing.
     */
    public function test_second_attempt_counts_as_writing(): void {
        $this->world(1, self::QUESTIONS, ['attempts' => 2]);
        $this->answer_alone($this->students[0]);
        $quiz = source_quiz::of($this->activity());
        $userid = (int)$this->students[0]->id;
        $this->assertSame([$userid], $quiz->can_begin_another([$userid]));
        $this->answer_alone($this->students[0], [], false);
        $this->assertFalse($quiz->is_done($userid));
    }

    /**
     * Results in percent, for the whole quiz and for some of its questions.
     */
    public function test_percentages(): void {
        $this->world(2);
        $this->answer_alone($this->students[0], [1, 3]);
        $quiz = source_quiz::of($this->activity());
        $ids = array_map(fn($student) => (int)$student->id, $this->students);
        $all = $quiz->percentages($ids);
        $this->assertEqualsWithDelta(200 / 3, $all[$ids[0]]->percent, 0.001);
        $this->assertNull($all[$ids[1]]->percent);
        $this->assertEqualsWithDelta(50, $quiz->percentages($ids, [2, 3])[$ids[0]]->percent, 0.001);
    }

    /**
     * An open essay keeps the result waiting.
     */
    public function test_open_essay(): void {
        $this->world(1, ['truefalse' => 'true', 'essay' => 'plain']);
        $attempt = $this->answer_alone($this->students[0], [1], false);
        $quba = \question_engine::load_questions_usage_by_activity($attempt->get_uniqueid());
        $quba->process_action(2, ['answer' => 'Because of the frog.', 'answerformat' => FORMAT_PLAIN]);
        \question_engine::save_questions_usage_by_activity($quba);
        $attempt = \mod_quiz\quiz_attempt::create($attempt->get_attemptid());
        $attempt->process_submit(time(), false);
        $attempt->process_grade_submission(time());
        $userid = (int)$this->students[0]->id;
        $quiz = source_quiz::of($this->activity());
        $this->assertTrue($quiz->percentages([$userid])[$userid]->waiting);
        $this->assertTrue($quiz->percentages([$userid], [1, 2])[$userid]->waiting);
        $this->assertEqualsWithDelta(100, $quiz->percentages([$userid], [1])[$userid]->percent, 0.001);
    }

    /**
     * Review settings that would show the answers too early are found.
     */
    public function test_early_answers(): void {
        $this->world(0);
        $this->assertSame([], source_quiz::of($this->activity())->early_answers());
        $this->world(0, self::QUESTIONS, ['rightanswerimmediately' => 1, 'marksopen' => 1]);
        $this->assertSame(['immediately', 'open'], source_quiz::of($this->activity())->early_answers());
        $this->world(0, self::QUESTIONS, ['preferredbehaviour' => 'immediatefeedback', 'timeclose' => time() + 60]);
        $codes = source_quiz::of($this->activity())->early_answers(time() + HOURSECS);
        $this->assertSame(['during', 'closed'], $codes);
    }

    /**
     * A question was edited between two attempts. The team gets the version most people had.
     */
    public function test_version_of_the_attempts(): void {
        global $DB;
        $this->world(3);
        $this->answer_alone($this->students[0]);
        $this->answer_alone($this->students[1]);
        $old = $this->questions[3];
        $question = \question_bank::load_question_data($old);
        $changed = $this->getDataGenerator()->get_plugin_generator('core_question')
            ->update_question($question, null, ['name' => 'Changed']);
        $this->assertNotEquals($old, $changed->id);
        $this->answer_alone($this->students[2]);
        $activity = $this->activity();
        $team = round_service::prepare($activity, $this->team($activity, [0, 1, 2]));
        $this->assertEquals($old, $DB->get_field('twostage_answer', 'questionid', ['teamid' => $team->id, 'slot' => 3]));
    }

    /**
     * Calculated questions: the numbers are those somebody of the team had.
     */
    public function test_variant_of_the_team(): void {
        global $DB;
        $this->world(2, ['calculated' => 'sum']);
        $DB->set_field('question_dataset_definitions', 'itemcount', 5);
        foreach ($DB->get_fieldset('question_dataset_definitions', 'id') as $definition) {
            $DB->delete_records('question_dataset_items', ['definition' => $definition]);
            for ($i = 1; $i <= 5; $i++) {
                $DB->insert_record('question_dataset_items', (object)[
                    'definition' => $definition, 'itemnumber' => $i, 'value' => $i + 1,
                ]);
            }
        }
        $this->assertSame(2, $DB->count_records('question_datasets', ['question' => $this->questions[1]]));
        $attempt = $this->answer_alone($this->students[1]);
        $variant = $attempt->get_question_attempt(1)->get_variant();
        $activity = $this->activity();
        $team = round_service::prepare($activity, $this->team($activity, [0, 1]));
        $slot = $DB->get_field('twostage_answer', 'usageslot', ['teamid' => $team->id, 'slot' => 1]);
        $this->assertSame($variant, sheet::load($team)->get_question_attempt($slot)->get_variant());
        $this->assertSame(
            $attempt->get_question_attempt(1)->get_question()->questiontext,
            sheet::load($team)->get_question_attempt($slot)->get_question()->questiontext
        );
    }

    /**
     * Essays with files and unknown types are left out with a reason.
     */
    public function test_obstacles(): void {
        $this->world(0, ['essay' => 'editorfilepicker', 'truefalse' => 'true']);
        $this->assertSame('files', question_picker::obstacle($this->questions[1], 'essay'));
        $this->assertSame('', question_picker::obstacle($this->questions[2], 'truefalse'));
        $this->assertSame('qtype', question_picker::obstacle($this->questions[2], 'recordrtc'));
    }

    /**
     * A random place gives the team a question one of its members had.
     */
    public function test_random_place(): void {
        global $DB;
        $this->world(2, ['truefalse' => 'true']);
        $bank = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $bank->create_question_category(['contextid' => \context_module::instance($this->quiz->cmid)->id]);
        for ($i = 0; $i < 6; $i++) {
            $bank->create_question('shortanswer', 'frogtoad', ['category' => $category->id]);
        }
        $settings = \mod_quiz\quiz_settings::create($this->quiz->id);
        $settings->get_structure()->add_random_questions(0, 1, [
            'filter' => ['category' => [
                'jointype' => \core\output\datafilter::JOINTYPE_ANY,
                'values' => [$category->id],
                'filteroptions' => ['includesubcategories' => false],
            ]],
        ]);
        $attempts = array_map(fn($student) => $this->answer_alone($student), $this->students);
        $had = array_map(fn($attempt) => (int)$attempt->get_question_attempt(2)->get_question_id(), $attempts);
        $activity = $this->activity();
        $quiz = source_quiz::of($activity);
        $this->assertTrue($quiz->places()[2]->random);
        $this->assertCount(6, $quiz->pool($quiz->places()[2]));
        $team = round_service::prepare($activity, $this->team($activity, [0, 1]));
        $this->assertSame(1, (int)$team->personal);
        $got = (int)$DB->get_field('twostage_answer', 'questionid', ['teamid' => $team->id, 'slot' => 2]);
        $this->assertContains($got, $had);
    }

    /**
     * A hidden mark of the quiz is reported as hidden.
     */
    public function test_mark_visible(): void {
        $this->world(2);
        $this->answer_alone($this->students[0], [1]);
        $quiz = source_quiz::of($this->activity());
        $ids = array_map(fn($student) => (int)$student->id, $this->students);
        \grade_item::fetch(['itemmodule' => 'quiz', 'iteminstance' => $this->quiz->id])->set_hidden(1);
        $this->assertFalse($quiz->mark_visible($ids)[$ids[0]]);
        \grade_item::fetch(['itemmodule' => 'quiz', 'iteminstance' => $this->quiz->id])->set_hidden(0);
        $this->assertTrue($quiz->mark_visible($ids)[$ids[0]]);
    }

    /**
     * A quiz of another course and a deleted quiz are not used.
     */
    public function test_only_quizzes_of_the_course(): void {
        $this->world(0);
        $other = $this->getDataGenerator()->create_course();
        $this->assertNull(source_quiz::load((int)$this->quiz->id, (int)$other->id));
        $activity = $this->activity();
        $this->delete_module((int)$this->quiz->cmid);
        $this->assertNull(source_quiz::of($activity));
    }
}
