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
 * What the projector shows.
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
use mod_twostage\output\screen_board;

/**
 * Teams, places and the clock for the projector.
 */
final class get_screen extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'groupid' => new external_value(PARAM_INT, 'Group, 0 for all', VALUE_DEFAULT, 0),
            'names' => new external_value(PARAM_BOOL, 'With the names of the members', VALUE_DEFAULT, false),
            'version' => new external_value(PARAM_ALPHANUM, 'Version the page shows already', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Returns the content.
     *
     * @param int $cmid Course module.
     * @param int $groupid Group.
     * @param bool $names With the names of the members.
     * @param string $version Version the page shows already.
     * @return array
     */
    public static function execute(int $cmid, int $groupid = 0, bool $names = false, string $version = ''): array {
        global $PAGE;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'groupid' => $groupid, 'names' => $names, 'version' => $version,
        ]);
        $activity = self::staff($params['cmid']);
        $board = new screen_board($activity, $params['groupid'], $params['names']);
        $data = $board->export_for_template($PAGE->get_renderer('core'));
        return self::piece('mod_twostage/screen_board', $data, $params['version']);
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
