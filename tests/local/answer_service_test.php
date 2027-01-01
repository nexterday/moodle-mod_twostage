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
 * Tests for keyboard, saving and handing in.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\tests\round_testcase;

/**
 * Several people at one answer sheet.
 *
 * @covers \mod_twostage\local\answer_service
 * @covers \mod_twostage\local\sheet
 * @covers \mod_twostage\local\locks
 */
#[\PHPUnit\Framework\Attributes\CoversClass(answer_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sheet::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(locks::class)]
final class answer_service_test extends round_testcase {
    /**
     * Saves as one of the students.
     *
     * @param activity $activity Activity.
     * @param \stdClass $team Team.
     * @param int $number Student.
     * @param int $slot Place.
     * @param array $fields Form fields.
     * @param array $more base, window, request, action.
     * @return array
     */
    private function save(activity $activity, \stdClass $team, int $number, int $slot, array $fields, array $more = []): array {
        global $DB;
        $more += [
            'base' => (int)$DB->get_field('twostage_answer', 'revision', ['teamid' => $team->id, 'slot' => $slot]),
            'window' => 'w' . $number,
            'request' => random_string(12),
            'action' => '',
        ];
        $userid = (int)$this->students[$number]->id;
        return answer_service::save(
            $activity,
            (int)$team->id,
            $userid,
            $more['window'],
            $more['request'],
            $slot,
            $more['base'],
            $fields,
            $more['action']
        );
    }

    /**
     * Takes the keyboard for a student.
     *
     * @param activity $activity Activity.
     * @param \stdClass $team Team.
     * @param int $number Student.
     * @param string $action What to do.
     * @param int $to Student who gets it.
     * @return string
     */
    private function keyboard(activity $activity, \stdClass $team, int $number, string $action = 'take', int $to = -1): string {
        return answer_service::keyboard(
            $activity,
            (int)$team->id,
            (int)$this->students[$number]->id,
            'w' . $number,
            $action,
            $to < 0 ? 0 : (int)$this->students[$to]->id
        );
    }

    /**
     * Two people take turns. Every saved answer is there at the end and is marked as if one person had written it.
     */
    public function test_two_people_share_one_sheet(): void {
        $types = [
            'multichoice' => 'one_of_four', 'truefalse' => 'true', 'match' => 'foursubq', 'shortanswer' => 'frogtoad',
            'ddwtos' => 'fox', 'gapselect' => 'missingchoiceno', 'numerical' => 'pi',
        ];
        [$activity, $team] = $this->running([], $types);
        foreach (array_keys(array_values($types)) as $index) {
            $person = $index % 2;
            $this->assertSame('done', $this->keyboard($activity, $team, $person));
            $result = $this->save($activity, $team, $person, $index + 1, $this->fields($team, $index + 1));
            $this->assertSame('saved', $result['status']);
            $this->assertNotSame('', $result['summary']);
            $this->assertSame('complete', $result['answerstatus']);
            $this->keyboard($activity, $team, $person, 'free');
        }
        $this->keyboard($activity, $team, 1);
        $revision = (int)$this->row($team)->revision;
        $done = answer_service::hand_in($activity, (int)$team->id, (int)$this->students[1]->id, 'w1', $revision);
        $this->assertSame('done', $done);
        $row = $this->row($team);
        $this->assertSame(team_state::MARKED, $row->state);
        $this->assertEqualsWithDelta(1.0, (float)$row->mark, 0.00001);
    }

    /**
     * An hour of typing leaves one step in the question engine, and the last text counts.
     */
    public function test_typing_replaces_the_step(): void {
        global $DB;
        [$activity, $team] = $this->running();
        $this->keyboard($activity, $team, 0);
        foreach (['f', 'fr', 'fro', 'toad', 'frog'] as $text) {
            $this->assertSame('saved', $this->save($activity, $team, 0, 3, $this->fields($team, 3, ['answer' => $text]))['status']);
        }
        $usageslot = $DB->get_field('twostage_answer', 'usageslot', ['teamid' => $team->id, 'slot' => 3]);
        $qa = sheet::load($team)->get_question_attempt($usageslot);
        $this->assertSame('frog', $qa->get_last_qt_var('answer'));
        $this->assertSame(2, $DB->count_records('question_attempt_steps', ['questionattemptid' => $qa->get_database_id()]));
    }

