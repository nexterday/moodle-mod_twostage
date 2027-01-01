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
 * Tests for forming and changing teams.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\tests\round_testcase;

/**
 * Who is in which team, and who may change it.
 *
 * @covers \mod_twostage\local\team_service
 * @covers \mod_twostage\local\start_check
 * @covers \mod_twostage\local\room
 */
#[\PHPUnit\Framework\Attributes\CoversClass(team_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(start_check::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(room::class)]
final class team_service_test extends round_testcase {
    #[\Override]
    protected function setUp(): void {
        // A refusal rolls back. Inside of the transaction around a test nothing could be written after it.
        $this->preventResetByRollback();
        parent::setUp();
    }

    /**
     * Expects a refusal.
     *
     * @param string $code End of the language key.
     * @param callable $work What is refused.
     */
    private function refused(string $code, callable $work): void {
        try {
            $work();
        } catch (refusal $e) {
            $this->assertSame('refuse_' . $code, $e->errorcode);
            return;
        }
        $this->fail("Not refused: $code");
    }

    /**
     * Sizes of all teams.
     *
     * @param activity $activity Activity.
     * @return int[]
     */
    private function sizes(activity $activity): array {
        $sizes = array_map(fn($team) => count(team_service::members($team)), access::staff_teams($activity));
        rsort($sizes);
        return $sizes;
    }

    /**
     * Drawing teams takes everybody who is free, and only them.
     */
    public function test_draw(): void {
        $this->world(9);
        $activity = $this->activity();
        team_service::set_person($activity, (int)$this->students[8]->id, ['present' => presence::ABSENT]);
        team_service::set_person($activity, (int)$this->students[0]->id, ['present' => presence::HERE]);
        team_service::set_person($activity, (int)$this->students[1]->id, ['present' => presence::HERE]);
        $this->assertSame(1, team_service::draw($activity, 0, 4, true, false));
        $this->assertSame([2], $this->sizes($activity));
        $this->assertSame(2, team_service::draw($activity, 0, 3, false, true));
        $this->assertSame([3, 3, 2], $this->sizes($activity));
        $this->assertSame(activity::WAITING, $activity->record->state);
        $this->refused('nobody', fn() => team_service::draw($activity, 0, 3, false, false));
        foreach (access::staff_teams($activity) as $team) {
            $this->assertSame('drawn', $team->origin);
            $this->assertMatchesRegularExpression('/^Team \d$/', $team->name);
        }
        $this->assertSame(3, team_service::remove_all($activity, 0));
        $this->assertSame(activity::SETUP, $activity->record->state);
    }

    /**
     * Groups of the course become teams, and large ones are divided.
     */
    public function test_from_groups(): void {
        $this->world(9);
        $generator = $this->getDataGenerator();
        $small = $generator->create_group(['courseid' => $this->course->id, 'name' => 'Lab A & B']);
        $large = $generator->create_group(['courseid' => $this->course->id, 'name' => 'Lab 2']);
        $empty = $generator->create_group(['courseid' => $this->course->id, 'name' => 'Nobody']);
        foreach ($this->students as $i => $student) {
            groups_add_member($i < 3 ? $small : $large, $student);
        }
        $activity = $this->activity();
        $this->refused('nobody', fn() => team_service::from_groups($activity, [(int)$empty->id], 3));
        $this->refused('group', fn() => team_service::from_groups($activity, [99999], 3));
        $this->assertSame(3, team_service::from_groups($activity, [(int)$small->id, (int)$large->id], 3));
        $names = array_column(access::staff_teams($activity), 'name');
        $this->assertSame(['Lab 2 1', 'Lab 2 2', 'Lab A & B'], $names);
    }

