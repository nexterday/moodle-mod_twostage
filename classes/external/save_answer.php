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
 * Saves the shared answer to one question.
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
use mod_twostage\local\answer_service;
use mod_twostage\local\refusal;

/**
 * Says "saved" only after the answer is in the database.
 */
final class save_answer extends team_base {
    /** @var int Largest number of fields of one question. */
    private const MAXFIELDS = 500;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(self::team_parameters() + [
            'requestid' => new external_value(PARAM_ALPHANUMEXT, 'Name of this save, the same when it is sent again'),
            'slot' => new external_value(PARAM_INT, 'Place in the quiz'),
            'base' => new external_value(PARAM_INT, 'Revision this answer is based on'),
            'fields' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_RAW, 'Name of the field'),
                'value' => new external_value(PARAM_RAW, 'Value'),
            ])),
            'check' => new external_value(PARAM_BOOL, 'Whether the answer is checked now', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Saves.
     *
     * @param int $cmid Course module.
     * @param int $teamid Team.
     * @param string $window Window.
     * @param string $requestid Name of this save.
     * @param int $slot Place in the quiz.
     * @param int $base Revision this answer is based on.
     * @param array $fields Fields of the form.
     * @param bool $check Whether the answer is checked now.
     * @return array
     */
    public static function execute(
        int $cmid,
        int $teamid,
        string $window,
        string $requestid,
        int $slot,
        int $base,
        array $fields,
        bool $check = false
    ): array {
        global $USER;
        $p = (object)self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'teamid' => $teamid, 'window' => $window, 'requestid' => $requestid, 'slot' => $slot,
            'base' => $base, 'fields' => $fields, 'check' => $check,
        ]);
        if (count($p->fields) > self::MAXFIELDS || strlen($p->requestid) > 40 || strlen($p->window) > 40) {
            throw new refusal('toolong');
        }
        [$activity, $team] = self::team($p->cmid, $p->teamid);
        return answer_service::save(
            $activity,
            (int)$team->id,
            (int)$USER->id,
            $p->window,
            $p->requestid,
            $p->slot,
            $p->base,
            array_column($p->fields, 'value', 'name'),
            $p->check ? 'check' : ''
        );
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'saved, same, lease, conflict, paused, over or closed'),
            'revision' => new external_value(PARAM_INT, 'Revision of the answer'),
            'teamrevision' => new external_value(PARAM_INT, 'Revision of the team'),
            'summary' => new external_value(PARAM_RAW, 'Answer as saved, to be shown as text'),
            'answerstatus' => new external_value(PARAM_ALPHA, 'How complete it is'),
            'userid' => new external_value(PARAM_INT, 'Who saved it'),
            'time' => new external_value(PARAM_INT, 'When it was saved'),
        ]);
    }
}
