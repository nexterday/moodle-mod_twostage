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
 * Hands in the answers of a team.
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

/**
 * Only the person who types can hand in, and only what this person has seen last.
 */
final class hand_in extends team_base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::team_parameters() + [
            'revision' => new external_value(PARAM_INT, 'Revision of the team the person sees'),
        ]);
    }

    /**
     * Hands in.
     *
     * @param int $cmid Course module.
     * @param int $teamid Team.
     * @param string $window Window.
     * @param int $revision Revision of the team.
     * @return array
     */
    public static function execute(int $cmid, int $teamid, string $window, int $revision): array {
        global $USER;
        $p = (object)self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'teamid' => $teamid, 'window' => $window, 'revision' => $revision,
        ]);
        [$activity, $team] = self::team($p->cmid, $p->teamid);
        $status = answer_service::hand_in($activity, (int)$team->id, (int)$USER->id, $p->window, $p->revision);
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