    /**
     * Moving, splitting, joining and removing before the start.
     */
    public function test_changes_before_the_start(): void {
        $this->world(5);
        $activity = $this->activity();
        $one = $this->team($activity, [0, 1, 2, 3]);
        $ids = array_map(fn($student) => (int)$student->id, $this->students);
        team_service::split($activity, (int)$one->id);
        $this->assertSame([2, 2], $this->sizes($activity));
        $this->refused('toosmall', fn() => team_service::split($activity, (int)$one->id));
        $two = array_values(array_filter(access::staff_teams($activity), fn($team) => $team->id != $one->id))[0];
        team_service::move($activity, $ids[4], (int)$two->id);
        team_service::move($activity, $ids[0], (int)$two->id);
        $this->assertSame([4, 1], $this->sizes($activity));
        team_service::move($activity, $ids[0], 0);
        $this->assertSame([3, 1], $this->sizes($activity));
        team_service::join_teams($activity, (int)$two->id, (int)$one->id);
        $this->assertSame([4], $this->sizes($activity));
        team_service::rename($activity, (int)$one->id, "  <b>Ann</b> &\n friends ", 'Row 4');
        $this->assertSame('Ann & friends', $this->row($one)->name);
        $this->refused('name', fn() => team_service::rename($activity, (int)$one->id, ' ', ''));
        team_service::remove($activity, (int)$one->id);
        $this->assertSame([], $this->sizes($activity));
        $this->assertSame(5, count(team_service::without_team($activity, 0, false)));
    }

    /**
     * After the start, people can only be added, and after handing in nothing changes.
     */
    public function test_changes_after_the_start(): void {
        [$activity, $team] = $this->running();
        $late = (int)$this->students[3]->id;
        $inside = (int)$this->students[0]->id;
        $other = $this->team($activity, []);
        $this->refused('teamstarted', fn() => team_service::move($activity, $inside, (int)$other->id));
        $this->refused('teamstarted', fn() => team_service::remove($activity, (int)$team->id));
        team_service::move($activity, $late, (int)$other->id);
        team_service::move($activity, $late, (int)$team->id);
        $this->assertContains($late, team_service::members($team));
        $this->assertSame((int)$team->qubaid, (int)$this->row($team)->qubaid);
        $this->setUser($this->students[3]);
        $this->assertSame(1, (int)team_service::seen($activity, $late, true)->tookpart);
        $this->setAdminUser();
        round_service::end($activity, [$this->row($team)]);
        $new = (int)$this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
        $this->refused('handedin', fn() => team_service::move($activity, $new, (int)$team->id));
    }

    /**
     * A sheet with questions of the members is thrown away when they change.
     */
    public function test_personal_sheet_follows_the_members(): void {
        global $DB;
        $this->world(3);
        $activity = $this->activity();
        $team = round_service::prepare($activity, $this->team($activity, [0, 1]));
        team_service::move($activity, (int)$this->students[2]->id, (int)$team->id);
        $this->assertSame((int)$team->qubaid, (int)$this->row($team)->qubaid);
        $DB->set_field('twostage_team', 'personal', 1, ['id' => $team->id]);
        team_service::move($activity, (int)$this->students[2]->id, 0);
        $this->assertSame(0, (int)$this->row($team)->qubaid);
    }

    /**
     * Joining with a code: wrong ones are counted, full and started teams stay closed.
     */
    public function test_join_by_code(): void {
        $this->world(4);
        $activity = $this->activity(['teamsize' => 2]);
        team_service::empty_teams($activity, 0, 2);
        [$one, $two] = array_values(access::staff_teams($activity));
        $ids = array_map(fn($student) => (int)$student->id, $this->students);
        $spaced = ' ' . strtolower(substr($one->code, 0, 2)) . ' ' . substr($one->code, 2);
        team_service::join_by_code($activity, $ids[0], $spaced);
        team_service::join_by_code($activity, $ids[0], $one->code);
        $this->refused('hasteam', fn() => team_service::join_by_code($activity, $ids[0], $two->code));
        team_service::join_by_code($activity, $ids[1], $one->code);
        $this->refused('full', fn() => team_service::join_by_code($activity, $ids[2], $one->code));
        $this->assertSame([2, 0], $this->sizes($activity));
        for ($i = 0; $i < 6; $i++) {
            $this->refused('code', fn() => team_service::join_by_code($activity, $ids[3], 'AAAA'));
        }
        $this->refused('tries', fn() => team_service::join_by_code($activity, $ids[3], $two->code));
        round_service::start($activity, [$this->row($two)]);
        $this->refused('joinlate', fn() => team_service::join_by_code($activity, $ids[2], $two->code));
    }

