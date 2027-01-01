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
 * Joins a team with its code.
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
use mod_twostage\local\refusal;
use mod_twostage\local\source_quiz;
use mod_twostage\local\team_service;

/**
 * A student types the code of a team.
 */
final class join_team extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'code' => new external_value(PARAM_TEXT, 'Code of the team'),
        ]);
    }

    /**
     * Joins the team.
     *
     * @param int $cmid Course module.
     * @param string $code Code.
     * @return array The waiting room afterwards.
     */
    public static function execute(int $cmid, string $code): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'code' => $code]);
        $activity = self::participant($params['cmid']);
        $quiz = source_quiz::of($activity);
        if ($quiz && !$quiz->is_done((int)$USER->id) && !team_service::seen($activity, (int)$USER->id)->admitted) {
            throw new refusal('alone');
        }
        team_service::join_by_code($activity, (int)$USER->id, \core_text::substr($params['code'], 0, 20));
        return get_room::execute($params['cmid']);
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
