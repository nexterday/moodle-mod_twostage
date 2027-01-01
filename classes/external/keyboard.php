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
 * Passes the right to type.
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
use mod_twostage\local\answer_service;
use mod_twostage\local\refusal;

/**
 * Take, ask for, keep, pass on or give up the keyboard.
 */
final class keyboard extends team_base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::team_parameters() + [
            'action' => new external_value(PARAM_ALPHA, 'take, ask, keep, pass or free'),
            'touserid' => new external_value(PARAM_INT, 'Person who gets it', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Changes who types.
     *
     * @param int $cmid Course module.
     * @param int $teamid Team.
     * @param string $window Window.
     * @param string $action What to do.
     * @param int $touserid Person who gets it.
     * @return array
     */
    public static function execute(int $cmid, int $teamid, string $window, string $action, int $touserid = 0): array {
        global $USER;
        $p = (object)self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'teamid' => $teamid, 'window' => $window, 'action' => $action, 'touserid' => $touserid,
        ]);
        if ($p->window === '' || strlen($p->window) > 40) {
            throw new refusal('action');
        }
        [$activity, $team] = self::team($p->cmid, $p->teamid);
        $status = answer_service::keyboard(
            $activity,
            (int)$team->id,
            (int)$USER->id,
            $p->window,
            $p->action,
            $p->touserid
        );
        return ['status' => $status, 'news' => self::news($activity, $team, $p->window, -1, 0)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::status_returns();
    }
}
