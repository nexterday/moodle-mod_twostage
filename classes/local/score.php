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
 * Formulas for the result of one person.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * Works out results from percentages. It reads nothing and rounds nothing: the gradebook rounds once, at the end.
 */
final class score {
    /**
     * Result of one person in percent, with the rule that was used.
     *
     * @param float|null $individual Result alone in percent, null if there is none.
     * @param float|null $team Result of the team in percent, null if there is none.
     * @param bool $tookpart Whether the person was in the team round.
     * @param int $scoring One of the SCORING constants of the activity.
     * @param int $weight Share of the individual part in percent.
     * @param bool $neverworse Whether the team can only help.
     * @return array The result (float or null) and the name of the rule.
     */
    public static function combine(
        ?float $individual,
        ?float $team,
        bool $tookpart,
        int $scoring,
        int $weight,
        bool $neverworse
    ): array {
        if ($scoring === activity::SCORING_NONE) {
            return [null, 'none'];
        }
        if (!$tookpart) {
            return [$individual, 'alone'];
        }
        if ($team === null) {
            return [null, 'waiting'];
        }
        if ($scoring === activity::SCORING_TEAM) {
            return [$team, 'team'];
        }
        // Somebody admitted without an individual attempt has nothing to put in for that part.
        $individual ??= 0.0;
        $share = min(100, max(0, $weight)) / 100;
        $combined = $share * $individual + (1 - $share) * $team;
        if ($neverworse && $individual > $combined) {
            return [$individual, 'neverworse'];
        }
        return [$combined, 'combined'];
    }
}
