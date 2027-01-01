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
 * Which questions of the quiz the teams get.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * Stores the choice and keeps prepared answer sheets in line with it.
 */
final class question_choice {
    /**
     * Whether the choice can still be changed.
     *
     * @param activity $activity Activity.
     * @return bool False as soon as one team has started.
     */
    public static function is_open(activity $activity): bool {
        global $DB;
        return !$DB->record_exists_select(
            'twostage_team',
            'twostageid = ? AND rehearsal = 0 AND state <> ?',
            [$activity->id(), team_state::FORMED]
        );
    }

    /**
     * Chooses every question of a quiz that teams can answer.
     *
     * Works with plain ids, because a new activity has no course module yet when this is called.
     *
     * @param int $twostageid Activity.
     * @param int $quizid Quiz.
     * @param int $courseid Course.
     */
    public static function choose_all(int $twostageid, int $quizid, int $courseid): void {
        global $DB;
        $quiz = source_quiz::load($quizid, $courseid);
        $DB->delete_records('twostage_question', ['twostageid' => $twostageid]);
        $DB->insert_records('twostage_question', self::rows($twostageid, $quiz, null));
    }

    /**
     * Stores a choice. Places that do not exist or cannot be used are left out.
     *
     * @param activity $activity Activity.
     * @param int[] $slots Places of the quiz.
     * @return int Number of chosen places. With 0 nothing has been changed.
     */
    public static function save(activity $activity, array $slots): int {
        $rows = self::rows($activity->id(), source_quiz::of($activity), $slots);
        if (!$rows) {
            return 0;
        }
        locks::round($activity->id(), function () use ($activity, $rows) {
            global $DB;
            if (!self::is_open($activity)) {
                throw new refusal('started');
            }
            $DB->delete_records('twostage_question', ['twostageid' => $activity->id()]);
            $DB->insert_records('twostage_question', $rows);
        });
        self::renew_sheets($activity);
        return count($rows);
    }

    /**
     * Rows for the table of chosen questions.
     *
     * @param int $twostageid Activity.
     * @param source_quiz|null $quiz Quiz.
     * @param int[]|null $slots Places, null for all.
     * @return \stdClass[]
     */
    private static function rows(int $twostageid, ?source_quiz $quiz, ?array $slots): array {
        $rows = [];
        foreach ($quiz ? setup_check::places($quiz) : [] as $slot => $place) {
            if ($place->obstacle === '' && ($slots === null || in_array($slot, $slots, true))) {
                $rows[] = (object)[
                    'twostageid' => $twostageid,
                    'slot' => $slot,
                    'sortorder' => count($rows) + 1,
                    'maxmark' => $place->maxmark,
                ];
            }
        }
        return $rows;
    }

    /**
     * Throws prepared answer sheets of waiting teams away. They are made again before the start.
     *
     * @param activity $activity Activity.
     */
    public static function renew_sheets(activity $activity): void {
        global $DB;
        $conditions = ['twostageid' => $activity->id(), 'state' => team_state::FORMED];
        foreach ($DB->get_fieldset('twostage_team', 'id', $conditions) as $teamid) {
            locks::team((int)$teamid, function () use ($teamid, $DB) {
                $team = $DB->get_record('twostage_team', ['id' => $teamid]);
                if ($team && $team->state === team_state::FORMED) {
                    sheet::discard($team);
                }
            });
        }
    }
}
