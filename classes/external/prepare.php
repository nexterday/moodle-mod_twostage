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
 * Prepares answer sheets before the start.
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
use mod_twostage\local\round_service;
use mod_twostage\local\source_quiz;
use mod_twostage\local\team_service;
use mod_twostage\local\team_state;

/**
 * The page of the staff calls this again and again until nothing is left. So the start itself only sets the clock.
 */
final class prepare extends base {
    /** @var int Sheets in one request. */
    private const BATCH = 5;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['cmid' => new external_value(PARAM_INT, 'Course module')]);
    }

    /**
     * Prepares some sheets of teams whose members have all finished.
     *
     * @param int $cmid Course module.
     * @return array
     */
    public static function execute(int $cmid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        $activity = self::staff($params['cmid']);
        $quiz = source_quiz::of($activity);
        $done = 0;
        $left = 0;
        $teams = array_filter(
            access::staff_teams($activity),
            fn($team) => $team->state === team_state::FORMED && !$team->qubaid
        );
        foreach ($quiz ? $teams : [] as $team) {
            $members = team_service::members($team);
            $states = array_column($quiz->progress($members), 'state');
            // With people still writing, the questions may not be final yet.
            if (!$members || array_intersect($states, [source_quiz::WRITING, source_quiz::OVERDUE])) {
                continue;
            }
            if ($done >= self::BATCH) {
                $left++;
                continue;
            }
            round_service::prepare($activity, $team);
            $done++;
        }
        return ['done' => $done, 'left' => $left];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'done' => new external_value(PARAM_INT, 'Prepared now'),
            'left' => new external_value(PARAM_INT, 'Still to do'),
        ]);
    }
}
