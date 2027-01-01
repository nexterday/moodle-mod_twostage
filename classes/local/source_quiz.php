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
 * The quiz that holds the individual part.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use cm_info;
use context_module;
use core_question\local\bank\random_question_loader;
use mod_quiz\question\bank\qbank_helper;
use mod_quiz\question\display_options;
use mod_quiz\quiz_attempt;
use question_engine_data_mapper;
use qubaid_list;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/question/engine/lib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * The only place that reads the quiz. Nothing in this class, or anywhere else in the plugin, writes into it.
 */
final class source_quiz {
    /** @var string No attempt, or one that Moodle has only created in advance. */
    public const NONE = 'none';

    /** @var string Still answering alone. */
    public const WRITING = 'writing';

    /** @var string Time is over, the attempt is not handed in yet. */
    public const OVERDUE = 'overdue';

    /** @var string Finished alone, whatever the mark is. */
    public const DONE = 'done';

    /** @var string[] States of an attempt that count as "answered alone". */
    private const DONESTATES = [quiz_attempt::SUBMITTED, quiz_attempt::FINISHED, quiz_attempt::ABANDONED];

    /** @var array|null Places of the quiz, filled on first use. */
    private ?array $places = null;

    /**
     * Keeps the parts together.
     *
     * @param stdClass $quiz Row of the table quiz.
     * @param cm_info $cm Course module of the quiz.
     * @param context_module $context Context of the quiz.
     */
    private function __construct(
        /** @var stdClass Row of the table quiz. */
        public readonly stdClass $quiz,
        /** @var cm_info Course module of the quiz. */
        public readonly cm_info $cm,
        /** @var context_module Context of the quiz. */
        public readonly context_module $context,
    ) {
    }

    /**
     * Loads a quiz of a course.
     *
     * @param int $quizid Quiz.
     * @param int $courseid Course it has to be in.
     * @return self|null Null if the quiz was deleted, is being deleted or belongs to another course.
     */
    public static function load(int $quizid, int $courseid): ?self {
        global $DB;
        $quiz = $DB->get_record('quiz', ['id' => $quizid, 'course' => $courseid]);
        $cm = $quiz ? (get_fast_modinfo($courseid)->get_instances_of('quiz')[$quizid] ?? null) : null;
        if (!$cm || $cm->deletioninprogress) {
            return null;
        }
        return new self($quiz, $cm, context_module::instance($cm->id));
    }

    /**
     * The quiz of an activity.
     *
     * @param activity $activity Activity.
     * @return self|null Null if the quiz is gone.
     */
    public static function of(activity $activity): ?self {
        return self::load((int)$activity->record->quizid, (int)$activity->course->id);
    }

    /**
     * Name for plain text.
     *
     * @return string
     */
    public function name(): string {
        return format_string($this->quiz->name, true, ['context' => $this->context, 'escape' => false]);
    }

    /**
     * Places of the quiz in their order.
     *
     * @return stdClass[] By place number: slot, number, name, qtype, random, maxmark, questionid, filter.
     */
    public function places(): array {
        if ($this->places !== null) {
            return $this->places;
        }
        $this->places = [];
        foreach (qbank_helper::get_question_structure((int)$this->quiz->id, $this->context) as $slot => $data) {
            // The type of a random place has changed between versions of Moodle. Its filter is always there.
            $random = !empty($data->filtercondition);
            $this->places[(int)$slot] = (object)[
                'slot' => (int)$slot,
                'number' => (string)($data->displaynumber ?? '') !== '' ? (string)$data->displaynumber : (string)$slot,
                'name' => format_string((string)$data->name, true, ['context' => $this->context, 'escape' => false]),
                'qtype' => $random ? 'random' : (string)$data->qtype,
                'random' => $random,
                'maxmark' => (float)$data->maxmark,
                'questionid' => $random ? 0 : (int)$data->questionid,
                'filter' => $random ? ($data->filtercondition['filter'] ?? []) : [],
            ];
        }
        return $this->places;
    }

    /**
     * Questions a random place can draw.
     *
     * @param stdClass $place One of places().
     * @param int $limit Most questions to return.
     * @return stdClass[] Rows with id and qtype.
     */
    public function pool(stdClass $place, int $limit = 300): array {
        $loader = new random_question_loader(new qubaid_list([]));
        return $loader->get_filtered_questions($place->filter, $limit, 0, ['id', 'qtype']);
    }

