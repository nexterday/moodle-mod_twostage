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
 * The keyboard of a team went to somebody else.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\event;

/**
 * The keyboard of a team went to somebody else.
 */
class keyboard_passed extends team_event {
    #[\Override]
    public static function get_name() {
        return get_string('eventkeyboardpassed', 'mod_twostage');
    }

    #[\Override]
    public function get_description() {
        return "The keyboard of the team with id '$this->objectid' went to the user with id '$this->relateduserid' " .
            "in the two-stage exam with course module id '$this->contextinstanceid'.";
    }
}
