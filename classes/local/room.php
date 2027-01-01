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
 * How many people are still writing alone.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * One number for everybody who waits. It is counted at most every few seconds, however many people ask.
 */
final class room {
    /** @var int Seconds a number is used again. */
    private const FRESH = 5;

    /**
     * Number of people who are still writing alone.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group of the team, 0 for the whole course.
     * @return int
     */
    public static function writing(activity $activity, int $groupid): int {
        $cache = \cache::make('mod_twostage', 'room');
        $key = $activity->id() . '_' . $groupid;
        $now = \core\di::get(\core\clock::class)->time();
        $known = $cache->get($key);
        if ($known && $now - $known['time'] < self::FRESH && $now >= $known['time']) {
            return $known['writing'];
        }
        $quiz = source_quiz::of($activity);
        $people = get_enrolled_users($activity->context, 'mod/twostage:participate', $groupid, 'u.id', null, 0, 0, true);
        $progress = $quiz ? $quiz->progress(array_keys($people)) : [];
        $writing = count(array_filter(
            $progress,
            fn($item) => in_array($item->state, [source_quiz::WRITING, source_quiz::OVERDUE], true)
        ));
        $cache->set($key, ['time' => $now, 'writing' => $writing]);
        return $writing;
    }
}
