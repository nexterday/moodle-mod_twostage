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
 * Base of the events about one team.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\event;

use mod_twostage\local\activity;
use stdClass;

/**
 * Something happened in or to one team. Never carries answers or marks.
 */
abstract class team_event extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'twostage_team';
    }

    /**
     * Creates and triggers the event.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team.
     * @param int $userid Person concerned, 0 for nobody.
     */
    public static function fire(activity $activity, stdClass $team, int $userid = 0): void {
        $data = ['context' => $activity->context, 'objectid' => $team->id];
        if ($userid) {
            $data['relateduserid'] = $userid;
        }
        static::create($data)->trigger();
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/twostage/conduct.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'twostage_team', 'restore' => 'twostage_team'];
    }
}
