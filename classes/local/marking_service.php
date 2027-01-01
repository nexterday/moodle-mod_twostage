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
 * Marks of the shared answer sheets.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use question_engine;
use question_usage_by_activity;
use stdClass;

/**
 * Works out the mark of a team. The marking itself is always done by the behaviours of Moodle.
 */
final class marking_service {
    /**
     * Share of the maximum mark a finished usage has reached.
     *
     * @param question_usage_by_activity $quba Usage of a team.
     * @return float|null 0 to 1, null while an open answer waits for its mark.
     */
    public static function share(question_usage_by_activity $quba): ?float {
        $sum = 0.0;
        $max = 0.0;
        foreach ($quba->get_slots() as $slot) {
            $possible = (float)$quba->get_question_max_mark($slot);
            if ($possible <= 0) {
                continue;
            }
            $mark = $quba->get_question_mark($slot);
            // An empty essay is "given up" without a mark and counts as nothing. Only "needs grading" is open.
            if ($mark === null && $quba->get_question_state($slot) === \question_state::$needsgrading) {
                return null;
            }
            $sum += (float)$mark;
            $max += $possible;
        }
        return $max > 0 ? max(0.0, $sum / $max) : 0.0;
    }
}
