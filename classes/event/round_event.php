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
 * Base of the events about the whole round.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\event;

use mod_twostage\local\activity;

/**
 * Something happened to the round of one or more teams.
 */
abstract class round_event extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'twostage';
    }

    /**
     * Creates and triggers the event.
     *
     * @param activity $activity Activity.
     * @param int $teams Number of teams.
     */
    public static function fire(activity $activity, int $teams): void {
        static::create([
            'context' => $activity->context,
            'objectid' => $activity->id(),
            'other' => ['teams' => $teams],
        ])->trigger();
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/twostage/conduct.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'twostage', 'restore' => 'twostage'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}
