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
 * News for the page of a team.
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
 * Asked by every browser of a team every few seconds.
 */
final class get_team_state extends team_base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::team_parameters() + [
            'known' => new external_value(PARAM_INT, 'Revision the page shows, -1 for everything', VALUE_DEFAULT, -1),
            'since' => new external_value(PARAM_INT, 'Time of the last reply', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Returns the news and keeps the keyboard of the person who types.
     *
     * @param int $cmid Course module.
     * @param int $teamid Team.
     * @param string $window Window.
     * @param int $known Revision the page shows.
     * @param int $since Time of the last reply.
     * @return array
     */
    public static function execute(int $cmid, int $teamid, string $window, int $known = -1, int $since = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'teamid' => $teamid, 'window' => $window, 'known' => $known, 'since' => $since,
        ]);
        [$activity, $team] = self::team($params['cmid'], $params['teamid']);
        answer_service::renew($team, (int)$USER->id, $params['window']);
        return self::news($activity, $team, $params['window'], $params['known'], $params['since']);
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::news_returns();
    }
}
