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
 * Tests for results, the gradebook and the release.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\output\mark_page;
use mod_twostage\output\result_list;
use mod_twostage\tests\round_testcase;

/**
 * From the end of the round to the mark in the gradebook.
 *
 * @covers \mod_twostage\local\result_service
 * @covers \mod_twostage\local\marking_service
 * @covers \mod_twostage\local\observer
 * @covers \mod_twostage\output\mark_page
 * @covers \mod_twostage\output\result_list
 * @covers \mod_twostage\task\recalculate
 */
#[\PHPUnit\Framework\Attributes\CoversClass(result_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(marking_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mark_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(result_list::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_twostage\task\recalculate::class)]
final class result_service_test extends round_testcase {
    protected function setUp(): void {
        parent::setUp();
        // Refusals roll back their own transaction, which the one around each test would not survive.
        $this->preventResetByRollback();
    }

    /**
     * Stored result of a student.
     *
     * @param activity $activity Activity.
     * @param int $number Number of the student.
     * @return \stdClass
     */
    private function stored(activity $activity, int $number): \stdClass {
        global $DB;
        $conditions = ['twostageid' => $activity->id(), 'userid' => $this->students[$number]->id];
        return $DB->get_record('twostage_result', $conditions, '*', MUST_EXIST);
    }

    /**
     * Mark of a student in the gradebook.
     *
     * @param activity $activity Activity.
     * @param int $number Number of the student.
     * @return float|null
     */
    private function grade(activity $activity, int $number): ?float {
        $userid = $this->students[$number]->id;
        $grades = grade_get_grades($this->course->id, 'mod', 'twostage', $activity->id(), $userid);
        $grade = $grades->items[0]->grades[$userid]->grade ?? null;
        return $grade === null ? null : (float)$grade;
    }

    /**
     * Results are there at the end of the round, the gradebook gets them with the release, and loses them with the way back.
     */
    public function test_release(): void {
        [$activity] = $this->ended(['grade' => 50]);
        $this->assertSame(activity::ENDED, $activity->record->state);
        $this->assertEqualsWithDelta(0.85 * 200 / 3 + 15, $this->stored($activity, 0)->result, 0.001);
        $this->assertSame('combined', $this->stored($activity, 0)->rule);
        $this->assertEqualsWithDelta(100, $this->stored($activity, 1)->result, 0.001);
        $this->assertEqualsWithDelta(15, $this->stored($activity, 2)->result, 0.001);
        $this->assertSame('alone', $this->stored($activity, 3)->rule);
        $this->assertEqualsWithDelta(100 / 3, $this->stored($activity, 3)->result, 0.001);
        $this->assertNull($this->grade($activity, 0));

        $sink = $this->redirectEvents();
        result_service::release($activity, (int)$this->teacher->id);
        result_service::release($activity, (int)$this->teacher->id);
        $fired = array_filter($sink->get_events(), fn($event) => $event instanceof \mod_twostage\event\results_released);
        $sink->close();
        $this->assertCount(1, $fired);
        $this->assertTrue($activity->is_released());
        $this->assertEqualsWithDelta((0.85 * 200 / 3 + 15) / 2, $this->grade($activity, 0), 0.001);
        $this->assertEqualsWithDelta(50 / 3, $this->grade($activity, 3), 0.001);

        result_service::take_back($activity);
        $this->assertFalse($activity->is_released());
        $this->assertNull($this->grade($activity, 0));
        $this->assertNotNull($this->stored($activity, 0)->result);
    }

    /**
     * While the mark of the quiz is hidden, the result here is not shown either: one could be worked out from the other.
     */
    public function test_hidden_mark_of_the_quiz(): void {
        [$activity] = $this->ended();
        $this->hide_quiz_marks(true);
        result_service::release($activity, 2);
        $ids = array_map(fn($student) => (int)$student->id, $this->students);
        $this->assertEquals(array_fill_keys($ids, false), result_service::visible($activity, $ids));
        $this->assertNull($this->grade($activity, 0));
        $this->assertSame(4, result_service::held_back($activity, $ids));
        $this->hide_quiz_marks(false);
        ob_start();
        (new \mod_twostage\task\recalculate())->execute();
        $this->assertSame('', ob_get_clean());
        $this->assertNotNull($this->grade($activity, 0));
    }

    /**
     * Shown by itself when all have handed in, or at the planned time.
     */
    public function test_planned_release(): void {
        $clock = $this->mock_clock_with_frozen();
        [$activity] = $this->ended(['releasetime' => 1]);
        $this->assertSame(activity::RELEASED, $activity->record->state);
        $this->assertNull($this->grade($activity, 0), 'The marks of the quiz were hidden at that moment.');

        [$activity] = $this->ended(['releasetime' => $clock->time() + HOURSECS]);
        $this->assertSame(activity::ENDED, $activity->record->state);
        $clock->bump(HOURSECS);
        (new \mod_twostage\task\tidy())->execute();
        $activity->refresh();
        $this->assertSame(activity::RELEASED, $activity->record->state);
        $this->assertNotNull($this->grade($activity, 0));
    }