    /**
     * How far people are with the individual part.
     *
     * @param int[] $userids People.
     * @return stdClass[] By user id: state (one of the constants) and until (end of the running attempt, 0 if open).
     */
    public function progress(array $userids): array {
        global $DB;
        $result = [];
        foreach ($userids as $userid) {
            $result[$userid] = (object)['state' => self::NONE, 'until' => 0];
        }
        $rank = [self::NONE => 0, self::DONE => 1, self::OVERDUE => 2, self::WRITING => 3];
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $attempts = $DB->get_records_select(
                'quiz_attempts',
                "quiz = :quiz AND preview = 0 AND userid $in",
                $params + ['quiz' => $this->quiz->id],
                'id',
                'id, userid, state, timecheckstate'
            );
            foreach ($attempts as $attempt) {
                $state = match (true) {
                    $attempt->state === quiz_attempt::IN_PROGRESS => self::WRITING,
                    $attempt->state === quiz_attempt::OVERDUE => self::OVERDUE,
                    in_array($attempt->state, self::DONESTATES, true) => self::DONE,
                    default => self::NONE,
                };
                // A second attempt that is still open counts more than a first one that is finished.
                if ($rank[$state] > $rank[$result[$attempt->userid]->state]) {
                    $open = $state === self::WRITING || $state === self::OVERDUE;
                    $result[$attempt->userid] = (object)[
                        'state' => $state,
                        'until' => $open ? (int)$attempt->timecheckstate : 0,
                    ];
                }
            }
        }
        return $result;
    }

    /**
     * Whether one person has finished alone and is not writing again.
     *
     * @param int $userid Person.
     * @return bool
     */
    public function is_done(int $userid): bool {
        return $this->progress([$userid])[$userid]->state === self::DONE;
    }

    /**
     * Which questions and variants people had, for finished attempts only.
     *
     * @param int[]|null $userids People, null for everybody.
     * @return array Place => list of [question id, variant, how many], the most frequent first.
     */
    public function draws(?array $userids = null): array {
        global $DB;
        if ($userids === []) {
            return [];
        }
        [$states, $params] = $DB->get_in_or_equal(self::DONESTATES, SQL_PARAMS_NAMED, 'state');
        $who = '';
        if ($userids !== null) {
            [$in, $more] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'user');
            $who = "AND a.userid $in";
            $params += $more;
        }
        $key = $DB->sql_concat_join("'-'", ['qa.slot', 'qa.questionid', 'qa.variant']);
        $rows = $DB->get_records_sql(
            "SELECT $key AS uniq, qa.slot, qa.questionid, qa.variant, COUNT(1) AS times
               FROM {quiz_attempts} a
               JOIN {question_attempts} qa ON qa.questionusageid = a.uniqueid
              WHERE a.quiz = :quiz AND a.preview = 0 AND a.state $states $who
           GROUP BY qa.slot, qa.questionid, qa.variant",
            $params + ['quiz' => $this->quiz->id]
        );
        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row->slot][] = [(int)$row->questionid, (int)$row->variant, (int)$row->times];
        }
        foreach ($result as &$list) {
            // With equal numbers the newer version of a question wins.
            usort($list, fn($a, $b) => [$b[2], $b[0], $a[1]] <=> [$a[2], $a[0], $b[1]]);
        }
        return $result;
    }

    /**
     * Results of the individual part in percent.
     *
     * @param int[] $userids People.
     * @param int[]|null $slots Only these places count, null for the whole quiz.
     * @return stdClass[] By user id: percent (float or null) and waiting (bool, something is not marked yet).
     */
    public function percentages(array $userids, ?array $slots = null): array {
        global $DB;
        $result = [];
        foreach ($userids as $userid) {
            $result[$userid] = (object)['percent' => null, 'waiting' => false];
        }
        $attempts = [];
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            [$states, $more] = $DB->get_in_or_equal([quiz_attempt::SUBMITTED, quiz_attempt::FINISHED], SQL_PARAMS_NAMED, 'st');
            $attempts += $DB->get_records_select(
                'quiz_attempts',
                "quiz = :quiz AND preview = 0 AND userid $in AND state $states",
                $params + $more + ['quiz' => $this->quiz->id],
                'userid, attempt',
                'id, userid, uniqueid, state, sumgrades'
            );
        }
        $shares = $slots === null ? $this->whole_shares($attempts) : $this->place_shares($attempts, $slots);
        $byuser = [];
        foreach ($attempts as $attempt) {
            if ($attempt->state === quiz_attempt::SUBMITTED || $shares[$attempt->id] === null) {
                $result[$attempt->userid]->waiting = true;
            }
            $byuser[$attempt->userid][] = $shares[$attempt->id];
        }
        foreach ($byuser as $userid => $list) {
            if (!$result[$userid]->waiting) {
                $result[$userid]->percent = 100 * $this->aggregate($list);
            }
        }
        return $result;
    }

    /**
     * What people answered in their last finished attempt.
     *
     * @param int[] $userids People.
     * @return array[] User id => place => questionid, summary and right (bool, null while it is not marked).
     */
    public function answers(array $userids): array {
        global $DB;
        $result = [];
        foreach (array_chunk($userids, 500) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            [$states, $more] = $DB->get_in_or_equal([quiz_attempt::SUBMITTED, quiz_attempt::FINISHED], SQL_PARAMS_NAMED, 'st');
            // Sorted, so that the last one of each person stays.
            $last = $DB->get_records_select_menu(
                'quiz_attempts',
                "quiz = :quiz AND preview = 0 AND userid $in AND state $states",
                $params + $more + ['quiz' => $this->quiz->id],
                'userid, attempt',
                'uniqueid, userid'
            );
            $usages = array_flip($last);
            if (!$usages) {
                continue;
            }
            $steps = (new question_engine_data_mapper())->load_questions_usages_latest_steps(
                new qubaid_list(array_values($usages)),
                null,
                'qa.id AS questionattemptid, qa.questionusageid, qa.slot, qa.questionid, qa.responsesummary, qa.maxmark, qas.state'
            );
            foreach ($steps as $step) {
                $result[(int)$last[$step->questionusageid]][(int)$step->slot] = (object)[
                    'questionid' => (int)$step->questionid,
                    'summary' => \core_text::substr(trim((string)$step->responsesummary), 0, 4000),
                    'right' => self::is_right($step),
                ];
            }
        }
        return $result;
    }

    /**
     * Whether an answer is completely right.
     *
     * @param stdClass $step With state and maxmark.
     * @return bool|null Null for texts without an answer and for answers nobody has marked.
     */
    public static function is_right(stdClass $step): ?bool {
        $state = \question_state::get((string)$step->state);
        if (!$state || !(float)$step->maxmark || !$state->is_finished() || $state === \question_state::$needsgrading) {
            return null;
        }
        return $state->is_correct();
    }

    /**
     * Share of the maximum for whole attempts.
     *
     * @param stdClass[] $attempts Attempts.
     * @return array Attempt id => 0 to 1, or null if it is not marked completely.
     */
    private function whole_shares(array $attempts): array {
        $max = (float)$this->quiz->sumgrades;
        return array_map(
            fn($attempt) => $attempt->sumgrades === null ? null : ($max > 0 ? (float)$attempt->sumgrades / $max : 0.0),
            $attempts
        );
    }

    /**
     * Share of the maximum for some places of the attempts.
     *
     * @param stdClass[] $attempts Attempts.
     * @param int[] $slots Places that count.
     * @return array Attempt id => 0 to 1, or null if one of the places is not marked.
     */
    private function place_shares(array $attempts, array $slots): array {
        $shares = [];
        foreach ($attempts as $attempt) {
            $shares[$attempt->id] = [0.0, 0.0];
        }
        if (!$attempts || !$slots) {
            return array_map(fn() => 0.0, $shares);
        }
        $byusage = array_column($attempts, 'id', 'uniqueid');
        $steps = (new question_engine_data_mapper())->load_questions_usages_latest_steps(
            new qubaid_list(array_keys($byusage)),
            $slots,
            'qa.id AS questionattemptid, qa.questionusageid, qa.slot, qa.maxmark, qas.fraction, qas.state'
        );
        foreach ($steps as $step) {
            $id = $byusage[$step->questionusageid];
            if ($shares[$id] === null) {
                continue;
            }
            if ($step->fraction === null && $step->state === 'needsgrading' && (float)$step->maxmark > 0) {
                $shares[$id] = null;
                continue;
            }
            $shares[$id][0] += (float)$step->fraction * (float)$step->maxmark;
            $shares[$id][1] += (float)$step->maxmark;
        }
        return array_map(fn($s) => $s === null ? null : ($s[1] > 0 ? $s[0] / $s[1] : 0.0), $shares);
    }

    /**
     * Combines several attempts the way the quiz is set to do it.
     *
     * @param float[] $shares Shares in the order of the attempts.
     * @return float
     */
    private function aggregate(array $shares): float {
        return (float)match ((int)$this->quiz->grademethod) {
            QUIZ_GRADEAVERAGE => array_sum($shares) / count($shares),
            QUIZ_ATTEMPTFIRST => reset($shares),
            QUIZ_ATTEMPTLAST => end($shares),
            default => max($shares),
        };
    }

    /**
     * Settings of the quiz that would show answers, marks or feedback before the team round is over.
     *
     * @param int $until Expected end of the team round, 0 if nobody knows yet.
     * @return string[] Codes: during, immediately, open, closed.
     */
    public function early_answers(int $until = 0): array {
        $codes = [];
        if (!in_array($this->quiz->preferredbehaviour, ['deferredfeedback', 'deferredcbm'], true)) {
            $codes[] = 'during';
        }
        $phases = [
            'immediately' => display_options::IMMEDIATELY_AFTER,
            'open' => display_options::LATER_WHILE_OPEN,
            'closed' => display_options::AFTER_CLOSE,
        ];
        foreach ($phases as $code => $phase) {
            $closes = (int)$this->quiz->timeclose;
            // Without a closing date, or with one after the round, the last phase does not come in time to do harm.
            if ($code === 'closed' && (!$closes || ($until && $closes > $until))) {
                continue;
            }
            $options = display_options::make_from_quiz($this->quiz, $phase);
            $shows = $options->correctness || $options->feedback || $options->generalfeedback || $options->rightanswer
                || $options->marks > \question_display_options::MAX_ONLY;
            if ($shows || $options->overallfeedback) {
                $codes[] = $code;
            }
        }
        return $codes;
    }

    /**
     * People who could begin another attempt now and would profit from the team round.
     *
     * @param int[] $userids People.
     * @return int[]
     */
    public function can_begin_another(array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        $now = \core\di::get(\core\clock::class)->time();
        $own = [];
        $group = [];
        foreach ($DB->get_records('quiz_overrides', ['quiz' => $this->quiz->id], 'id') as $override) {
            if ($override->userid) {
                $own[$override->userid] = $override;
            } else {
                $group[$override->groupid] = $override;
            }
        }
        $members = [];
        if ($group) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($group));
            foreach ($DB->get_records_select('groups_members', "groupid $in", $params, 'id', 'id, groupid, userid') as $row) {
                $members[$row->userid][] = $group[$row->groupid];
            }
        }
        $used = $DB->get_records_sql_menu(
            "SELECT userid, COUNT(1) FROM {quiz_attempts} WHERE quiz = ? AND preview = 0 GROUP BY userid",
            [$this->quiz->id]
        );
        $result = [];
        foreach ($userids as $userid) {
            $attempts = $this->effective('attempts', $own[$userid] ?? null, $members[$userid] ?? []);
            $close = $this->effective('timeclose', $own[$userid] ?? null, $members[$userid] ?? []);
            if ((!$close || $close > $now) && (!$attempts || ($used[$userid] ?? 0) < $attempts)) {
                $result[] = $userid;
            }
        }
        return $result;
    }

    /**
     * Value of a setting for one person: the own exception first, then the most generous one of the groups.
     *
     * @param string $field Name of the setting, 0 means "no limit".
     * @param stdClass|null $own Exception for the person.
     * @param stdClass[] $groups Exceptions for groups of the person.
     * @return int
     */
    private function effective(string $field, ?stdClass $own, array $groups): int {
        if ($own && $own->$field !== null) {
            return (int)$own->$field;
        }
        $values = array_filter(array_column($groups, $field), fn($v) => $v !== null);
        if (!$values) {
            return (int)$this->quiz->$field;
        }
        return in_array(0, array_map('intval', $values), true) ? 0 : (int)max($values);
    }

    /**
     * People who may see their mark of the quiz in the gradebook.
     *
     * @param int[] $userids People.
     * @return bool[] By user id.
     */
    public function mark_visible(array $userids): array {
        $item = \grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $this->quiz->id,
            'itemnumber' => 0, 'courseid' => $this->quiz->course,
        ]);
        if (!$item || !$userids) {
            return array_fill_keys($userids, !$item);
        }
        $result = [];
        foreach (\grade_grade::fetch_users_grades($item, $userids, true) as $userid => $grade) {
            $grade->grade_item = $item;
            $result[$userid] = !$grade->is_hidden();
        }
        return $result;
    }
}