    /**
     * Somebody types, deletes everything again, and the empty answer is what counts.
     */
    public function test_an_answer_can_be_emptied(): void {
        [$activity, $team] = $this->running();
        $this->keyboard($activity, $team, 0);
        $this->save($activity, $team, 0, 3, $this->fields($team, 3, ['answer' => 'frog']));
        $result = $this->save($activity, $team, 0, 3, $this->fields($team, 3, ['answer' => '']));
        $this->assertSame('saved', $result['status']);
        $this->assertSame('', $result['summary']);
        $this->assertSame('empty', $result['answerstatus']);
        $revision = (int)$this->row($team)->revision;
        answer_service::hand_in($activity, (int)$team->id, (int)$this->students[0]->id, 'w0', $revision);
        $this->assertEqualsWithDelta(0.0, (float)$this->row($team)->mark, 0.00001);
    }

    /**
     * The same save sent twice after a lost reply changes nothing the second time.
     */
    public function test_repeated_request(): void {
        [$activity, $team] = $this->running();
        $this->keyboard($activity, $team, 0);
        $fields = $this->fields($team, 3, ['answer' => 'frog']);
        $first = $this->save($activity, $team, 0, 3, $fields, ['request' => 'abc', 'base' => 0]);
        $second = $this->save($activity, $team, 0, 3, $fields, ['request' => 'abc', 'base' => 0]);
        $this->assertSame('saved', $second['status']);
        $this->assertSame($first['revision'], $second['revision']);
    }

    /**
     * Without the keyboard, from an old window and with an old revision nothing is stored.
     */
    public function test_refused_saves(): void {
        [$activity, $team] = $this->running();
        $fields = $this->fields($team, 3, ['answer' => 'toad']);
        $this->assertSame('lease', $this->save($activity, $team, 0, 3, $fields)['status']);
        $this->keyboard($activity, $team, 0);
        $this->assertSame('lease', $this->save($activity, $team, 1, 3, $fields)['status']);
        $this->assertSame('lease', $this->save($activity, $team, 0, 3, $fields, ['window' => 'old'])['status']);
        $this->assertSame('saved', $this->save($activity, $team, 0, 3, $fields)['status']);
        $late = $this->save($activity, $team, 0, 3, $this->fields($team, 3, ['answer' => 'frog']), ['base' => 0]);
        $this->assertSame('conflict', $late['status']);
        $this->assertStringContainsString('toad', $late['summary']);
        $this->expectException(refusal::class);
        $this->save($activity, $team, 0, 99, []);
    }

    /**
     * The keyboard is passed on, asked for, and free after 45 seconds without a sign of life.
     */
    public function test_keyboard(): void {
        $clock = $this->mock_clock_with_frozen();
        [$activity, $team] = $this->running();
        $this->assertSame('done', $this->keyboard($activity, $team, 0));
        $this->assertSame('busy', $this->keyboard($activity, $team, 1));
        $this->assertSame('done', $this->keyboard($activity, $team, 1, 'ask'));
        $this->assertSame((int)$this->students[1]->id, (int)$this->row($team)->askedby);
        $this->assertSame('done', $this->keyboard($activity, $team, 0, 'pass', 1));
        $row = $this->row($team);
        $this->assertSame((int)$this->students[1]->id, (int)$row->writerid);
        $this->assertSame('', $row->writerwindow);
        answer_service::renew($row, (int)$this->students[1]->id, 'w1');
        $this->assertSame('w1', $this->row($team)->writerwindow);

        $clock->bump(answer_service::LEASE - 1);
        $this->assertSame('busy', $this->keyboard($activity, $team, 2));
        answer_service::renew($this->row($team), (int)$this->students[1]->id, 'w1');
        $clock->bump(10);
        $this->assertSame('busy', $this->keyboard($activity, $team, 2));
        $clock->bump(answer_service::LEASE);
        $this->assertSame('done', $this->keyboard($activity, $team, 2));

        // The one who was only slow comes back. Nothing of the newer person is overwritten.
        $this->save($activity, $team, 2, 3, $this->fields($team, 3, ['answer' => 'frog']));
        $slow = $this->save($activity, $team, 1, 3, $this->fields($team, 3, ['answer' => 'toad']), ['base' => 0]);
        $this->assertSame('lease', $slow['status']);
        $this->assertStringContainsString('frog', $slow['summary']);
    }

