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
 * Completion by taking part in the team round.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\completion;

use core_completion\activity_custom_completion;
use mod_twostage\local\team_state;

/**
 * One rule: the person was in a team that has handed in. It says nothing about marks.
 */
final class custom_completion extends activity_custom_completion {
    #[\Override]
    public function get_state(string $rule): int {
        global $DB;
        $this->validate_rule($rule);
        [$in, $params] = $DB->get_in_or_equal(team_state::DONE, SQL_PARAMS_NAMED);
        $done = $DB->record_exists_sql(
            "SELECT 1
               FROM {twostage_member} m
               JOIN {twostage_team} t ON t.id = m.teamid
              WHERE m.twostageid = :id AND m.userid = :userid AND m.tookpart = 1 AND t.rehearsal = 0 AND t.state $in",
            ['id' => $this->cm->instance, 'userid' => $this->userid] + $params
        );
        return $done ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    #[\Override]
    public static function get_defined_custom_rules(): array {
        return ['completiontookpart'];
    }

    #[\Override]
    public function get_custom_rule_descriptions(): array {
        return ['completiontookpart' => get_string('completiontookpart_text', 'mod_twostage')];
    }

    #[\Override]
    public function get_sort_order(): array {
        return ['completionview', 'completiontookpart', 'completionusegrade', 'completionpassgrade'];
    }

    /**
     * Works the state of people out again after something has changed.
     *
     * @param \mod_twostage\local\activity $activity Activity.
     * @param int[] $userids People.
     */
    public static function update(\mod_twostage\local\activity $activity, array $userids): void {
        $completion = new \completion_info($activity->course);
        if (!$activity->record->completiontookpart || !$completion->is_enabled($activity->cm)) {
            return;
        }
        foreach ($userids as $userid) {
            $completion->update_state($activity->cm, COMPLETION_UNKNOWN, (int)$userid);
        }
    }
}
