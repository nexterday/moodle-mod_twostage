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
 * Forms and changes teams.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\completion\custom_completion;
use stdClass;

/**
 * The only place that changes who is in which team.
 *
 * Every change runs under the lock of the round and then under that of the teams concerned, always in this order. So a
 * change can never meet the start of a team halfway.
 */
final class team_service {
    /** @var int Largest number of teams in one activity. */
    public const MAXTEAMS = 400;

    /** @var int Largest number of people in one team. */
    public const MAXSIZE = 12;

    /** @var int Wrong codes a person may type within a minute. */
    private const TRIES = 6;

    /**
     * Draws teams from people who have none.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group of the teams, 0 for the whole course.
     * @param int $size Wanted size.
     * @param bool $here Only people who are in the room.
     * @param bool $mixed Strong and less strong people together. Only for staff who may see the results of the quiz.
     * @return int Number of new teams.
     */
    public static function draw(activity $activity, int $groupid, int $size, bool $here, bool $mixed): int {
        self::require_group($activity, $groupid);
        $size = max(2, min(self::MAXSIZE, $size));
        return self::change($activity, function () use ($activity, $groupid, $size, $here, $mixed) {
            $userids = self::without_team($activity, $groupid, $here);
            if (!$userids) {
                throw new refusal('nobody');
            }
            $quiz = $mixed ? source_quiz::of($activity) : null;
            if ($quiz) {
                require_capability('mod/quiz:viewreports', $quiz->context);
                $percentages = array_map(fn($result) => $result->percent, $quiz->percentages($userids));
                $teams = team_maker::mixed($percentages, $size);
            } else {
                $teams = team_maker::random($userids, $size);
            }
            foreach ($teams as $members) {
                // How a team was made is not stored. Otherwise it would say something about the results of its members.
                $team = self::insert($activity, $groupid, '', 'drawn');
                self::put($activity, $team, $members, $here ? presence::HERE : null);
            }
            return count($teams);
        });
    }

    /**
     * Makes teams from groups of the course.
     *
     * @param activity $activity Activity.
     * @param int[] $groupids Groups. Each becomes one team, a large one several teams.
     * @param int $size Wanted size for groups that are too large for one team.
     * @return int Number of new teams.
     */
    public static function from_groups(activity $activity, array $groupids, int $size): int {
        $menu = access::group_menu($activity);
        $separate = (int)groups_get_activity_groupmode($activity->cm) === SEPARATEGROUPS;
        return self::change($activity, function () use ($activity, $groupids, $size, $menu, $separate) {
            $made = 0;
            foreach (array_unique($groupids) as $groupid) {
                if (!isset($menu[$groupid])) {
                    throw new refusal('group');
                }
                $userids = self::without_team($activity, $groupid, false);
                $teams = count($userids) > max(5, $size) ? team_maker::random($userids, $size) : array_filter([$userids]);
                foreach ($teams as $number => $members) {
                    $name = \core_text::substr($menu[$groupid], 0, 90) . (count($teams) > 1 ? ' ' . ($number + 1) : '');
                    $team = self::insert($activity, $separate ? $groupid : 0, $name, 'group');
                    self::put($activity, $team, $members, null);
                    $made++;
                }
            }
            if (!$made) {
                throw new refusal('nobody');
            }
            return $made;
        });
    }

    /**
     * Makes empty teams. People join them with the code, or staff put them in.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group of the teams, 0 for the whole course.
     * @param int $number Number of teams.
     * @return int Number of new teams.
     */
    public static function empty_teams(activity $activity, int $groupid, int $number): int {
        self::require_group($activity, $groupid);
        $number = max(1, min(self::MAXTEAMS, $number));
        return self::change($activity, function () use ($activity, $groupid, $number) {
            for ($i = 0; $i < $number; $i++) {
                self::insert($activity, $groupid, '', 'code');
            }
            return $number;
        });
    }