    /**
     * The keyboard cannot be given to somebody of another team.
     */
    public function test_keyboard_stays_in_the_team(): void {
        [$activity, $team] = $this->running();
        $this->keyboard($activity, $team, 0);
        $this->expectException(refusal::class);
        $this->keyboard($activity, $team, 0, 'pass', 3);
    }

    /**
     * A new window of the same person may go on, for example after the browser was closed.
     */
    public function test_own_new_window_takes_over(): void {
        [$activity, $team] = $this->running();
        $this->keyboard($activity, $team, 0);
        $userid = (int)$this->students[0]->id;
        $this->assertSame('done', answer_service::keyboard($activity, (int)$team->id, $userid, 'new', 'take'));
        $fields = $this->fields($team, 3, ['answer' => 'frog']);
        $this->assertSame('lease', $this->save($activity, $team, 0, 3, $fields)['status']);
        $this->assertSame('saved', $this->save($activity, $team, 0, 3, $fields, ['window' => 'new'])['status']);
    }

    /**
     * An opinion belongs to one version of an answer. That somebody saw it differently is remembered.
     */
    public function test_opinions(): void {
        global $DB;
        [$activity, $team] = $this->running();
        $this->keyboard($activity, $team, 0);
        $this->save($activity, $team, 0, 3, $this->fields($team, 3, ['answer' => 'toad']));
        $userid = (int)$this->students[1]->id;
        $this->assertSame('conflict', answer_service::opinion((int)$team->id, $userid, 3, 0, true, ''));
        $this->assertSame('done', answer_service::opinion((int)$team->id, $userid, 3, 1, false, str_repeat('x', 400)));
        $this->assertSame('done', answer_service::opinion((int)$team->id, $userid, 3, 1, true, ''));
        $row = $DB->get_record('twostage_opinion', ['teamid' => $team->id, 'userid' => $userid]);
        $this->assertEquals([1, 1, ''], [$row->agrees, $row->differed, $row->reason]);
        $this->expectException(refusal::class);
        answer_service::opinion((int)$team->id, $userid, 77, 1, true, '');
    }

    /**
     * After the end there are ten seconds for saves that are on their way, and then the server hands in by itself.
     */
    public function test_end_of_time(): void {
        $clock = $this->mock_clock_with_frozen();
        [$activity, $team] = $this->running(['timelimit' => 600]);
        $this->keyboard($activity, $team, 0);
        $clock->bump(605);
        $fields = $this->fields($team, 3);
        $this->assertSame('saved', $this->save($activity, $team, 0, 3, $fields)['status']);
        $this->assertSame(team_state::RUNNING, round_service::settle($activity, $this->row($team))->state);
        $clock->bump(6);
        $this->assertSame('over', $this->save($activity, $team, 0, 3, $this->fields($team, 3, ['answer' => 'x']))['status']);
        $settled = round_service::settle($activity, $this->row($team));
        $this->assertSame(team_state::MARKED, $settled->state);
        $this->assertEqualsWithDelta(1 / 3, (float)$settled->mark, 0.0001);
        $this->assertSame(0, (int)$settled->handedinby);
        $activity->refresh();
        $this->assertSame(activity::ENDED, $activity->record->state);
    }

