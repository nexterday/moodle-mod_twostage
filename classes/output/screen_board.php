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
 * Content of the page for the projector.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_twostage\local\activity;

/**
 * Where each team sits, and the clock. Nobody is shown as late, absent or slow in front of everybody.
 */
final class screen_board implements renderable, templatable {
    /**
     * Keeps what is shown.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group, 0 for all the current person may see.
     * @param bool $names Whether the names of the members are shown.
     */
    public function __construct(
        /** @var activity Activity. */
        private readonly activity $activity,
        /** @var int Group. */
        private readonly int $groupid,
        /** @var bool Names of members. */
        private readonly bool $names,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $board = (new conduct_board($this->activity, $this->groupid))->export_for_template($output);
        $round = $board['round'];
        $teams = [];
        foreach ($board['teams'] as $team) {
            $teams[] = [
                'name' => $team['name'],
                'place' => $team['place'],
                // A code is only needed while people can still join.
                'code' => $team['formed'] && $team['bycode'] ? $team['code'] : '',
                'people' => $this->names ? array_map(fn($person) => ['name' => $person['name']], $team['people']) : [],
            ];
        }
        $running = $round['running'] > 0;
        return [
            'before' => !$round['begun'],
            'running' => $running,
            'paused' => !$running && $round['paused'] > 0,
            'over' => $round['over'],
            'timeend' => $running ? $round['timeend'] : 0,
            'done' => $board['summary']['done'],
            'all' => $board['summary']['all'],
            'percent' => $board['summary']['percent'],
            'minutes' => $round['minutes'],
            'handedin' => $round['done'],
            'count' => count($teams),
            'teams' => $round['over'] ? [] : $teams,
            'hasteams' => (bool)$teams,
        ];
    }
}