    /**
     * Moves a person to another team, or out of all teams.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @param int $teamid Team, 0 for none.
     */
    public static function move(activity $activity, int $userid, int $teamid): void {
        self::require_person($activity, $userid);
        $target = $teamid ? access::staff_team($activity, $teamid) : null;
        self::change($activity, function () use ($activity, $userid, $target) {
            global $DB;
            $member = access::member($activity, $userid);
            $old = $member && $member->teamid ? $DB->get_record('twostage_team', ['id' => $member->teamid]) : null;
            if ($old && $target && (int)$old->id === (int)$target->id) {
                return;
            }
            if ($old) {
                self::take_out($activity, $old, [$userid]);
            }
            if ($target) {
                self::put($activity, $target, [$userid], null);
            }
        });
    }

    /**
     * Puts all people of one team into another and removes the empty one.
     *
     * @param activity $activity Activity.
     * @param int $teamid Team that goes.
     * @param int $intoid Team that stays.
     */
    public static function join_teams(activity $activity, int $teamid, int $intoid): void {
        $from = access::staff_team($activity, $teamid);
        $into = access::staff_team($activity, $intoid);
        if ((int)$from->id === (int)$into->id) {
            return;
        }
        self::change($activity, function () use ($activity, $from, $into) {
            $userids = self::members($from);
            self::take_out($activity, $from, $userids);
            self::put($activity, $into, $userids, null);
            self::delete($from);
        });
    }

    /**
     * Splits a team into two halves.
     *
     * @param activity $activity Activity.
     * @param int $teamid Team.
     */
    public static function split(activity $activity, int $teamid): void {
        $team = access::staff_team($activity, $teamid);
        self::change($activity, function () use ($activity, $team) {
            $userids = self::members($team);
            if (count($userids) < 4) {
                throw new refusal('toosmall');
            }
            $half = array_slice($userids, (int)ceil(count($userids) / 2));
            self::take_out($activity, $team, $half);
            self::put($activity, self::insert($activity, (int)$team->groupid, '', 'hand'), $half, null);
        });
    }

    /**
     * Removes a team that has not started. Its people have no team afterwards.
     *
     * @param activity $activity Activity.
     * @param int $teamid Team.
     */
    public static function remove(activity $activity, int $teamid): void {
        $team = access::staff_team($activity, $teamid);
        self::change($activity, function () use ($activity, $team) {
            self::take_out($activity, $team, self::members($team));
            self::delete($team);
        });
    }

    /**
     * Removes all teams the current person may see and that have not started.
     *
     * @param activity $activity Activity.
     * @param int $groupid Only teams of this group, 0 for all.
     * @return int Number of removed teams.
     */
    public static function remove_all(activity $activity, int $groupid): int {
        $teams = array_filter(
            access::staff_teams($activity),
            fn($team) => $team->state === team_state::FORMED && (!$groupid || (int)$team->groupid === $groupid)
        );
        return self::change($activity, function () use ($activity, $teams) {
            foreach ($teams as $team) {
                self::take_out($activity, $team, self::members($team));
                self::delete($team);
            }
            return count($teams);
        });
    }

    /**
     * Changes name and place of a team.
     *
     * @param activity $activity Activity.
     * @param int $teamid Team.
     * @param string $name Name.
     * @param string $place Place in the room, may be empty.
     */
    public static function rename(activity $activity, int $teamid, string $name, string $place): void {
        $team = access::staff_team($activity, $teamid);
        $name = self::text($name);
        if ($name === '') {
            throw new refusal('name');
        }
        locks::team((int)$team->id, function () use ($team, $name, $place) {
            global $DB;
            $fresh = $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
            answer_service::touch($fresh, true, ['name' => $name, 'place' => self::text($place)]);
        });
    }

