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
 * Tests for the waiting room and the page for the day of the exam.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\external;

use core_external\external_api;
use mod_twostage\local\access;
use mod_twostage\local\round_service;
use mod_twostage\local\team_service;
use mod_twostage\output\waiting_room;
use mod_twostage\tests\round_testcase;

/**
 * What people get from the services, and what they do not get.
 *
 * @covers \mod_twostage\external\get_room
 * @covers \mod_twostage\external\join_team
 * @covers \mod_twostage\external\get_conduct
 * @covers \mod_twostage\external\arrange
 * @covers \mod_twostage\external\prepare
 * @covers \mod_twostage\output\waiting_room
 * @covers \mod_twostage\output\conduct_board
 * @covers \mod_twostage\output\person
 */
#[\PHPUnit\Framework\Attributes\CoversClass(get_room::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(join_team::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_conduct::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(arrange::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(prepare::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(waiting_room::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_twostage\output\conduct_board::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_twostage\output\person::class)]
final class pages_test extends round_testcase {
    /**
     * Calls a service the way a browser does.
     *
     * @param string $name Service.
     * @param array $args Arguments.
     * @return array Reply with error, data and exception.
     */
    private function call(string $name, array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function('mod_twostage_' . $name, $args, true);
    }

    /**
     * Each step of a student in the waiting room.
     */
    public function test_waiting_room(): void {
        $this->world(4);
        $activity = $this->activity();
        $me = $this->students[0];
        $state = fn() => (new waiting_room($activity, (int)$me->id))->export_for_template(
            $GLOBALS['PAGE']->get_renderer('core')
        )['state'];
        $GLOBALS['PAGE']->set_url('/');
        $this->assertSame('alone', $state());
        $attempt = $this->answer_alone($me, [1], false);
        $this->assertSame('writing', $state());
        $attempt->process_submit(time(), false);
        $attempt->process_grade_submission(time());
        $this->assertSame('noteam', $state());
        $this->answer_alone($this->students[1], [], false);
        $team = $this->team($activity, [0, 1]);
        $this->assertSame('team', $state());
        round_service::prepare($activity, $team);
        round_service::start($activity, [$team]);
        $this->assertSame('running', $state());
        round_service::end($activity, [$this->row($team)]);
        $this->assertSame('handedin', $state());
        team_service::set_person($activity, (int)$me->id, ['excused' => 1]);
        $this->assertSame('excused', $state());
    }

    /**
     * The service answers with the waiting room, and only once for the same content.
     */
    public function test_get_room(): void {
        $this->world(3);
        $this->answer_alone($this->students[0], [1, 2, 3]);
        $this->answer_alone($this->students[1], [], false);
        $activity = $this->activity();
        $this->team($activity, [0, 1], ['name' => 'A & B', 'place' => 'Row 4']);
        $this->setUser($this->students[0]);
        $reply = $this->call('get_room', ['cmid' => $activity->cm->id]);
        $this->assertFalse($reply['error'], json_encode($reply));
        $html = $reply['data']['html'];
        $this->assertStringContainsString('A &amp; B', $html);
        $this->assertStringContainsString('Row 4', $html);
        $this->assertStringContainsString('One person is still writing', $html);
        // Nothing about questions or results before the start.
        foreach ($this->questions as $questionid) {
            $this->assertStringNotContainsString(\question_bank::load_question($questionid)->name, $html);
        }
        $again = $this->call('get_room', ['cmid' => $activity->cm->id, 'version' => $reply['data']['version']]);
        $this->assertSame('', $again['data']['html']);
        $this->setUser($this->teacher);
        $this->assertTrue($this->call('get_room', ['cmid' => $activity->cm->id])['error']);
    }

    /**
     * A code is accepted only after the individual part.
     */
    public function test_join_team(): void {
        $this->world(2);
        $activity = $this->activity();
        team_service::empty_teams($activity, 0, 1);
        $code = array_values(access::staff_teams($activity))[0]->code;
        $this->setUser($this->students[0]);
        $args = ['cmid' => $activity->cm->id, 'code' => $code];
        $this->assertSame('refuse_alone', $this->call('join_team', $args)['exception']->errorcode);
        $this->answer_alone($this->students[0]);
        $reply = $this->call('join_team', $args);
        $this->assertFalse($reply['error'], json_encode($reply));
        $this->assertStringContainsString('Team 1', $reply['data']['html']);
    }

