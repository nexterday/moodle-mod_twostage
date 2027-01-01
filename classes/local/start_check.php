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
 * What would go wrong if the round started now.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\hook\individual_part_ready;

/**
 * Names everything that is still open before the start, so that nobody has to guess.
 */
final class start_check {
    /**
     * Looks at the teams that are about to start.
     *
     * @param activity $activity Activity.
     * @param \stdClass[] $teams Teams.
     * @param array $people Names of participants by user id.
     * @param array $members Rows of twostage_member by user id.
     * @param array $progress Individual part by user id, see source_quiz::progress().
     * @return array[] Each with code, stop (whether it prevents the start), count and names.
     */
    public static function look(activity $activity, array $teams, array $people, array $members, array $progress): array {
        $items = [];
        foreach (setup_check::activity($activity) as $finding) {
            if ($finding->level === finding::STOP) {
                $items[] = self::item('setup', true, [get_string('check_' . $finding->code, 'mod_twostage', $finding->a)]);
            }
        }
        $waiting = array_filter($teams, fn($team) => $team->state === team_state::FORMED);
        if (!$waiting) {
            $items[] = self::item('noteams', true, []);
            return $items;
        }
        $inteam = [];
        foreach ($members as $userid => $member) {
            if (isset($waiting[$member->teamid], $people[$userid])) {
                $inteam[$member->teamid][] = $userid;
            }
        }
        $lists = self::people_lists($activity, $people, $members, $progress, array_merge(...array_values($inteam) ?: [[]]));
        foreach ($lists as $code => $userids) {
            if ($userids) {
                $items[] = self::item($code, false, array_map(fn($userid) => $people[$userid], array_values($userids)));
            }
        }
        $small = array_filter($waiting, function ($team) use ($inteam, $members) {
            $here = array_filter($inteam[$team->id] ?? [], fn($id) => (int)$members[$id]->present === presence::HERE);
            return count($here) < 2;
        });
        if ($small) {
            $items[] = self::item('small', false, array_column($small, 'name'));
        }
        return $items;
    }

    /**
     * People with something still open, by the reason.
     *
     * @param activity $activity Activity.
     * @param array $people Names by user id.
     * @param array $members Rows of twostage_member by user id.
     * @param array $progress Individual part by user id.
     * @param int[] $inteam People in the teams that start.
     * @return int[][]
     */
    private static function people_lists(
        activity $activity,
        array $people,
        array $members,
        array $progress,
        array $inteam
    ): array {
        $open = [source_quiz::WRITING, source_quiz::OVERDUE];
        $gone = fn($id) => isset($members[$id])
            && ((int)$members[$id]->present === presence::ABSENT || $members[$id]->excused);
        $quiz = source_quiz::of($activity);
        $late = [];
        $again = [];
        if ($quiz && $inteam) {
            $hook = new individual_part_ready((int)$quiz->quiz->id, $inteam);
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
            $late = $hook->late();
            $done = array_filter($inteam, fn($id) => $progress[$id]->state === source_quiz::DONE);
            $again = $quiz->can_begin_another(array_values($done));
        }
        return [
            'writing' => array_filter(array_keys($people), fn($id) => in_array($progress[$id]->state, $open, true)),
            'never' => array_filter(
                $inteam,
                fn($id) => $progress[$id]->state === source_quiz::NONE && !$members[$id]->admitted && !$gone($id)
            ),
            'late' => $late,
            'again' => $again,
            'noteam' => array_filter(
                array_keys($people),
                fn($id) => empty($members[$id]->teamid) && $progress[$id]->state === source_quiz::DONE && !$gone($id)
            ),
        ];
    }

    /**
     * One point of the list.
     *
     * @param string $code End of the language key start_<code>.
     * @param bool $stop Whether it prevents the start.
     * @param string[] $names Names of people or teams.
     * @return array
     */
    private static function item(string $code, bool $stop, array $names): array {
        return [
            'code' => $code,
            'stop' => $stop,
            'text' => get_string('start_' . $code, 'mod_twostage', count($names)),
            'names' => array_values($names),
        ];
    }
}