    /**
     * Notes whether a person is in the room, may join without an individual part, or is excused.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @param array $values Fields of twostage_member: present, admitted, excused, excusereason.
     */
    public static function set_person(activity $activity, int $userid, array $values): void {
        self::require_person($activity, $userid);
        $values = array_intersect_key($values, array_flip(['present', 'admitted', 'excused', 'excusereason']));
        locks::round($activity->id(), function () use ($activity, $userid, $values) {
            global $DB;
            $member = self::row($activity, $userid);
            $DB->update_record('twostage_member', (object)(['id' => $member->id] + $values));
            foreach (array_keys($values) as $field) {
                if ($field !== 'excusereason') {
                    journal::add($activity->id(), (int)$member->teamid, 'person_' . $field);
                }
            }
        });
    }

    /**
     * Corrects after the round whether somebody took part. The team may have worked on one laptop without ticking names.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @param string $part yes, no or excused.
     * @param string $reason Reason for staff.
     */
    public static function correct_part(activity $activity, int $userid, string $part, string $reason): void {
        self::require_person($activity, $userid);
        if (!in_array($part, ['yes', 'no', 'excused'], true)) {
            throw new refusal('action');
        }
        locks::round($activity->id(), function () use ($activity, $userid, $part, $reason) {
            global $DB;
            $member = self::row($activity, $userid);
            if ($part === 'yes' && !$member->teamid) {
                throw new refusal('noteam');
            }
            $DB->update_record('twostage_member', (object)[
                'id' => $member->id,
                'tookpart' => (int)($part === 'yes' || ($part === 'excused' && $member->tookpart)),
                'excused' => (int)($part === 'excused'),
                'excusereason' => \core_text::substr(self::text($reason), 0, 255),
            ]);
            journal::add($activity->id(), (int)$member->teamid, 'person_' . ($part === 'excused' ? 'excused' : 'tookpart'));
        });
        result_service::calculate($activity, [$userid]);
        custom_completion::update($activity, [$userid]);
    }

    /**
     * Somebody has opened the waiting room or the page of the team.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @param bool $working Whether the team is answering at this moment.
     * @return stdClass Row of twostage_member.
     */
    public static function seen(activity $activity, int $userid, bool $working = false): stdClass {
        global $DB;
        $member = access::member($activity, $userid)
            ?? locks::round($activity->id(), fn() => self::row($activity, $userid));
        $now = self::now();
        $values = [];
        if ((int)$member->present === presence::UNKNOWN) {
            $values['present'] = presence::HERE;
        }
        if ($working && !$member->tookpart && (int)$member->present !== presence::ABSENT) {
            $values['tookpart'] = 1;
        }
        // Hundreds of pages ask every few seconds. One note a minute is exact enough.
        if ($values || $now - (int)$member->timeseen >= MINSECS) {
            $values['timeseen'] = $now;
            $DB->update_record('twostage_member', (object)(['id' => $member->id] + $values));
            foreach ($values as $name => $value) {
                $member->$name = $value;
            }
        }
        return $member;
    }

    /**
     * A student joins a team with its code.
     *
     * @param activity $activity Activity.
     * @param int $userid Student.
     * @param string $code Code as typed.
     */
    public static function join_by_code(activity $activity, int $userid, string $code): void {
        global $DB;
        $code = \core_text::strtoupper(preg_replace('/\s+/', '', $code));
        // Counted outside of the lock and its transaction. A refusal must not undo the count.
        $tries = $DB->count_records_select(
            'twostage_log',
            'twostageid = ? AND userid = ? AND action = ? AND timecreated > ?',
            [$activity->id(), $userid, 'wrongcode', self::now() - MINSECS]
        );
        if ($tries >= self::TRIES) {
            throw new refusal('tries');
        }
        $conditions = ['twostageid' => $activity->id(), 'code' => $code, 'rehearsal' => 0];
        $team = $code === '' ? false : $DB->get_record('twostage_team', $conditions);
        if (!$team || !self::group_fits($activity, $team, $userid)) {
            journal::add($activity->id(), 0, 'wrongcode', '', $userid);
            throw new refusal('code');
        }
        self::change($activity, function () use ($activity, $team, $userid) {
            global $DB;
            $member = access::member($activity, $userid);
            if ($member && (int)$member->teamid === (int)$team->id) {
                return;
            }
            if ($member && $member->teamid) {
                throw new refusal('hasteam');
            }
            $fresh = $DB->get_record('twostage_team', ['id' => $team->id]);
            if (!$fresh || $fresh->state !== team_state::FORMED) {
                throw new refusal('joinlate');
            }
            if (count(self::members($fresh)) >= (int)$activity->record->teamsize) {
                throw new refusal('full');
            }
            self::put($activity, $fresh, [$userid], presence::HERE);
        });
    }

