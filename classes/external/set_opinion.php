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
 * Says whether a member agrees with the shared answer.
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
 * Belongs to one revision of the answer. When the answer changes, everybody can say it again.
 */
final class set_opinion extends team_base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::team_parameters() + [
            'slot' => new external_value(PARAM_INT, 'Place in the quiz'),
            'revision' => new external_value(PARAM_INT, 'Revision of the answer the person sees'),
            'agrees' => new external_value(PARAM_BOOL, 'Whether the person agrees'),
            'reason' => new external_value(PARAM_RAW, 'Short reason', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Stores the opinion.
     *
     * @param int $cmid Course module.
     * @param int $teamid Team.
     * @param string $window Window.
     * @param int $slot Place in the quiz.
     * @param int $revision Revision of the answer.
     * @param bool $agrees Whether the person agrees.
     * @param string $reason Short reason.
     * @return array
     */
    public static function execute(
        int $cmid,
        int $teamid,
        string $window,
        int $slot,
        int $revision,
        bool $agrees,
        string $reason = ''
    ): array {
        global $USER;
        $p = (object)self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'teamid' => $teamid, 'window' => $window, 'slot' => $slot, 'revision' => $revision,
            'agrees' => $agrees, 'reason' => $reason,
        ]);
        [$activity, $team] = self::team($p->cmid, $p->teamid);
        $status = answer_service::opinion((int)$team->id, (int)$USER->id, $p->slot, $p->revision, $p->agrees, $p->reason);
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
