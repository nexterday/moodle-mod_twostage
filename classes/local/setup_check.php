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
 * Looks for everything that would spoil a team round.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use moodle_url;

/**
 * Checks a quiz, and an activity with its settings, before the day of the exam.
 *
 * Each check is one short method that returns a finding or null. Checks with the level "stop" also block the start
 * button, so the same rules apply in the form, on the start page and at the moment of starting.
 */
final class setup_check {
    /**
     * Checks a quiz before it is chosen.
     *
     * @param source_quiz $quiz Quiz.
     * @return finding[]
     */
    public static function quiz(source_quiz $quiz): array {
        return array_values(array_filter([
            self::questions($quiz, null),
            self::review($quiz),
            self::attempts($quiz),
            self::random($quiz, null),
        ]));
    }

    /**
     * Checks an activity with its settings.
     *
     * @param activity $activity Activity.
     * @return finding[]
     */
    public static function activity(activity $activity): array {
        global $DB;
        $quiz = source_quiz::of($activity);
        if (!$quiz) {
            return [new finding('noquiz', finding::STOP, null, self::form_url((int)$activity->cm->id))];
        }
        $slots = array_map('intval', $DB->get_fieldset('twostage_question', 'slot', ['twostageid' => $activity->id()]));
        return array_values(array_filter([
            self::questions($quiz, $slots, $activity),
            self::review($quiz),
            self::attempts($quiz),
            self::random($quiz, $slots),
            self::time($activity, $quiz, $slots),
            self::counted_twice($activity, $quiz),
            self::regulations($activity),
        ]));
    }

    /**
     * Places of the quiz with what teams can do with them.
     *
     * @param source_quiz $quiz Quiz.
     * @return \stdClass[] Places of source_quiz::places() with obstacle (code or empty) and minutes.
     */
    public static function places(source_quiz $quiz): array {
        $places = $quiz->places();
        foreach ($places as $place) {
            if ($place->random) {
                $usable = array_filter(
                    $quiz->pool($place),
                    fn($question) => question_picker::is_usable((int)$question->id, $question->qtype)
                );
                $place->obstacle = $usable ? '' : 'pool';
            } else {
                $place->obstacle = question_picker::obstacle($place->questionid, $place->qtype);
            }
            $place->minutes = match ($place->qtype) {
                'description' => 0,
                'essay' => 5,
                'match', 'ordering', 'ddimageortext', 'ddmarker', 'ddwtos', 'calculated', 'calculatedmulti' => 3,
                default => 2,
            };
        }
        return $places;
    }

    /**
     * Whether there are questions teams can answer.
     *
     * @param source_quiz $quiz Quiz.
     * @param int[]|null $slots Chosen places, null before the choice.
     * @param activity|null $activity Activity, if it exists already.
     * @return finding
     */
    private static function questions(source_quiz $quiz, ?array $slots, ?activity $activity = null): finding {
        $places = array_filter(self::places($quiz), fn($place) => $place->qtype !== 'description');
        $usable = array_filter($places, fn($place) => $place->obstacle === '');
        $chosen = $slots === null ? $usable : array_intersect_key($usable, array_flip($slots));
        $a = (object)['all' => count($places), 'usable' => count($usable), 'chosen' => count($chosen)];
        $fix = match (true) {
            (bool)$activity && (bool)$usable => new moodle_url('/mod/twostage/questions.php', ['id' => $activity->cm->id]),
            has_capability('mod/quiz:manage', $quiz->context) =>
                new moodle_url('/mod/quiz/edit.php', ['cmid' => $quiz->cm->id]),
            default => null,
        };
        return match (true) {
            !$places => new finding('empty', finding::STOP, $a, $fix),
            !$usable => new finding('notypes', finding::STOP, $a, $fix),
            !$chosen => new finding('nochoice', finding::STOP, $a, $fix),
            count($usable) < count($places) => new finding('sometypes', finding::LOOK, $a, $fix),
            $slots !== null => new finding('chosen', finding::GOOD, $a, $fix),
            default => new finding('alltypes', finding::GOOD, $a),
        };
    }

    /**
     * Whether the quiz keeps its answers to itself until the team round is over.
     *
     * @param source_quiz $quiz Quiz.
     * @return finding
     */
    private static function review(source_quiz $quiz): finding {
        $codes = $quiz->early_answers();
        if (!$codes) {
            return new finding('review', finding::GOOD);
        }
        $names = array_map(fn($code) => get_string('reviewphase_' . $code, 'mod_twostage'), $codes);
        return new finding('reviewopen', finding::STOP, implode(', ', $names), self::quiz_form($quiz, 'id_reviewoptionshdr'));
    }