    /**
     * Handing in needs the keyboard and an overview that is still true.
     */
    public function test_hand_in(): void {
        [$activity, $team] = $this->running();
        $this->keyboard($activity, $team, 0);
        $revision = (int)$this->row($team)->revision;
        $first = (int)$this->students[0]->id;
        $second = (int)$this->students[1]->id;
        $this->assertSame('lease', answer_service::hand_in($activity, (int)$team->id, $second, 'w1', $revision));
        $this->save($activity, $team, 0, 3, $this->fields($team, 3));
        $this->assertSame('conflict', answer_service::hand_in($activity, (int)$team->id, $first, 'w0', $revision));
        $revision = (int)$this->row($team)->revision;
        $this->assertSame('done', answer_service::hand_in($activity, (int)$team->id, $first, 'w0', $revision));
        // A second click, or the same request sent again.
        $this->assertSame('done', answer_service::hand_in($activity, (int)$team->id, $first, 'w0', $revision));
        $this->assertSame('over', $this->save($activity, $team, 0, 3, $this->fields($team, 3))['status']);
    }

    /**
     * With several tries a right answer at the second attempt is worth less, and a double click costs nothing.
     */
    public function test_several_tries(): void {
        global $DB;
        [$activity, $team] = $this->running(['behaviour' => 'adaptive', 'preset' => 'scratch']);
        $DB->set_field('question', 'penalty', 0.3333333);
        \cache_helper::purge_all();
        $this->keyboard($activity, $team, 0);
        $wrong = $this->fields($team, 3, ['answer' => 'cow']);
        $this->save($activity, $team, 0, 3, $wrong, ['action' => 'check', 'request' => 'one', 'base' => 0]);
        $this->save($activity, $team, 0, 3, $wrong, ['action' => 'check', 'request' => 'one', 'base' => 0]);
        $again = $this->save($activity, $team, 0, 3, $wrong, ['action' => 'check', 'request' => 'two', 'base' => 0]);
        $this->assertSame('conflict', $again['status']);
        $this->save($activity, $team, 0, 3, $this->fields($team, 3, ['answer' => 'frog']), ['action' => 'check']);
        round_service::end($activity, [$this->row($team)]);
        $mark = 3 * (float)$this->row($team)->mark;
        $this->assertGreaterThan(0.5, $mark);
        $this->assertLessThan(0.9, $mark);
    }

    /**
     * Feedback at once closes the question for everybody.
     */
    public function test_feedback_at_once(): void {
        [$activity, $team] = $this->running(['behaviour' => 'immediatefeedback', 'preset' => 'talk']);
        $this->keyboard($activity, $team, 0);
        $result = $this->save($activity, $team, 0, 3, $this->fields($team, 3), ['action' => 'check']);
        $this->assertSame('closed', $result['answerstatus']);
        $this->assertSame('closed', $this->save($activity, $team, 0, 3, $this->fields($team, 3))['status']);
    }

    /**
     * Fields of other questions and hidden fields of the question engine are ignored.
     */
    public function test_foreign_fields_are_ignored(): void {
        global $DB;
        [$activity, $team] = $this->running();
        $this->keyboard($activity, $team, 0);
        $fields = $this->fields($team, 3, ['answer' => 'frog']) + $this->fields($team, 2);
        $prefix = substr(array_key_first($fields), 0, -strlen('answer'));
        $this->save($activity, $team, 0, 3, $fields + [$prefix . '-finish' => 1, $prefix . '-submit' => 1]);
        $answers = $DB->get_records_menu('twostage_answer', ['teamid' => $team->id], '', 'slot, status');
        $this->assertSame('complete', $answers[3]);
        $this->assertSame('empty', $answers[2]);
    }

    /**
     * An answer that is far too long is refused before anything is loaded.
     */
    public function test_limit(): void {
        [$activity, $team] = $this->running();
        $this->keyboard($activity, $team, 0);
        $this->expectException(refusal::class);
        $this->save($activity, $team, 0, 3, $this->fields($team, 3, ['answer' => str_repeat('x', 300000)]));
    }
}
