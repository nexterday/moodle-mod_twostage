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

namespace mod_twostage\external;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_twostage\local\activity;
use mod_twostage\local\presence;
use mod_twostage\local\refusal;
use mod_twostage\local\team_service;

/**
 * One service for all changes of teams, because they share their checks and their reply.
 */
final class arrange extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'groupid' => new external_value(PARAM_INT, 'Group the page shows, 0 for all'),
            'action' => new external_value(PARAM_ALPHA, 'What to do'),
            'teamid' => new external_value(PARAM_INT, 'Team', VALUE_DEFAULT, 0),
            'userid' => new external_value(PARAM_INT, 'Person', VALUE_DEFAULT, 0),
            'number' => new external_value(PARAM_INT, 'Size, number of teams or another team', VALUE_DEFAULT, 0),
            'name' => new external_value(PARAM_TEXT, 'Name of the team', VALUE_DEFAULT, ''),
            'place' => new external_value(PARAM_TEXT, 'Place in the room', VALUE_DEFAULT, ''),
            'here' => new external_value(PARAM_BOOL, 'Only people in the room', VALUE_DEFAULT, false),
            'mixed' => new external_value(PARAM_BOOL, 'Strong and less strong people together', VALUE_DEFAULT, false),
            'groups' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Group of the course'),
                'Groups that become teams',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Does one change and returns the board.
     *
     * @param int $cmid Course module.
     * @param int $groupid Group the page shows.
     * @param string $action What to do.
     * @param int $teamid Team.
     * @param int $userid Person.
     * @param int $number Size, number of teams or another team.
     * @param string $name Name of the team.
     * @param string $place Place in the room.
     * @param bool $here Only people in the room.
     * @param bool $mixed Strong and less strong people together.
     * @param int[] $groups Groups that become teams.
     * @return array
     */
    public static function execute(
        int $cmid,
        int $groupid,
        string $action,
        int $teamid = 0,
        int $userid = 0,
        int $number = 0,
        string $name = '',
        string $place = '',
        bool $here = false,
        bool $mixed = false,
        array $groups = []
    ): array {
        $p = (object)self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'groupid' => $groupid, 'action' => $action, 'teamid' => $teamid, 'userid' => $userid,
            'number' => $number, 'name' => $name, 'place' => $place, 'here' => $here, 'mixed' => $mixed, 'groups' => $groups,
        ]);
        $activity = self::staff($p->cmid);
        str_starts_with($p->action, 'person') ? self::person($activity, $p) : self::team($activity, $p);
        return get_conduct::execute($p->cmid, $p->groupid);
    }

    /**
     * Changes of teams.
     *
     * @param activity $activity Activity.
     * @param \stdClass $p Parameters.
     */
    private static function team(activity $activity, \stdClass $p): void {
        match ($p->action) {
            'draw' => team_service::draw($activity, $p->groupid, $p->number, $p->here, $p->mixed),
            'groups' => team_service::from_groups($activity, $p->groups, (int)$activity->record->teamsize),
            'empty' => team_service::empty_teams($activity, $p->groupid, $p->number),
            'rename' => team_service::rename($activity, $p->teamid, $p->name, $p->place),
            'split' => team_service::split($activity, $p->teamid),
            'join' => team_service::join_teams($activity, $p->teamid, $p->number),
            'remove' => team_service::remove($activity, $p->teamid),
            'removeall' => team_service::remove_all($activity, $p->groupid),
            default => throw new refusal('action'),
        };
    }

    /**
     * Changes of one person.
     *
     * @param activity $activity Activity.
     * @param \stdClass $p Parameters.
     */
    private static function person(activity $activity, \stdClass $p): void {
        match ($p->action) {
            'personmove' => team_service::move($activity, $p->userid, $p->teamid),
            'personhere' => team_service::set_person($activity, $p->userid, ['present' => presence::HERE]),
            'personabsent' => team_service::set_person($activity, $p->userid, ['present' => presence::ABSENT]),
            'personadmit' => team_service::set_person($activity, $p->userid, ['admitted' => 1]),
            'personrefuse' => team_service::set_person($activity, $p->userid, ['admitted' => 0]),
            default => throw new refusal('action'),
        };
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::piece_returns();
    }
}