    /**
     * Nothing can be shown before the last team has handed in.
     */
    public function test_release_too_early(): void {
        [$activity] = $this->running();
        $this->expectException(refusal::class);
        result_service::release($activity, 2);
    }

    /**
     * A new mark in the quiz changes the result and the gradebook.
     */
    public function test_regrade_of_the_quiz(): void {
        [$activity] = $this->ended();
        result_service::release($activity, 2);
        $quizattempt = \mod_quiz\quiz_attempt::create(
            (int)array_key_first(quiz_get_user_attempts($this->quiz->id, $this->students[2]->id))
        );
        $quba = \question_engine::load_questions_usage_by_activity($quizattempt->get_uniqueid());
        $quba->manual_grade(1, 'Right after all.', 1, FORMAT_PLAIN);
        \question_engine::save_questions_usage_by_activity($quba);
        $quizattempt = \mod_quiz\quiz_attempt::create($quizattempt->get_attemptid());
        $quizattempt->get_quizobj()->get_grade_calculator()->recompute_all_attempt_sumgrades();
        \mod_quiz\event\question_manually_graded::create([
            'objectid' => $this->questions[1],
            'courseid' => $this->course->id,
            'context' => $quizattempt->get_quizobj()->get_context(),
            'other' => ['quizid' => $this->quiz->id, 'attemptid' => $quizattempt->get_attemptid(), 'slot' => 1],
        ])->trigger();
        $this->assertEqualsWithDelta(0.85 * 100 / 3 + 15, $this->grade($activity, 2), 0.001);
    }

    /**
     * Staff correct who took part, and excuse people.
     */
    public function test_correct_part(): void {
        [$activity] = $this->ended();
        result_service::release($activity, 2);
        $ids = array_map(fn($student) => (int)$student->id, $this->students);
        team_service::correct_part($activity, $ids[2], 'no', 'Left after a minute');
        $this->assertSame('alone', $this->stored($activity, 2)->rule);
        $this->assertEqualsWithDelta(0, $this->grade($activity, 2), 0.001);
        team_service::correct_part($activity, $ids[2], 'yes', '');
        $this->assertEqualsWithDelta(15, $this->grade($activity, 2), 0.001);
        team_service::correct_part($activity, $ids[0], 'excused', 'Fire alarm');
        $this->assertSame('excused', $this->stored($activity, 0)->rule);
        $this->assertNull($this->grade($activity, 0));
        try {
            team_service::correct_part($activity, $ids[3], 'yes', '');
            $this->fail('Somebody without a team cannot have taken part in one.');
        } catch (refusal $e) {
            $this->assertNotSame('', $e->getMessage());
        }
    }

    /**
     * Only the questions of the team round count if that was chosen.
     */
    public function test_same_questions(): void {
        [$activity] = $this->ended(['basis' => 1, 'slots' => [1, 2]]);
        $this->assertEqualsWithDelta(100, $this->stored($activity, 0)->individual, 0.001);
    }

    /**
     * What a teacher has changed or locked in the gradebook stays.
     */
    public function test_changed_in_the_gradebook(): void {
        [$activity] = $this->ended();
        result_service::release($activity, 2);
        $item = \grade_item::fetch(['itemmodule' => 'twostage', 'iteminstance' => $activity->id()]);
        $item->update_final_grade($this->students[0]->id, 99, 'gradebook');
        $activity->record->weight = 50;
        result_service::calculate($activity);
        $this->assertEqualsWithDelta(99, $this->grade($activity, 0), 0.001);
        $this->assertEqualsWithDelta(50, $this->grade($activity, 2), 0.001);
    }

    /**
     * Without marks there is no column, and with the activity the column goes.
     */
    public function test_grade_item(): void {
        [$activity] = $this->ended(['scoring' => activity::SCORING_NONE]);
        result_service::release($activity, 2);
        $this->assertNull($this->stored($activity, 0)->result);
        $find = ['itemmodule' => 'twostage', 'iteminstance' => $activity->id()];
        $this->assertFalse(\grade_item::fetch($find));

        $activity = $this->activity(['name' => 'With marks']);
        $find['iteminstance'] = $activity->id();
        $this->assertEquals(GRADE_TYPE_VALUE, \grade_item::fetch($find)->gradetype);
        $this->delete_module((int)$activity->cm->id);
        $this->assertFalse(\grade_item::fetch($find));
    }