    /**
     * Students reach none of the services for staff.
     */
    public function test_staff_only(): void {
        $this->world(1);
        $activity = $this->activity();
        $cmid = (int)$activity->cm->id;
        $calls = [
            'get_conduct' => ['cmid' => $cmid],
            'arrange' => ['cmid' => $cmid, 'groupid' => 0, 'action' => 'empty', 'number' => 3],
            'prepare' => ['cmid' => $cmid],
        ];
        $this->setUser($this->students[0]);
        foreach ($calls as $name => $args) {
            $this->assertSame('nopermissions', $this->call($name, $args)['exception']->errorcode, $name);
        }
        $this->setUser($this->teacher);
        foreach ($calls as $name => $args) {
            $reply = $this->call($name, $args);
            $this->assertFalse($reply['error'], $name . json_encode($reply));
        }
    }

    /**
     * Every action of the page works through the service, with names that look like code.
     */
    public function test_arrange(): void {
        global $DB;
        $this->world(5);
        $DB->set_field('user', 'firstname', '<b>Ann</b>', ['id' => $this->students[0]->id]);
        $activity = $this->activity();
        $this->setUser($this->teacher);
        $do = function (string $action, array $more = []) use ($activity) {
            $reply = $this->call('arrange', ['cmid' => $activity->cm->id, 'groupid' => 0, 'action' => $action] + $more);
            $this->assertFalse($reply['error'], $action . ': ' . ($reply['exception']->message ?? ''));
            return $reply['data']['html'];
        };
        $html = $do('draw', ['number' => 5]);
        $this->assertStringContainsString('&lt;b&gt;Ann&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Ann</b>', $html);
        $team = array_values(access::staff_teams($activity))[0];
        $do('split', ['teamid' => $team->id]);
        $other = array_values(access::staff_teams($activity))[1];
        $do('rename', ['teamid' => $team->id, 'name' => 'Owls', 'place' => 'Row 1']);
        $do('join', ['teamid' => $other->id, 'number' => $team->id]);
        $userid = (int)$this->students[0]->id;
        foreach (['personhere', 'personabsent', 'personadmit', 'personrefuse', 'personmove'] as $action) {
            $do($action, ['userid' => $userid]);
        }
        $this->assertSame(0, (int)access::member($activity, $userid)->teamid);
        $do('remove', ['teamid' => $team->id]);
        $do('empty', ['number' => 2]);
        $this->assertStringContainsString('Without a team: 5', $do('removeall'));
        $reply = $this->call('arrange', ['cmid' => $activity->cm->id, 'groupid' => 0, 'action' => 'dance']);
        $this->assertSame('refuse_action', $reply['exception']->errorcode);
    }

    /**
     * Sheets are prepared only for teams whose members have all finished.
     */
    public function test_prepare(): void {
        $this->world(4);
        $this->answer_alone($this->students[0]);
        $this->answer_alone($this->students[1]);
        $this->answer_alone($this->students[2], [], false);
        $activity = $this->activity();
        $ready = $this->team($activity, [0, 1]);
        $writing = $this->team($activity, [2]);
        $this->setUser($this->teacher);
        $this->assertSame(['done' => 1, 'left' => 0], $this->call('prepare', ['cmid' => $activity->cm->id])['data']);
        $this->assertGreaterThan(0, (int)$this->row($ready)->qubaid);
        $this->assertSame(0, (int)$this->row($writing)->qubaid);
    }

    /**
     * The number of reads does not grow with the number of people and teams.
     */
    public function test_reads_of_the_board(): void {
        global $DB;
        $this->world(4);
        $activity = $this->activity();
        $this->setUser($this->teacher);
        $count = function () use ($DB, $activity) {
            $this->call('get_conduct', ['cmid' => $activity->cm->id]);
            $before = $DB->perf_get_reads();
            $this->call('get_conduct', ['cmid' => $activity->cm->id]);
            return $DB->perf_get_reads() - $before;
        };
        team_service::draw($activity, 0, 2, false, false);
        $few = $count();
        for ($i = 0; $i < 12; $i++) {
            $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        }
        team_service::draw($activity, 0, 2, false, false);
        $this->assertLessThanOrEqual($few + 2, $count());
    }
}
