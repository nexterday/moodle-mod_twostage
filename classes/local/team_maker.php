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
 * Arithmetic of forming teams, without the database.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * Spreads people over teams so that nobody is left alone.
 */
final class team_maker {
    /** @var string Letters of a team code. Without vowels no code can become a word, and none looks like a number. */
    private const LETTERS = 'BCDFGHJKLMNPQRSTVWXZ';

    /**
     * Sizes of the teams for a number of people.
     *
     * @param int $people Number of people.
     * @param int $size Wanted size of a team.
     * @return int[] Sizes that differ by one at most. One person alone gives one team of one.
     */
    public static function sizes(int $people, int $size): array {
        if ($people < 1) {
            return [];
        }
        $teams = max(1, min((int)round($people / max(2, $size)), intdiv($people, 2)));
        $sizes = [];
        for ($i = 0; $i < $teams; $i++) {
            $sizes[] = intdiv($people, $teams) + ($i < $people % $teams ? 1 : 0);
        }
        return $sizes;
    }

    /**
     * Draws teams at random.
     *
     * @param int[] $userids People.
     * @param int $size Wanted size.
     * @return int[][] People of each team.
     */
    public static function random(array $userids, int $size): array {
        $userids = array_values($userids);
        shuffle($userids);
        $teams = [];
        foreach (self::sizes(count($userids), $size) as $number) {
            $teams[] = array_splice($userids, 0, $number);
        }
        return $teams;
    }

    /**
     * Draws teams in which strong and less strong people meet.
     *
     * @param array $percentages Result alone by user id, null for unknown.
     * @param int $size Wanted size.
     * @return int[][] People of each team. Neither the order of the teams nor that in a team says anything about results.
     */
    public static function mixed(array $percentages, int $size): array {
        $count = count(self::sizes(count($percentages), $size));
        $userids = array_keys($percentages);
        // First at random, so that equal results are not always in the order of the alphabet.
        shuffle($userids);
        // Somebody without a result counts as being in the middle.
        usort($userids, fn($a, $b) => ($percentages[$b] ?? 50) <=> ($percentages[$a] ?? 50));
        $teams = array_fill(0, $count, []);
        foreach ($userids as $i => $userid) {
            // There and back again: 0 1 2 2 1 0 0 1 2.
            $row = intdiv($i, $count);
            $column = $i % $count;
            $teams[$row % 2 ? $count - 1 - $column : $column][] = $userid;
        }
        foreach ($teams as &$team) {
            shuffle($team);
        }
        unset($team);
        shuffle($teams);
        return $teams;
    }

    /**
     * New code for a team.
     *
     * @param string[] $used Codes that exist already.
     * @return string Four letters.
     */
    public static function code(array $used): string {
        do {
            $code = '';
            for ($i = 0; $i < 4; $i++) {
                $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
            }
        } while (in_array($code, $used, true));
        return $code;
    }
}
