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
 * Starts, pauses, extends and ends the round.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\external;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\refusal;
use mod_twostage\local\round_service;
use mod_twostage\output\conduct_board;

/**
 * The clock of one team or of all teams on the page.
 */
final class conduct extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'groupid' => new external_value(PARAM_INT, 'Group the page shows, 0 for all'),
            'action' => new external_value(PARAM_ALPHA, 'start, pause, resume, extend or end'),
            'teamid' => new external_value(PARAM_INT, 'Team, 0 for all on the page', VALUE_DEFAULT, 0),
            'minutes' => new external_value(PARAM_INT, 'More time', VALUE_DEFAULT, 0),
            'confirmed' => new external_value(PARAM_BOOL, 'The person knows that something is open', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Changes the clock and returns the board.
     *
     * @param int $cmid Course module.
     * @param int $groupid Group the page shows.
     * @param string $action What to do.
     * @param int $teamid Team, 0 for all.
     * @param int $minutes More time.
     * @param bool $confirmed Whether open points are known.
     * @return array
     */
    public static function execute(
        int $cmid,
        int $groupid,
        string $action,
        int $teamid = 0,
        int $minutes = 0,
        bool $confirmed = false
    ): array {
        $p = (object)self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'groupid' => $groupid, 'action' => $action, 'teamid' => $teamid, 'minutes' => $minutes,
            'confirmed' => $confirmed,
        ]);
        $activity = self::staff($p->cmid);
        $board = new conduct_board($activity, $p->groupid);
        $teams = $p->teamid ? [access::staff_team($activity, $p->teamid)] : $board->teams();
        if ($p->teamid && $teams[0]->rehearsal) {
            throw new refusal('team');
        }
        $done = match ($p->action) {
            'start' => self::start($activity, $board, $teams, $p->confirmed),
            'pause' => round_service::pause($activity, $teams),
            'resume' => round_service::resume($activity, $teams),
            'extend' => round_service::extend($activity, $teams, $p->minutes),
            'end' => round_service::end($activity, $teams),
            default => throw new refusal('action'),
        };
        if (!$done) {
            throw new refusal('nothing');
        }
        return get_conduct::execute($p->cmid, $p->groupid);
    }

    /**
     * Starts teams after looking at what is open.
     *
     * @param activity $activity Activity.
     * @param conduct_board $board Board with everybody on the page.
     * @param \stdClass[] $teams Teams.
     * @param bool $confirmed Whether open points are known.
     * @return int Number of started teams.
     */
    private static function start(activity $activity, conduct_board $board, array $teams, bool $confirmed): int {
        foreach ($board->check($teams) as $item) {
            if ($item['stop']) {
                throw new refusal('notready', $item['names'][0] ?? $item['text']);
            }
            if (!$confirmed) {
                throw new refusal('open', $item['text']);
            }
        }
        return round_service::start($activity, $teams);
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