    /**
     * With separate groups, staff reach only people and teams of their own groups.
     */
    public function test_separate_groups(): void {
        $this->world(4);
        $generator = $this->getDataGenerator();
        $mine = $generator->create_group(['courseid' => $this->course->id]);
        $theirs = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($mine, $this->students[0]);
        groups_add_member($mine, $this->students[1]);
        groups_add_member($theirs, $this->students[2]);
        $assistant = $generator->create_and_enrol($this->course, 'teacher');
        groups_add_member($mine, $assistant);
        $activity = $this->activity(['groupmode' => SEPARATEGROUPS]);
        $foreign = $this->team($activity, [2], ['groupid' => $theirs->id, 'code' => 'ZZZZ']);
        $this->setUser($assistant);
        $this->refused('group', fn() => team_service::draw($activity, 0, 2, false, false));
        $this->refused('group', fn() => team_service::empty_teams($activity, (int)$theirs->id, 2));
        $this->assertSame(1, team_service::draw($activity, (int)$mine->id, 2, false, false));
        $this->assertCount(1, access::staff_teams($activity));
        $this->refused('team', fn() => team_service::move($activity, (int)$this->students[0]->id, (int)$foreign->id));
        foreach ([2, 3] as $number) {
            $this->refused('person', fn() => team_service::set_person($activity, (int)$this->students[$number]->id, [
                'present' => presence::ABSENT,
            ]));
        }
        $this->assertSame(1, team_service::remove_all($activity, 0));
        $this->setAdminUser();
        team_service::move($activity, (int)$this->students[2]->id, 0);
        $this->refused('code', fn() => team_service::join_by_code($activity, (int)$this->students[0]->id, 'ZZZZ'));
    }

    /**
     * The list before the start names everything that is open.
     */
    public function test_start_check(): void {
        global $DB;
        $this->world(6, self::QUESTIONS, ['attempts' => 2]);
        $activity = $this->activity();
        $look = function () use ($activity, $DB) {
            $quiz = source_quiz::of($activity);
            $people = array_map(fn($user) => $user->lastname, access::people($activity));
            $fields = 'userid, teamid, present, admitted, excused';
            $members = $DB->get_records('twostage_member', ['twostageid' => $activity->id()], '', $fields);
            return start_check::look(
                $activity,
                access::staff_teams($activity),
                $people,
                $members,
                $quiz->progress(array_keys($people))
            );
        };
        $this->assertSame(['noteams'], array_column($look(), 'code'));
        $this->answer_alone($this->students[0]);
        $this->answer_alone($this->students[1]);
        $this->answer_alone($this->students[2], [], false);
        $this->answer_alone($this->students[4]);
        $this->team($activity, [0, 1, 2, 3]);
        $this->team($activity, []);
        $this->redirectHook(
            \mod_twostage\hook\individual_part_ready::class,
            fn($hook) => $hook->not_ready((int)$this->students[1]->id)
        );
        $items = array_column($look(), null, 'code');
        $names = fn($code) => $items[$code]['names'];
        $this->assertSame([$this->students[2]->lastname], $names('writing'));
        $this->assertSame([$this->students[3]->lastname], $names('never'));
        $this->assertSame([$this->students[1]->lastname], $names('late'));
        $this->assertSame([$this->students[4]->lastname], $names('noteam'));
        $this->assertCount(2, $names('again'));
        $this->assertSame(['Team 2'], $names('small'));
        $this->assertSame([], array_filter($items, fn($item) => $item['stop']));
        $this->assertSame(1, room::writing($activity, 0));
        $this->answer_alone($this->students[5], [], false);
        $this->assertSame(1, room::writing($activity, 0));
        $this->mock_clock_with_frozen(time() + 60);
        $this->assertSame(2, room::writing($activity, 0));
    }

    /**
     * Opening the page counts as being there, unless staff have said otherwise.
     */
    public function test_presence(): void {
        $this->world(2);
        $activity = $this->activity();
        $this->assertSame(presence::HERE, (int)team_service::seen($activity, (int)$this->students[0]->id)->present);
        team_service::set_person($activity, (int)$this->students[0]->id, ['present' => presence::ABSENT]);
        $member = team_service::seen($activity, (int)$this->students[0]->id, true);
        $this->assertSame([presence::ABSENT, 0], [(int)$member->present, (int)$member->tookpart]);
        $team = $this->team($activity, [1]);
        team_service::set_person($activity, (int)$this->students[1]->id, ['present' => presence::ABSENT, 'teamid' => 0]);
        $this->assertSame([(int)$this->students[1]->id], team_service::members($team));
        $this->refused('absent', fn() => access::require_team_member(
            $activity,
            (int)$team->id,
            (int)$this->students[1]->id
        ));
    }
}
