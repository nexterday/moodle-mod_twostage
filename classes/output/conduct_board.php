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
 * Who is ready, and the teams.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\presence;
use mod_twostage\local\source_quiz;
use mod_twostage\local\start_check;
use mod_twostage\local\team_state;
use stdClass;

/**
 * Everything on the page for the day of the exam that changes by itself.
 */
final class conduct_board implements renderable, templatable {
    /** @var array[] People by id: id, name, initials. */
    private array $people = [];

    /** @var stdClass[] Rows of twostage_member by user id. */
    private array $members;

    /** @var stdClass[] Individual part by user id. */
    private array $progress;

    /** @var stdClass[] Teams. */
    private array $teams;

    /**
     * Loads people and teams the current person may see.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group, 0 for all.
     */
    public function __construct(
        /** @var activity Activity. */
        private readonly activity $activity,
        /** @var int Group. */
        private readonly int $groupid,
    ) {
        global $DB;
        foreach (access::people($activity, $groupid) as $user) {
            $this->people[(int)$user->id] = person::export($user, $activity->context);
        }
        $this->members = $DB->get_records(
            'twostage_member',
            ['twostageid' => $activity->id()],
            'id',
            'userid, teamid, present, admitted, excused, tookpart'
        );
        $this->teams = array_filter(
            access::staff_teams($activity),
            fn($team) => !$groupid || (int)$team->groupid === $groupid || $this->has_people($team)
        );
        $this->progress = source_quiz::of($activity)?->progress(array_keys($this->people))
            ?? array_map(fn() => (object)['state' => source_quiz::DONE, 'until' => 0], $this->people);
    }

    /**
     * Whether somebody of the shown group is in a team.
     *
     * @param stdClass $team Team.
     * @return bool
     */
    private function has_people(stdClass $team): bool {
        foreach (array_keys($this->people) as $userid) {
            if ((int)($this->members[$userid]->teamid ?? 0) === (int)$team->id) {
                return true;
            }
        }
        return false;
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $byteam = [];
        $free = [];
        foreach ($this->people as $userid => $person) {
            $teamid = (int)($this->members[$userid]->teamid ?? 0);
            if (isset($this->teams[$teamid])) {
                $byteam[$teamid][] = $this->person($person, $teamid);
            } else if (!$teamid) {
                $free[] = $this->person($person, 0);
            }
        }
        $check = start_check::look(
            $this->activity,
            $this->teams,
            array_column($this->people, 'name', 'id'),
            $this->members,
            $this->progress
        );
        return [
            'summary' => $this->summary(),
            'check' => $check,
            'ready' => !$check,
            'teams' => array_values(array_map(fn($team) => $this->team($team, $byteam[$team->id] ?? []), $this->teams)),
            'hasteams' => (bool)$this->teams,
            'canremove' => (bool)array_filter($this->teams, fn($team) => $team->state === team_state::FORMED),
            'free' => $free,
            'freecount' => count($free),
            'nobody' => !$this->people,
        ];
    }

    /**
     * How far the people are with the individual part.
     *
     * @return array
     */
    private function summary(): array {
        $count = array_fill_keys([source_quiz::DONE, source_quiz::WRITING, source_quiz::OVERDUE, source_quiz::NONE], 0);
        foreach ($this->progress as $item) {
            $count[$item->state]++;
        }
        $all = count($this->people);
        $here = array_filter(
            array_intersect_key($this->members, $this->people),
            fn($member) => (int)$member->present === presence::HERE
        );
        return [
            'all' => $all,
            'done' => $count[source_quiz::DONE],
            'percent' => $all ? (int)floor(100 * $count[source_quiz::DONE] / $all) : 0,
            'figures' => [
                ['name' => get_string('figure_writing', 'mod_twostage'), 'value' => $count[source_quiz::WRITING]],
                ['name' => get_string('figure_overdue', 'mod_twostage'), 'value' => $count[source_quiz::OVERDUE]],
                ['name' => get_string('figure_never', 'mod_twostage'), 'value' => $count[source_quiz::NONE]],
                ['name' => get_string('figure_here', 'mod_twostage'), 'value' => count($here)],
            ],
        ];
    }

    /**
     * One person.
     *
     * @param array $person With id, name and initials.
     * @param int $teamid Team, 0 for none.
     * @return array
     */
    private function person(array $person, int $teamid): array {
        $member = $this->members[$person['id']] ?? null;
        $progress = $this->progress[$person['id']];
        $present = (int)($member->present ?? presence::UNKNOWN);
        $admitted = (bool)($member->admitted ?? false);
        $status = match (true) {
            (bool)($member->excused ?? false) => 'excused',
            $present === presence::ABSENT => 'absent',
            $progress->state === source_quiz::DONE => $present === presence::HERE ? 'here' : 'done',
            $admitted => 'admitted',
            default => $progress->state,
        };
        $until = $progress->until ? userdate($progress->until, get_string('strftimetime', 'langconfig')) : '';
        return $person + [
            'teamid' => $teamid,
            'status' => $status,
            'statusname' => $status === source_quiz::WRITING && $until !== ''
                ? get_string('status_writinguntil', 'mod_twostage', $until)
                : get_string('status_' . $status, 'mod_twostage'),
            'here' => $present === presence::HERE,
            'admitted' => $admitted,
            'canadmit' => $progress->state !== source_quiz::DONE,
        ];
    }

    /**
     * One team.
     *
     * @param stdClass $team Row of twostage_team.
     * @param array[] $people Its people.
     * @return array
     */
    private function team(stdClass $team, array $people): array {
        return [
            'id' => (int)$team->id,
            'name' => $team->name,
            'place' => $team->place,
            'code' => $team->code,
            'state' => $team->state,
            'statename' => get_string('teamstate_' . $team->state, 'mod_twostage'),
            'formed' => $team->state === team_state::FORMED,
            'people' => $people,
            'count' => count($people),
            'empty' => !$people,
            'cansplit' => count($people) >= 4,
        ];
    }
}
