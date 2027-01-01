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

    /**
     * Saves the mark and the comment for one answer of a team from the form that was sent.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team the current person may change.
     * @param int $slot Place in the quiz.
     * @return bool Whether something has changed.
     */
    public static function save(activity $activity, stdClass $team, int $slot): bool {
        $changed = locks::team((int)$team->id, function () use ($team, $slot) {
            global $DB;
            $fresh = $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
            $answer = $DB->get_record('twostage_answer', ['teamid' => $team->id, 'slot' => $slot]);
            if (!$answer || $fresh->rehearsal || !in_array($fresh->state, team_state::DONE, true)) {
                throw new refusal('question');
            }
            $usageslot = (int)$answer->usageslot;
            $quba = sheet::load($fresh);
            $qa = $quba->get_question_attempt($usageslot);
            // Moodle compares with limits from the same form. Here the limits come from the question.
            $mark = optional_param($qa->get_behaviour_field_name('mark'), '', PARAM_RAW_TRIMMED);
            if ($qa->validate_manual_mark($mark) !== '') {
                throw new refusal('markrange');
            }
            $before = $qa->get_num_steps();
            try {
                if (!$quba->validate_sequence_number($usageslot)) {
                    return false;
                }
            } catch (\question_out_of_sequence_exception $e) {
                throw new refusal('markedmeanwhile');
            }
            $data = $quba->extract_responses($usageslot);
            // Only a mark and a comment. The answer of the team stays as it was handed in.
            $data = array_filter($data, fn($name) => preg_match('/^-(mark|maxmark|comment)/', $name), ARRAY_FILTER_USE_KEY);
            if (isset($data['-maxmark'])) {
                $data['-maxmark'] = $qa->get_max_mark();
            }
            $quba->process_action($usageslot, $data, \core\di::get(\core\clock::class)->time());
            if ($quba->get_question_attempt($usageslot)->get_num_steps() === $before) {
                return false;
            }
            question_engine::save_questions_usage_by_activity($quba);
            $mark = self::share($quba);
            answer_service::touch($fresh, true, [
                'state' => $mark === null ? team_state::HANDEDIN : team_state::MARKED,
                'mark' => $mark,
            ]);
            return true;
        });
        if ($changed) {
            journal::add($activity->id(), (int)$team->id, 'marked', (string)$slot);
            \mod_twostage\event\answer_marked::fire($activity, $team);
            result_service::calculate($activity, team_service::members($team));
        }
        return $changed;
    }
}
