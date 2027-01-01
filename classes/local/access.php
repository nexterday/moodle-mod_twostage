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
 * Rights, groups and membership.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use stdClass;

/**
 * The only place that decides who may see or change what. Pages, services, tasks and exports all ask here.
 *
 * A capability alone is not enough anywhere: a suspended teacher keeps the role, and a teacher of one group has the
 * capability for the whole activity.
 */
final class access {
    /**
     * Stops people without a right, with Moodle's own message.
     *
     * @param activity $activity Activity.
     * @param string $capability Capability without the prefix, for example conduct.
     */
    public static function require_staff(activity $activity, string $capability): void {
        require_capability('mod/twostage:' . $capability, $activity->context);
        if (!self::may($activity, $capability)) {
            throw new \required_capability_exception(
                $activity->context,
                'mod/twostage:' . $capability,
                'nopermissions',
                ''
            );
        }
    }

    /**
     * Whether the current person has a staff right and is not suspended in the course.
     *
     * @param activity $activity Activity.
     * @param string $capability Capability without the prefix.
     * @return bool
     */
    public static function may(activity $activity, string $capability): bool {
        global $USER;
        if (!has_capability('mod/twostage:' . $capability, $activity->context)) {
            return false;
        }
        // Managers have a role and no enrolment. Somebody with an enrolment needs an active one.
        return self::has_active_enrolment($activity, (int)$USER->id)
            || !is_enrolled($activity->context)
            || is_viewing($activity->context);
    }

    /**
     * Whether a person has an enrolment that is active at this moment.
     *
     * The function is_enrolled() remembers the answer in the session of the current user, so somebody suspended in the
     * middle of an exam would stay in until the next login. This one asks the database.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return bool
     */
    private static function has_active_enrolment(activity $activity, int $userid): bool {
        global $CFG;
        require_once($CFG->libdir . '/enrollib.php');
        if ((int)$activity->course->id === (int)SITEID) {
            return true;
        }
        $until = enrol_get_enrolment_end($activity->course->id, $userid);
        return $until !== false && ($until === 0 || $until > time());
    }

    /**
     * Whether a person belongs to the students of this activity now.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return bool
     */
    public static function is_participant(activity $activity, int $userid): bool {
        return has_capability('mod/twostage:participate', $activity->context, $userid)
            && self::has_active_enrolment($activity, $userid);
    }