    /**
     * Whether somebody could answer the quiz again after the team round.
     *
     * @param source_quiz $quiz Quiz.
     * @return finding
     */
    private static function attempts(source_quiz $quiz): finding {
        $attempts = (int)$quiz->quiz->attempts;
        if ($attempts === 1) {
            return new finding('oneattempt', finding::GOOD);
        }
        $a = $attempts ?: get_string('unlimited');
        return new finding('moreattempts', finding::LOOK, $a, self::quiz_form($quiz, 'id_modstandardgrade'));
    }

    /**
     * Places that give each person another question.
     *
     * @param source_quiz $quiz Quiz.
     * @param int[]|null $slots Chosen places, null for all.
     * @return finding|null
     */
    private static function random(source_quiz $quiz, ?array $slots): ?finding {
        $random = array_filter(
            $quiz->places(),
            fn($place) => $place->random && ($slots === null || in_array($place->slot, $slots, true))
        );
        return $random ? new finding('random', finding::LOOK, count($random)) : null;
    }

    /**
     * Whether the time is likely to be enough.
     *
     * @param activity $activity Activity.
     * @param source_quiz $quiz Quiz.
     * @param int[] $slots Chosen places.
     * @return finding|null
     */
    private static function time(activity $activity, source_quiz $quiz, array $slots): ?finding {
        $minutes = self::minutes($quiz, $slots);
        $given = (int)round($activity->record->timelimit / MINSECS);
        // Teams are often faster than the estimate. Only a clear gap is worth a remark.
        if (!$minutes || $given >= 0.6 * $minutes) {
            return null;
        }
        $a = (object)['given' => $given, 'estimate' => $minutes];
        return new finding('shorttime', finding::LOOK, $a, self::form_url((int)$activity->cm->id));
    }

    /**
     * Estimated minutes a team needs for some places.
     *
     * @param source_quiz $quiz Quiz.
     * @param int[] $slots Places.
     * @return int
     */
    public static function minutes(source_quiz $quiz, array $slots): int {
        return (int)array_sum(array_column(array_intersect_key(self::places($quiz), array_flip($slots)), 'minutes'));
    }

    /**
     * Whether the individual part would count in the quiz and here.
     *
     * @param activity $activity Activity.
     * @param source_quiz $quiz Quiz.
     * @return finding|null
     */
    private static function counted_twice(activity $activity, source_quiz $quiz): ?finding {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        if ((int)$activity->record->scoring !== activity::SCORING_COMBINED) {
            return null;
        }
        $item = \grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $quiz->quiz->id, 'itemnumber' => 0,
            'courseid' => $activity->course->id,
        ]);
        if (!$item || (int)$item->gradetype !== GRADE_TYPE_VALUE || ($item->weightoverride && !(float)$item->aggregationcoef2)) {
            return null;
        }
        $fix = has_capability('moodle/grade:manage', $activity->context->get_course_context())
            ? new moodle_url('/grade/edit/tree/index.php', ['id' => $activity->course->id])
            : null;
        return new finding('twice', finding::LOOK, $quiz->name(), $fix);
    }

    /**
     * Reminder that a team mark has to be allowed.
     *
     * @param activity $activity Activity.
     * @return finding|null
     */
    private static function regulations(activity $activity): ?finding {
        return (int)$activity->record->scoring === activity::SCORING_NONE
            ? null
            : new finding('regulations', finding::LOOK);
    }

    /**
     * Settings of the quiz, for people who may change them.
     *
     * @param source_quiz $quiz Quiz.
     * @param string $section Part of the form.
     * @return moodle_url|null
     */
    private static function quiz_form(source_quiz $quiz, string $section): ?moodle_url {
        return has_capability('moodle/course:manageactivities', $quiz->context)
            ? new moodle_url('/course/modedit.php', ['update' => $quiz->cm->id], $section)
            : null;
    }

    /**
     * Settings of this activity, for people who may change them.
     *
     * @param int $cmid Course module.
     * @return moodle_url|null
     */
    private static function form_url(int $cmid): ?moodle_url {
        return has_capability('moodle/course:manageactivities', \context_module::instance($cmid))
            ? new moodle_url('/course/modedit.php', ['update' => $cmid])
            : null;
    }
}