    /**
     * People who can take part and have no team.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group, 0 for everybody the current person may see.
     * @param bool $here Only people in the room.
     * @return int[]
     */
    public static function without_team(activity $activity, int $groupid, bool $here): array {
        global $DB;
        $rows = $DB->get_records('twostage_member', ['twostageid' => $activity->id()], '', 'userid, teamid, present, excused');
        $free = [];
        foreach (array_keys(access::people($activity, $groupid)) as $userid) {
            $row = $rows[$userid] ?? null;
            $blocked = $row && ($row->teamid || $row->excused || (int)$row->present === presence::ABSENT);
            if (!$blocked && (!$here || ($row && (int)$row->present === presence::HERE))) {
                $free[] = (int)$userid;
            }
        }
        return $free;
    }

    /**
     * People of a team.
     *
     * @param stdClass $team Row of twostage_team.
     * @return int[]
     */
    public static function members(stdClass $team): array {
        global $DB;
        if ($team->rehearsal) {
            return [(int)$team->ownerid];
        }
        return array_map('intval', $DB->get_fieldset_select('twostage_member', 'userid', 'teamid = ? ORDER BY id', [$team->id]));
    }

    /**
     * Runs a change of teams and brings the state of the round up to date.
     *
     * @param activity $activity Activity.
     * @param callable $work Change.
     * @return mixed Result of the change.
     */
    private static function change(activity $activity, callable $work): mixed {
        $result = locks::round($activity->id(), $work);
        round_service::sync($activity);
        return $result;
    }

    /**
     * Creates a team.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group, 0 for none.
     * @param string $name Name, empty for the next number.
     * @param string $origin How it was made: drawn, group, code or hand.
     * @return stdClass Row of twostage_team.
     */
    private static function insert(activity $activity, int $groupid, string $name, string $origin): stdClass {
        global $DB;
        $conditions = ['twostageid' => $activity->id(), 'rehearsal' => 0];
        $existing = $DB->get_records_menu('twostage_team', $conditions, '', 'id, name');
        if (count($existing) >= self::MAXTEAMS) {
            throw new refusal('toomany', self::MAXTEAMS);
        }
        for ($i = count($existing) + 1; $name === '' || in_array($name, $existing, true); $i++) {
            $name = get_string('teamnumber', 'mod_twostage', $i);
        }
        $codes = $DB->get_fieldset('twostage_team', 'code', ['twostageid' => $activity->id()]);
        $team = (object)[
            'twostageid' => $activity->id(),
            'groupid' => $groupid,
            'name' => $name,
            'place' => '',
            'code' => team_maker::code($codes),
            'origin' => $origin,
            'state' => team_state::FORMED,
            'writerwindow' => '',
            'timecreated' => self::now(),
            'timemodified' => self::now(),
        ];
        $team->id = $DB->insert_record('twostage_team', $team);
        return $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
    }

