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
 * Chooses the questions a team gets.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use stdClass;

/**
 * Picks question, version and variant for each place of the quiz.
 *
 * The team should talk about what its members have just answered. So the choice follows their finished attempts and not
 * the present state of the question bank, where a question may have been edited since.
 */
final class question_picker {
    /**
     * Chooses for one team.
     *
     * @param activity $activity Activity.
     * @param source_quiz $quiz Quiz of the individual part.
     * @param stdClass $team Row of twostage_team.
     * @return array List of objects (slot, questionid, variant, maxmark), and whether the choice depends on the members.
     */
    public static function choose(activity $activity, source_quiz $quiz, stdClass $team): array {
        global $DB;
        $selected = $DB->get_records('twostage_question', ['twostageid' => $activity->id()], 'sortorder, slot');
        $places = $quiz->places();
        $members = array_map('intval', $DB->get_fieldset('twostage_member', 'userid', ['teamid' => $team->id]));
        $own = $quiz->draws($members);
        $all = $quiz->draws();
        $types = self::types_of($own, $all);
        $chosen = [];
        $personal = false;
        foreach ($selected as $row) {
            $slot = (int)$row->slot;
            if (!isset($places[$slot])) {
                continue;
            }
            $pick = self::pick($quiz, $places[$slot], $own[$slot] ?? [], $all[$slot] ?? [], $types);
            if (!$pick) {
                continue;
            }
            $personal = $personal || $places[$slot]->random || $pick[1] > 1;
            $chosen[] = (object)[
                'slot' => $slot,
                'questionid' => $pick[0],
                'variant' => $pick[1],
                'maxmark' => (float)$row->maxmark,
            ];
        }
        return [$chosen, $personal];
    }

    /**
     * Chooses for one place.
     *
     * @param source_quiz $quiz Quiz.
     * @param stdClass $place Place of the quiz.
     * @param array $own What the members of the team had here, the most frequent first.
     * @param array $all What everybody had here.
     * @param string[] $types Question id => question type.
     * @return array|null Question id and variant (0 for any), or null if nothing fits.
     */
    private static function pick(source_quiz $quiz, stdClass $place, array $own, array $all, array $types): ?array {
        $fits = fn($item) => self::is_usable($item[0], $types[$item[0]] ?? '');
        if ($place->random) {
            // One draw for the team, taken from what its members had. Nobody knows a question that is new to all.
            foreach (array_filter($own, $fits) as $item) {
                return $item;
            }
            $pool = array_filter($quiz->pool($place), fn($q) => self::is_usable((int)$q->id, $q->qtype));
            return $pool ? [(int)$pool[array_rand($pool)]->id, 0] : null;
        }
        // Everybody gets the version most people had. Only the variant (other numbers) follows the team.
        $questionid = $all ? $all[0][0] : $place->questionid;
        if (!self::is_usable($questionid, $types[$questionid] ?? $place->qtype)) {
            return null;
        }
        foreach ($own as $item) {
            if ($item[0] === $questionid) {
                return $item;
            }
        }
        return [$questionid, $all ? $all[0][1] : 0];
    }

    /**
     * Types of all questions in some draws.
     *
     * @param array ...$draws Results of source_quiz::draws().
     * @return string[] By question id.
     */
    private static function types_of(array ...$draws): array {
        global $DB;
        $ids = [];
        foreach ($draws as $places) {
            foreach ($places as $items) {
                foreach ($items as $item) {
                    $ids[$item[0]] = $item[0];
                }
            }
        }
        return array_column($DB->get_records_list('question', 'id', $ids, '', 'id, qtype'), 'qtype', 'id');
    }

    /**
     * Whether teams can answer a question.
     *
     * @param int $questionid Question.
     * @param string $qtype Its type.
     * @return bool
     */
    public static function is_usable(int $questionid, string $qtype): bool {
        return self::obstacle($questionid, $qtype) === '';
    }

    /**
     * Why teams cannot answer a question.
     *
     * @param int $questionid Question.
     * @param string $qtype Its type.
     * @return string Empty if they can, else the end of the language key obstacle_<code>.
     */
    public static function obstacle(int $questionid, string $qtype): string {
        global $DB;
        if (!in_array($qtype, sheet::types(), true)) {
            return 'qtype';
        }
        if ($qtype === 'essay') {
            $options = $DB->get_record('qtype_essay_options', ['questionid' => $questionid]);
            if ($options && ((int)$options->attachments !== 0 || $options->responseformat === 'editorfilepicker')) {
                return 'files';
            }
        }
        return '';
    }
}
