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
 * Tests for the rules who may see what.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\tests\round_testcase;

/**
 * Members, staff and groups.
 *
 * @covers \mod_twostage\local\access
 * @covers \mod_twostage\local\display
 */
#[\PHPUnit\Framework\Attributes\CoversClass(access::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(display::class)]
final class access_test extends round_testcase {
    /**
     * Why somebody is refused at the page of a team.
     *
     * @param activity $activity Activity.
     * @param \stdClass $team Team.
     * @param int $userid Person.
     * @return string Empty if the person may enter.
     */
    private function reason(activity $activity, \stdClass $team, int $userid): string {
        try {
            access::require_team_member($activity, (int)$team->id, $userid);
            return '';
        } catch (refusal $e) {
            return $e->errorcode;
        }
    }

    /**
     * Only members who have finished alone enter.
     */
    public function test_members(): void {
        global $DB;
        $this->world(4);
        $this->answer_alone($this->students[0]);
        $this->answer_alone($this->students[1], [], false);
        $this->answer_alone($this->students[3]);
        $activity = $this->activity();
        $team = $this->team($activity, [0, 1, 2]);
        $other = $this->team($activity, [3]);
        $ids = array_map(fn($student) => (int)$student->id, $this->students);
        $this->assertSame('', $this->reason($activity, $team, $ids[0]));
        $this->assertSame('refuse_alone', $this->reason($activity, $team, $ids[1]));
        $this->assertSame('refuse_alone', $this->reason($activity, $team, $ids[2]));
        $this->assertSame('refuse_team', $this->reason($activity, $team, $ids[3]));
        $this->assertSame('refuse_team', $this->reason($activity, $other, $ids[0]));
        $DB->set_field('twostage_member', 'admitted', 1, ['userid' => $ids[2]]);
        $this->assertSame('', $this->reason($activity, $team, $ids[2]));
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $ids[0]]);
        \cache_helper::purge_all();
        $this->assertSame('refuse_notenrolled', $this->reason($activity, $team, $ids[0]));
    }

    /**
     * With separate groups a teacher sees the teams of the own groups, and in no group nobody.
     */
    public function test_separate_groups(): void {
        $this->world(4);
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $this->course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $this->students[0]->id]);
        $assistant = $generator->create_and_enrol($this->course, 'teacher');
        $activity = $this->activity(['groupmode' => SEPARATEGROUPS]);
        $own = $this->team($activity, [0], ['groupid' => $group->id]);
        $foreign = $this->team($activity, [1, 2]);

        $this->setUser($assistant);
        $this->assertSame([], access::visible_groups($activity));
        $this->assertSame([], access::staff_teams($activity));
        $this->assertSame([], access::people($activity));
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $assistant->id]);
        $this->assertSame([(int)$own->id], array_keys(access::staff_teams($activity)));
        $this->assertSame([(int)$this->students[0]->id], array_keys(access::people($activity)));
        $this->setUser($this->teacher);
        $this->assertCount(2, access::staff_teams($activity));
        $this->setUser($assistant);
        $this->expectException(refusal::class);
        access::staff_team($activity, (int)$foreign->id);
    }

    /**
     * A suspended teacher keeps the role but has no right any more.
     */
    public function test_suspended_teacher(): void {
        global $DB;
        $this->world(0);
        $activity = $this->activity();
        $this->setUser($this->teacher);
        $this->assertTrue(access::may($activity, 'conduct'));
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->teacher->id]);
        \cache_helper::purge_all();
        $this->assertFalse(access::may($activity, 'conduct'));
        $this->expectException(\required_capability_exception::class);
        access::require_staff($activity, 'conduct');
    }

    /**
     * What is shown of a question: nothing before the start, nothing between handing in and release.
     */
    public function test_display(): void {
        global $DB;
        $this->world(4);
        foreach ($this->students as $student) {
            $this->answer_alone($student);
        }
        $activity = $this->activity();
        $team = round_service::prepare($activity, $this->team($activity, [0, 1]));
        $member = (int)$this->students[0]->id;
        $stranger = (int)$this->students[3]->id;
        $this->setUser($this->students[0]);
        $this->assertNull(display::for_person($activity, $team, $member));
        round_service::start($activity, [$team]);
        $team = $this->row($team);
        $shown = display::for_person($activity, $team, $member);
        $this->assertTrue($shown->readonly);
        $this->assertSame(\question_display_options::HIDDEN, $shown->rightanswer);
        $this->assertSame(\question_display_options::HIDDEN, $shown->feedback);
        $this->assertNull(display::for_person($activity, $team, $stranger));
        round_service::end($activity, [$team]);
        $team = $this->row($team);
        $this->assertNull(display::for_person($activity, $team, $member));
        $DB->set_field('twostage', 'timereleased', time(), ['id' => $activity->id()]);
        $activity->refresh();
        $this->hide_quiz_marks(false);
        $this->assertSame(\question_display_options::VISIBLE, display::for_person($activity, $team, $member)->rightanswer);
        $this->assertNull(display::for_person($activity, $team, $stranger));
        $this->setUser($this->teacher);
        $this->assertNotNull(display::for_person($activity, $team, (int)$this->teacher->id));
    }
}
