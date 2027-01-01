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
 * Tests for starting, pausing, extending and ending.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\tests\round_testcase;

/**
 * The clock of the round.
 *
 * @covers \mod_twostage\local\round_service
 * @covers \mod_twostage\local\journal
 * @covers \mod_twostage\event\round_event
 * @covers \mod_twostage\event\team_event
 */
#[\PHPUnit\Framework\Attributes\CoversClass(round_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(journal::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_twostage\event\round_event::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_twostage\event\team_event::class)]
final class round_service_test extends round_testcase {
    /**
     * From waiting to ended, with a pause that is given back and more time for one team.
     */
    public function test_whole_round(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $this->world(4);
        $activity = $this->activity(['timelimit' => 1200]);
        $this->assertSame(activity::SETUP, $activity->record->state);
        $one = $this->team($activity, [0, 1]);
        $two = $this->team($activity, [2, 3]);
        $activity->refresh();
        $this->assertSame(activity::WAITING, $activity->record->state);
        $sink = $this->redirectEvents();
        $this->assertSame(2, round_service::start($activity, [$one, $two]));
        $this->assertSame(0, round_service::start($activity, [$one, $two]));
        $this->assertSame((int)$this->row($one)->timeend, (int)$this->row($two)->timeend);
        $end = (int)$this->row($one)->timeend;

        $clock->bump(300);
        $this->assertSame(2, round_service::pause($activity, [$one, $two]));
        $this->assertSame(activity::PAUSED, $activity->record->state);
        $clock->bump(240);
        $this->assertSame(2, round_service::resume($activity, [$one, $two]));
        $this->assertSame($end + 240, (int)$this->row($one)->timeend);
        $this->assertSame(1, round_service::extend($activity, [$one], 5));
        $this->assertSame($end + 240 + 300, (int)$this->row($one)->timeend);

        foreach ([$one, $two] as $team) {
            round_service::prepare($activity, $team);
        }
        $this->assertSame(1, round_service::end($activity, [$two]));
        $this->assertSame(activity::RUNNING, $activity->record->state);
        $this->assertSame(1, round_service::end($activity, [$one, $two]));
        $this->assertSame(activity::ENDED, $activity->record->state);

        $names = array_map(fn($event) => $event->eventname, $sink->get_events());
        foreach (['round_started', 'round_paused', 'round_ended', 'team_handed_in'] as $name) {
            $this->assertContains('\\mod_twostage\\event\\' . $name, $names);
        }
        $actions = $DB->get_fieldset_select('twostage_log', 'action', 'twostageid = ?', [$activity->id()]);
        foreach (array_unique($actions) as $action) {
            $this->assertTrue(get_string_manager()->string_exists('journal_' . $action, 'mod_twostage'));
        }
    }

    /**
     * Only people who are present at the start have taken part.
     */
    public function test_start_fixes_who_took_part(): void {
        global $DB;
        $this->world(3);
        $activity = $this->activity();
        $team = $this->team($activity, [0, 1, 2]);
        $DB->set_field('twostage_member', 'present', 0, ['userid' => $this->students[2]->id]);
        round_service::start($activity, [$team]);
        $part = $DB->get_records_menu('twostage_member', ['teamid' => $team->id], '', 'userid, tookpart');
        $this->assertEquals([1, 1, 0], array_map(fn($student) => $part[$student->id], $this->students));
    }

    /**
     * More time after the end counts from now, and too much is cut.
     */
    public function test_extend_late(): void {
        $clock = $this->mock_clock_with_frozen();
        [$activity, $team] = $this->running(['timelimit' => 60]);
        $clock->bump(65);
        round_service::extend($activity, [$team], 500);
        $this->assertSame($clock->time() + 120 * MINSECS, (int)$this->row($team)->timeend);
    }

    /**
     * A rehearsal leaves no trace in the journal and does not change the state.
     */
    public function test_rehearsal_is_silent(): void {
        global $DB;
        $this->world(1);
        $activity = $this->activity();
        $team = $this->team($activity, [], ['rehearsal' => 1, 'ownerid' => $this->teacher->id]);
        round_service::start($activity, [$team]);
        $activity->refresh();
        $this->assertSame(activity::SETUP, $activity->record->state);
        $this->assertSame(0, $DB->count_records('twostage_log'));
    }
}
