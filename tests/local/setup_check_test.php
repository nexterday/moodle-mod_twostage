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
 * Tests for the checks before a round and the choice of questions.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\tests\round_testcase;

/**
 * Traffic light and questions.
 *
 * @covers \mod_twostage\local\setup_check
 * @covers \mod_twostage\local\finding
 * @covers \mod_twostage\local\question_choice
 * @covers \mod_twostage\local\preset
 * @covers \mod_twostage\output\setup_panel
 */
#[\PHPUnit\Framework\Attributes\CoversClass(setup_check::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(finding::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(question_choice::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(preset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_twostage\output\setup_panel::class)]
final class setup_check_test extends round_testcase {
    /**
     * Levels by code.
     *
     * @param finding[] $findings Findings.
     * @return string[]
     */
    private function levels(array $findings): array {
        return array_column($findings, 'level', 'code');
    }

    /**
     * A quiz made for it is fine, and each text exists.
     */
    public function test_good_quiz(): void {
        $this->world(0);
        $findings = setup_check::quiz(source_quiz::load((int)$this->quiz->id, (int)$this->course->id));
        $this->assertSame(finding::GOOD, finding::worst($findings));
        $this->assertSame(['alltypes', 'review', 'oneattempt'], array_column($findings, 'code'));
    }

    /**
     * An ordinary quiz with the settings of a fresh Moodle needs changes, with a link to the right place.
     */
    public function test_ordinary_quiz(): void {
        $this->world(0, self::QUESTIONS, ['rightanswerimmediately' => 1, 'attempts' => 0]);
        $findings = setup_check::quiz(source_quiz::load((int)$this->quiz->id, (int)$this->course->id));
        $levels = $this->levels($findings);
        $this->assertSame(finding::STOP, $levels['reviewopen']);
        $this->assertSame(finding::LOOK, $levels['moreattempts']);
        $this->assertSame(finding::STOP, finding::worst($findings));
        $fix = array_column($findings, 'fix', 'code')['reviewopen']->out(false);
        $this->assertStringContainsString('update=' . $this->quiz->cmid, $fix);
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->setUser($assistant);
        $findings = setup_check::quiz(source_quiz::load((int)$this->quiz->id, (int)$this->course->id));
        $this->assertNull(array_column($findings, 'fix', 'code')['reviewopen'] ?? null);
    }

    /**
     * Questions without support are left out of the first choice and named.
     */
    public function test_some_questions_do_not_fit(): void {
        global $DB;
        $this->world(0, ['truefalse' => 'true', 'essay' => 'editorfilepicker', 'shortanswer' => 'frogtoad']);
        $activity = $this->activity();
        $slots = $DB->get_fieldset('twostage_question', 'slot', ['twostageid' => $activity->id()]);
        $this->assertEqualsCanonicalizing([1, 3], $slots);
        $this->assertSame(finding::LOOK, $this->levels(setup_check::activity($activity))['sometypes']);
        $this->assertSame(1, question_choice::save($activity, [2, 3, 99]));
        $this->assertSame(0, question_choice::save($activity, [2]));
        $this->assertEquals([3], $DB->get_fieldset('twostage_question', 'slot', ['twostageid' => $activity->id()]));
    }

    /**
     * Combined marks, a short time and the regulations are pointed out.
     */
    public function test_rules(): void {
        $this->world(0);
        $activity = $this->activity(['scoring' => activity::SCORING_COMBINED, 'timelimit' => 120]);
        $levels = $this->levels(setup_check::activity($activity));
        foreach (['twice', 'shorttime', 'regulations'] as $code) {
            $this->assertSame(finding::LOOK, $levels[$code]);
        }
        $item = \grade_item::fetch(['itemmodule' => 'quiz', 'iteminstance' => $this->quiz->id]);
        $item->weightoverride = 1;
        $item->aggregationcoef2 = 0;
        $item->update();
        $this->assertArrayNotHasKey('twice', $this->levels(setup_check::activity($activity)));
        $quiet = $this->activity(['scoring' => activity::SCORING_NONE]);
        $this->assertArrayNotHasKey('regulations', $this->levels(setup_check::activity($quiet)));
    }

    /**
     * Prepared answer sheets follow a new choice. After the start nothing can be changed.
     */
    public function test_choice_and_sheets(): void {
        global $DB;
        $this->world(2);
        $this->answer_alone($this->students[0]);
        $activity = $this->activity();
        $team = round_service::prepare($activity, $this->team($activity, [0]));
        $this->assertSame(3, $DB->count_records('twostage_answer', ['teamid' => $team->id]));
        question_choice::save($activity, [1, 2]);
        $this->assertSame(0, (int)$this->row($team)->qubaid);
        $team = round_service::prepare($activity, $this->row($team));
        $this->assertSame(2, $DB->count_records('twostage_answer', ['teamid' => $team->id]));
        round_service::start($activity, [$team]);
        $this->expectException(refusal::class);
        question_choice::save($activity, [1]);
    }

    /**
     * Another quiz or preset: new questions and another behaviour. After the start both stay.
     */
    public function test_changing_the_settings(): void {
        global $DB;
        $this->world(1);
        $old = $this->quiz;
        $first = $this->course;
        $this->answer_alone($this->students[0]);
        $activity = $this->activity(['preset' => preset::TALK]);
        $this->assertSame('immediatefeedback', $activity->record->behaviour);
        $other = $this->getDataGenerator()->create_module('quiz', ['course' => $first->id]);
        $data = (object)((array)$activity->record + ['instance' => $activity->id()]);
        $data->quizid = $other->id;
        $data->preset = preset::SCRATCH;
        twostage_update_instance(clone $data);
        $activity->refresh();
        $this->assertSame('adaptive', $activity->record->behaviour);
        $this->assertSame(0, $DB->count_records('twostage_question', ['twostageid' => $activity->id()]));
        $data->quizid = $old->id;
        twostage_update_instance(clone $data);
        $this->assertSame(3, $DB->count_records('twostage_question', ['twostageid' => $activity->id()]));
        $activity->refresh();
        $team = round_service::prepare($activity, $this->team($activity, [0]));
        round_service::start($activity, [$team]);
        $data->quizid = $other->id;
        $data->preset = preset::EXAM;
        twostage_update_instance(clone $data);
        $activity->refresh();
        $this->assertEquals([$old->id, preset::SCRATCH], [$activity->record->quizid, $activity->record->preset]);
    }

    /**
     * The panel puts what has to be changed on top.
     */
    public function test_panel(): void {
        global $PAGE;
        $this->world(0, self::QUESTIONS, ['marksimmediately' => 1]);
        $PAGE->set_url('/');
        $panel = new \mod_twostage\output\setup_panel($this->activity());
        $data = $panel->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(finding::STOP, $data['level']);
        $this->assertSame('reviewopen', $data['findings'][0]['code']);
        $this->assertNotNull($data['questionsurl']);
        foreach ($data['findings'] as $finding) {
            $this->assertStringNotContainsString('[[', $finding['title'] . $finding['text']);
        }
    }
}