    /**
     * Puts people into a team. Possible until the team has handed in.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team.
     * @param int[] $userids People without a team.
     * @param int|null $present Whether they are in the room, null to leave it as it is.
     */
    private static function put(activity $activity, stdClass $team, array $userids, ?int $present): void {
        locks::team((int)$team->id, function () use ($activity, $team, $userids, $present) {
            global $DB;
            $fresh = $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
            if (in_array($fresh->state, team_state::DONE, true)) {
                throw new refusal('handedin');
            }
            if (count(self::members($fresh)) + count($userids) > self::MAXSIZE) {
                throw new refusal('toolarge', self::MAXSIZE);
            }
            foreach ($userids as $userid) {
                $member = self::row($activity, $userid);
                $DB->update_record('twostage_member', (object)([
                    'id' => $member->id, 'teamid' => $fresh->id, 'timejoined' => self::now(),
                ] + ($present === null ? [] : ['present' => $present])));
            }
            self::members_changed($activity, $fresh);
        });
    }

    /**
     * Takes people out of a team. Possible only before the start.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team.
     * @param int[] $userids People.
     */
    private static function take_out(activity $activity, stdClass $team, array $userids): void {
        locks::team((int)$team->id, function () use ($activity, $team, $userids) {
            global $DB;
            $fresh = $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
            if ($fresh->state !== team_state::FORMED) {
                throw new refusal('teamstarted');
            }
            if ($userids) {
                [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                $DB->set_field_select('twostage_member', 'teamid', 0, "teamid = :teamid AND userid $in", $params + [
                    'teamid' => $fresh->id,
                ]);
            }
            self::members_changed($activity, $fresh);
        });
    }

    /**
     * Notes a change, and throws a prepared answer sheet away that depends on who is in the team.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Fresh row of twostage_team.
     */
    private static function members_changed(activity $activity, stdClass $team): void {
        if ($team->personal && $team->state === team_state::FORMED) {
            sheet::discard($team);
        }
        answer_service::touch($team, true);
        journal::add($activity->id(), (int)$team->id, 'teamchanged');
        \mod_twostage\event\team_changed::fire($activity, $team);
    }

    /**
     * Deletes a team without people.
     *
     * @param stdClass $team Row of twostage_team.
     */
    private static function delete(stdClass $team): void {
        locks::team((int)$team->id, function () use ($team) {
            global $DB;
            $fresh = $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
            sheet::discard($fresh);
            $DB->delete_records('twostage_team', ['id' => $team->id]);
        });
    }

    /**
     * Row of a person, created when it is missing. Call it under the lock of the round.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return stdClass Row of twostage_member.
     */
    private static function row(activity $activity, int $userid): stdClass {
        global $DB;
        $member = access::member($activity, $userid);
        if (!$member) {
            $DB->insert_record('twostage_member', (object)[
                'twostageid' => $activity->id(), 'userid' => $userid, 'excusereason' => '', 'timejoined' => self::now(),
            ]);
            $member = access::member($activity, $userid);
        }
        return $member;
    }

    /**
     * Stops unless the current person may work with this group.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group, 0 for the whole course.
     */
    private static function require_group(activity $activity, int $groupid): void {
        $visible = access::visible_groups($activity);
        if ($groupid ? !array_key_exists($groupid, access::group_menu($activity)) : $visible !== null) {
            throw new refusal('group');
        }
    }

    /**
     * Stops unless the current person may see this participant.
     *
     * @param activity $activity Activity.
     * @param int $userid Participant.
     */
    private static function require_person(activity $activity, int $userid): void {
        if (!access::is_participant($activity, $userid) || !access::shares_group($activity, $userid)) {
            throw new refusal('person');
        }
    }

    /**
     * Whether a student may join a team with regard to separate groups.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Team.
     * @param int $userid Student.
     * @return bool
     */
    private static function group_fits(activity $activity, stdClass $team, int $userid): bool {
        return !$team->groupid || groups_is_member((int)$team->groupid, $userid);
    }

    /**
     * Cleans a short text.
     *
     * @param string $text Text.
     * @return string
     */
    private static function text(string $text): string {
        return \core_text::substr(trim(preg_replace('/\s+/u', ' ', clean_param($text, PARAM_TEXT))), 0, 100);
    }

    /**
     * Time of the server.
     *
     * @return int
     */
    private static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }
}