    /**
     * An open answer is marked from the form. Values nobody can give are refused, and the answer itself cannot be changed.
     */
    public function test_marking(): void {
        $questions = ['truefalse' => 'true', 'essay' => 'plain'];
        [$activity, $team] = $this->running(['scoring' => activity::SCORING_TEAM], $questions);
        $quba = sheet::load($team);
        $usageslot = (int)$GLOBALS['DB']->get_field('twostage_answer', 'usageslot', ['teamid' => $team->id, 'slot' => 2]);
        $quba->process_action($usageslot, ['answer' => 'The energy grows with the square.', 'answerformat' => FORMAT_PLAIN]);
        \question_engine::save_questions_usage_by_activity($quba);
        round_service::end($activity, [$team]);
        $this->assertSame(team_state::HANDEDIN, $this->row($team)->state);
        $activity->refresh();
        $this->assertSame('team', $this->stored($activity, 0)->waiting);

        $page = new mark_page($activity, 0, false);
        $this->assertSame(1, $page->open());
        global $OUTPUT, $PAGE;
        $PAGE->set_url('/mod/twostage/mark.php', ['id' => $activity->cm->id]);
        $html = $OUTPUT->render_from_template('mod_twostage/mark_page', $page->export_for_template($OUTPUT));
        $this->assertStringContainsString('The energy grows with the square.', $html);

        $qa = sheet::load($this->row($team))->get_question_attempt($usageslot);
        $prefix = $qa->get_field_prefix();
        $form = fn($mark) => [
            $prefix . '-mark' => $mark,
            $prefix . '-maxmark' => '10',
            $prefix . '-comment' => 'Well explained',
            $prefix . '-commentformat' => FORMAT_HTML,
            $prefix . '-comment:itemid' => file_get_unused_draft_itemid(),
            'sesskey' => sesskey(),
            $prefix . 'answer' => 'Something else',
            $qa->get_control_field_name('sequencecheck') => $qa->get_sequence_check_count(),
        ];
        foreach (['7', '-1', 'good'] as $wrong) {
            $_POST = $_REQUEST = $form($wrong);
            try {
                marking_service::save($activity, $this->row($team), 2);
                $this->fail($wrong . ' was accepted as a mark.');
            } catch (refusal $e) {
                $this->assertSame(team_state::HANDEDIN, $this->row($team)->state);
            }
        }
        $_POST = $_REQUEST = $form('0.5');
        $this->assertTrue(marking_service::save($activity, $this->row($team), 2));
        $row = $this->row($team);
        $this->assertSame(team_state::MARKED, $row->state);
        $this->assertEqualsWithDelta(0.25, $row->mark, 0.001);
        $this->assertEqualsWithDelta(25, $this->stored($activity, 0)->result, 0.001);
        $response = sheet::load($row)->get_response_summary($usageslot);
        $this->assertStringContainsString('The energy grows', $response);

        // A second person who still has the old form is told.
        $_POST = $_REQUEST = $form('1');
        $this->expectException(refusal::class);
        marking_service::save($activity, $row, 2);
    }

    /**
     * The list shows only people of the own groups and is safe in a spreadsheet.
     */
    public function test_list(): void {
        global $DB, $OUTPUT, $PAGE;
        [$activity] = $this->ended();
        $DB->set_field('user', 'firstname', '=2+3', ['id' => $this->students[0]->id]);
        $PAGE->set_url('/mod/twostage/report.php', ['id' => $activity->cm->id]);
        $list = new result_list($activity, 0);
        [$columns, $rows] = $list->table();
        $this->assertCount(4, $rows);
        $this->assertCount(count($columns), $rows[0]);
        $this->assertContains("'=", array_map(fn($row) => substr($row[0], 0, 2), $rows));
        $html = $OUTPUT->render_from_template('mod_twostage/result_list', $list->export_for_template($OUTPUT));
        $this->assertStringContainsString('71.7', $html);

        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $activity->cm->id]);
        rebuild_course_cache($this->course->id, true);
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->setUser($assistant);
        $this->assertCount(0, (new result_list(activity::from_id($activity->id()), 0))->table()[1]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        groups_add_member($group, $assistant);
        groups_add_member($group, $this->students[1]);
        $this->assertCount(1, (new result_list(activity::from_id($activity->id()), 0))->table()[1]);
    }

    /**
     * The quiz is deleted while the teams work. They can finish, and nobody gets a zero for a part that is gone.
     */
    public function test_quiz_deleted_during_the_round(): void {
        global $DB;
        [$activity, $team] = $this->running(['scoring' => activity::SCORING_COMBINED]);
        $DB->delete_records('twostage_result', ['twostageid' => $activity->id()]);
        $this->delete_module((int)$this->quiz->cmid);
        $activity = activity::from_id($activity->id());
        $member = (int)$this->students[0]->id;
        $this->assertSame((int)$team->id, (int)access::require_team_member($activity, (int)$team->id, $member)->id);
        round_service::end($activity, [$this->row($team)]);
        $stored = $this->stored($activity, 0);
        $this->assertNull($stored->result);
        $this->assertSame('individual', $stored->waiting);
    }

    /**
     * Somebody leaves the course while the team works. The others go on and get their results.
     */
    public function test_person_leaves_the_course(): void {
        global $DB;
        [$activity, $team] = $this->running(['scoring' => activity::SCORING_TEAM]);
        $gone = (int)$this->students[0]->id;
        $instance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($instance, $gone);
        $refused = false;
        try {
            access::require_team_member($activity, (int)$team->id, $gone);
        } catch (refusal $e) {
            $refused = true;
        }
        $this->assertTrue($refused);
        $other = (int)$this->students[1]->id;
        $this->assertSame((int)$team->id, (int)access::require_team_member($activity, (int)$team->id, $other)->id);
        round_service::end($activity, [$this->row($team)]);
        $this->assertNotNull($this->stored($activity, 1)->result);
    }
}