    /**
     * Groups whose people the current staff member may see.
     *
     * @param activity $activity Activity.
     * @return int[]|null Null for everybody. An empty list means nobody.
     */
    public static function visible_groups(activity $activity): ?array {
        global $USER;
        if (
            (int)groups_get_activity_groupmode($activity->cm) !== SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $activity->context)
        ) {
            return null;
        }
        $groups = groups_get_all_groups($activity->course->id, $USER->id, $activity->cm->groupingid, 'g.id', false, true);
        return array_map('intval', array_keys($groups));
    }

    /**
     * Whether the current staff member may see this person with regard to separate groups.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return bool
     */
    public static function shares_group(activity $activity, int $userid): bool {
        $visible = self::visible_groups($activity);
        foreach ($visible ?? [] as $groupid) {
            if (groups_is_member($groupid, $userid)) {
                return true;
            }
        }
        return $visible === null;
    }

    /**
     * Groups to choose from when teams are made, with names for plain text.
     *
     * @param activity $activity Activity.
     * @return string[] By group id.
     */
    public static function group_menu(activity $activity): array {
        $visible = self::visible_groups($activity);
        $menu = [];
        foreach (groups_get_all_groups($activity->course->id, 0, $activity->cm->groupingid, 'g.*', false, true) as $group) {
            if ($visible === null || in_array((int)$group->id, $visible, true)) {
                $menu[(int)$group->id] = format_string(
                    $group->name,
                    true,
                    ['context' => $activity->context, 'escape' => false]
                );
            }
        }
        return $menu;
    }

    /**
     * Whether the current staff member may see and change a team.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team.
     * @return bool
     */
    public static function can_see_team(activity $activity, stdClass $team): bool {
        if ((int)$team->twostageid !== $activity->id()) {
            return false;
        }
        $visible = self::visible_groups($activity);
        return $visible === null || in_array((int)$team->groupid, $visible, true);
    }

    /**
     * A team by id, if it belongs to this activity and the current staff member may see it.
     *
     * @param activity $activity Activity.
     * @param int $teamid Team.
     * @return stdClass
     */
    public static function staff_team(activity $activity, int $teamid): stdClass {
        global $DB;
        $team = $DB->get_record('twostage_team', ['id' => $teamid, 'twostageid' => $activity->id()]);
        if (!$team || !self::can_see_team($activity, $team)) {
            throw new refusal('team');
        }
        return $team;
    }

    /**
     * Teams the current staff member may see, in the order of their names.
     *
     * @param activity $activity Activity.
     * @param bool $rehearsal Whether teams of a rehearsal are wanted instead of real ones.
     * @return stdClass[]
     */
    public static function staff_teams(activity $activity, bool $rehearsal = false): array {
        global $DB;
        $teams = $DB->get_records('twostage_team', ['twostageid' => $activity->id(), 'rehearsal' => (int)$rehearsal], 'id');
        $visible = self::visible_groups($activity);
        if ($visible !== null) {
            $teams = array_filter($teams, fn($team) => in_array((int)$team->groupid, $visible, true));
        }
        uasort($teams, fn($a, $b) => strnatcasecmp($a->name, $b->name) ?: $a->id <=> $b->id);
        return $teams;
    }

    /**
     * Active students the current staff member may see.
     *
     * @param activity $activity Activity.
     * @param int $groupid Only this group, 0 for all visible ones.
     * @return stdClass[] By user id, with the fields needed for names and pictures.
     */
    public static function people(activity $activity, int $groupid = 0): array {
        $visible = self::visible_groups($activity);
        $fields = \core_user\fields::for_name()->with_userpic()->get_sql('u', false, '', '', false)->selects;
        if ($groupid) {
            if (!array_key_exists($groupid, self::group_menu($activity))) {
                return [];
            }
            $groups = [$groupid];
        } else if ($visible !== null) {
            $groups = $visible;
        } else {
            $groups = [0];
        }
        $people = [];
        // An empty list of groups means nobody here, so the loop does not run at all.
        foreach ($groups as $group) {
            $people += get_enrolled_users(
                $activity->context,
                'mod/twostage:participate',
                $group,
                $fields,
                'u.lastname, u.firstname, u.id',
                0,
                0,
                true
            );
        }
        return $people;
    }

    /**
     * Membership of a person, if there is one.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return stdClass|null Row of twostage_member.
     */
    public static function member(activity $activity, int $userid): ?stdClass {
        global $DB;
        return $DB->get_record('twostage_member', ['twostageid' => $activity->id(), 'userid' => $userid]) ?: null;
    }

    /**
     * Checks that a person belongs to a team and may be in the team round now.
     *
     * Called by every request of the team page: services, the page itself and files of questions.
     *
     * @param activity $activity Activity.
     * @param int $teamid Team from the request.
     * @param int $userid Person.
     * @return stdClass Row of twostage_team.
     */
    public static function require_team_member(activity $activity, int $teamid, int $userid): stdClass {
        global $DB;
        $team = $DB->get_record('twostage_team', ['id' => $teamid, 'twostageid' => $activity->id()]);
        if ($team && $team->rehearsal) {
            // A rehearsal belongs to the staff member who has made it.
            if ((int)$team->ownerid !== $userid) {
                throw new refusal('team');
            }
            self::require_staff($activity, 'conduct');
            return $team;
        }
        $member = self::member($activity, $userid);
        if (!$team || !$member || (int)$member->teamid !== (int)$team->id) {
            throw new refusal('team');
        }
        if (!self::is_participant($activity, $userid)) {
            throw new refusal('notenrolled');
        }
        if ((int)$member->present === presence::ABSENT) {
            throw new refusal('absent');
        }
        if (!$member->admitted) {
            // Without the quiz nobody can be writing alone any more. The round goes on.
            $quiz = source_quiz::of($activity);
            if ($quiz && !$quiz->is_done($userid)) {
                throw new refusal('alone');
            }
        }
        return $team;
    }
}
