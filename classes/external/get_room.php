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
 * News for the waiting room.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\external;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use mod_twostage\output\waiting_room;

/**
 * What a student sees while waiting.
 */
final class get_room extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return self::page_parameters();
    }

    /**
     * Returns the waiting room of the current person.
     *
     * @param int $cmid Course module.
     * @param string $version Version the page shows already.
     * @return array
     */
    public static function execute(int $cmid, string $version = ''): array {
        global $PAGE, $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'version' => $version]);
        $activity = self::participant($params['cmid']);
        $room = new waiting_room($activity, (int)$USER->id);
        $data = $room->export_for_template($PAGE->get_renderer('core'));
        return self::piece('mod_twostage/waiting_state', $data, $params['version'], $room->next_page());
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
