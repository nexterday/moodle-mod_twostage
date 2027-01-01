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
 * Calculates all recent results once more every night.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\task;

use mod_twostage\local\activity;
use mod_twostage\local\result_service;

/**
 * Catches what no event tells: a mark of the quiz that became visible at a date, or a changed grade setting.
 */
final class recalculate extends \core\task\scheduled_task {
    /** @var int Rounds that ended longer ago are left alone. */
    private const DAYS = 200;

    #[\Override]
    public function get_name() {
        return get_string('taskrecalculate', 'mod_twostage');
    }

    #[\Override]
    public function execute() {
        global $DB;
        $since = \core\di::get(\core\clock::class)->time() - self::DAYS * DAYSECS;
        $ids = $DB->get_fieldset_sql(
            'SELECT DISTINCT t.twostageid
               FROM {twostage_team} t
               JOIN {twostage} a ON a.id = t.twostageid
              WHERE t.rehearsal = 0 AND t.timehandedin > ? AND a.state IN (?, ?)',
            [$since, activity::ENDED, activity::RELEASED]
        );
        foreach ($ids as $id) {
            try {
                $activity = activity::from_id((int)$id);
                result_service::settle($activity);
                result_service::calculate($activity);
                // For people whose mark of the quiz became visible only now.
                tell_results::tell($activity);
            } catch (\Throwable $e) {
                mtrace("Two-stage exam $id: " . $e->getMessage());
            }
        }
    }
}
