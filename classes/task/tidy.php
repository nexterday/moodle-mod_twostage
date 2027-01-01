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
 * Hands in for teams whose time is over, and shows results at their planned date.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\task;

use mod_twostage\local\activity;
use mod_twostage\local\answer_service;
use mod_twostage\local\rehearsal;
use mod_twostage\local\result_service;
use mod_twostage\local\round_service;
use mod_twostage\local\team_state;

/**
 * Only needed when nobody opens a page any more. Every page does the same for its own team.
 */
final class tidy extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('tasktidy', 'mod_twostage');
    }

    #[\Override]
    public function execute() {
        global $DB;
        $before = \core\di::get(\core\clock::class)->time() - answer_service::GRACE;
        $teams = $DB->get_records_select(
            'twostage_team',
            'state = ? AND timeend < ? AND timeend > 0',
            [team_state::RUNNING, $before],
            'twostageid, id',
            '*',
            0,
            500
        );
        rehearsal::tidy();
        $activity = null;
        foreach ($teams as $team) {
            try {
                if ($activity?->id() !== (int)$team->twostageid) {
                    $activity = activity::from_id((int)$team->twostageid);
                }
                round_service::settle($activity, $team);
            } catch (\Throwable $e) {
                // One broken team must not keep the others waiting.
                mtrace("Team {$team->id}: " . $e->getMessage());
            }
        }
        $now = \core\di::get(\core\clock::class)->time();
        $ids = $DB->get_fieldset_select(
            'twostage',
            'id',
            'state = ? AND releasetime > 0 AND releasetime <= ?',
            [activity::ENDED, $now]
        );
        foreach ($ids as $id) {
            try {
                result_service::settle(activity::from_id((int)$id));
            } catch (\Throwable $e) {
                mtrace("Two-stage exam $id: " . $e->getMessage());
            }
        }
    }
}
