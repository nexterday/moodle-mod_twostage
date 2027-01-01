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
 * Tests of the rehearsal, the page for the projector and the message about results.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\external\get_screen;
use mod_twostage\external\get_team_state;
use mod_twostage\output\screen_board;
use mod_twostage\task\tell_results;
use mod_twostage\tests\round_testcase;

/**
 * What staff use around the exam, and what of it must not reach students.
 *
 * @covers \mod_twostage\local\rehearsal
 * @covers \mod_twostage\output\screen_board
 * @covers \mod_twostage\external\get_screen
 * @covers \mod_twostage\task\tell_results
 */
#[\PHPUnit\Framework\Attributes\CoversClass(rehearsal::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(screen_board::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_screen::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(tell_results::class)]
final class rehearsal_test extends round_testcase {
    /**
     * A rehearsal from begin to end, beside a real round that notices nothing.
     */
    public function test_rehearsal(): void {
        global $DB;
        $this->world(4);
        $activity = $this->activity();
        $real = $this->team($activity, [0, 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->setUser($teacher);
        $team = rehearsal::begin($activity, (int)$teacher->id);
        $this->assertSame(team_state::RUNNING, $team->state);
        $activity->refresh();
        $this->assertNotSame(activity::RUNNING, $activity->record->state);
        $this->assertArrayNotHasKey($team->id, access::staff_teams($activity));
        $this->assertSame([(int)$teacher->id], team_service::members($team));

        $news = get_team_state::execute($activity->cm->id, (int)$team->id, 'w1');
        $this->assertTrue($news['open']);

        round_service::pause($activity, [$team]);
        $this->assertSame(team_state::PAUSED, rehearsal::of($activity, (int)$teacher->id)->state);
        round_service::resume($activity, [$this->row($team)]);
        round_service::end($activity, [$this->row($team)]);
        $this->assertContains(rehearsal::of($activity, (int)$teacher->id)->state, team_state::DONE);
        $this->assertNotNull(display::for_person($activity, $this->row($team), (int)$teacher->id));
        $this->assertSame(team_state::FORMED, $this->row($real)->state);
        $this->assertFalse($DB->record_exists('twostage_result', ['twostageid' => $activity->id()]));

        $qubaid = (int)$this->row($team)->qubaid;
        rehearsal::discard($activity, (int)$teacher->id);
        $this->assertNull(rehearsal::of($activity, (int)$teacher->id));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $qubaid]));
        $this->assertFalse($DB->record_exists('twostage_answer', ['teamid' => $team->id]));
        $this->assertTrue($DB->record_exists('twostage_team', ['id' => $real->id]));
    }

    /**
     * A rehearsal shows the questions of the exam. Nobody else gets in, not even other staff.
     */
    public function test_rehearsal_is_private(): void {
        $this->world(2);
        $activity = $this->activity();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $team = rehearsal::begin($activity, (int)$teacher->id);
        foreach ([$this->students[0], $other] as $user) {
            $this->setUser($user);
            $this->assertNull(display::for_person($activity, $team, (int)$user->id));
            try {
                get_team_state::execute($activity->cm->id, (int)$team->id, 'w1');
                $this->fail('A stranger has opened a rehearsal.');
            } catch (\moodle_exception $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    /**
     * A second one replaces the first one, and forgotten ones disappear.
     */
    public function test_rehearsal_is_deleted(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $this->world(2);
        $activity = $this->activity();
        rehearsal::begin($activity, 2);
        rehearsal::begin($activity, 2);
        $this->assertSame(1, $DB->count_records('twostage_team', ['rehearsal' => 1]));
        rehearsal::tidy();
        $this->assertSame(1, $DB->count_records('twostage_team', ['rehearsal' => 1]));
        $clock->bump(rehearsal::KEEP + 1);
        rehearsal::tidy();
        $this->assertSame(0, $DB->count_records('twostage_team', ['rehearsal' => 1]));
    }

    /**
     * The projector shows places and the clock, and nothing about single people.
     */
    public function test_screen(): void {
        [$activity] = $this->running();
        $this->setAdminUser();
        $reply = get_screen::execute($activity->cm->id, 0, true);
        $this->assertStringContainsString(fullname($this->students[0]), $reply['html']);
        $this->assertStringNotContainsString(fullname($this->students[3]), $reply['html']);
        $this->assertSame('', get_screen::execute($activity->cm->id, 0, true, $reply['version'])['html']);
        $this->assertStringNotContainsString(
            fullname($this->students[0]),
            get_screen::execute($activity->cm->id, 0, false)['html']
        );
        $this->setUser($this->students[0]);
        $this->expectException(\moodle_exception::class);
        get_screen::execute($activity->cm->id);
    }

    /**
     * The message goes once to people who can see a result, and contains none.
     */
    public function test_message(): void {
        $this->preventResetByRollback();
        [$activity] = $this->ended();
        $sink = $this->redirectMessages();
        tell_results::tell($activity);
        $this->assertCount(0, $sink->get_messages());

        $this->setAdminUser();
        result_service::release($activity, 2);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(tell_results::class));

        // Hidden again before the task runs.
        $this->hide_quiz_marks(true);
        tell_results::tell($activity);
        $this->assertCount(0, $sink->get_messages());

        $this->hide_quiz_marks(false);
        $this->runAdhocTasks(tell_results::class);
        $messages = $sink->get_messages();
        $this->assertEqualsCanonicalizing(
            array_map(fn($number) => $this->students[$number]->id, [0, 1, 2]),
            array_column($messages, 'useridto')
        );
        $this->assertStringNotContainsString('%', $messages[0]->fullmessage);
        tell_results::tell($activity);
        $this->assertCount(3, $sink->get_messages());
    }
}
