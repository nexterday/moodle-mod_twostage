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
 * The shared answer sheet of a team.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use question_attempt;
use question_bank;
use question_engine;
use question_usage_by_activity;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/lib.php');
require_once($CFG->libdir . '/questionlib.php');

/**
 * Creates and reads the question usage of a team.
 *
 * A team has one usage with the component mod_twostage, so files of questions come to our own callback and no page of
 * the quiz is involved. The table twostage_answer repeats what the other browsers need to know about each answer. They
 * can then ask every few seconds without loading a single question.
 */
final class sheet {
    /** @var string[] Question types tried with teams. Others can join through the hook question_type_support. */
    private const TYPES = [
        'multichoice', 'truefalse', 'match', 'shortanswer', 'numerical', 'calculated', 'calculatedsimple',
        'calculatedmulti', 'gapselect', 'ddwtos', 'ddimageortext', 'ddmarker', 'ordering', 'essay', 'description',
    ];

    /** @var string[] Question types whose fields can be shown in the other browsers without loading the question again. */
    private const MIRRORED = [
        'multichoice', 'truefalse', 'match', 'shortanswer', 'numerical', 'calculated', 'calculatedsimple',
        'calculatedmulti', 'gapselect',
    ];

    /**
     * Question types that teams can answer.
     *
     * @return string[]
     */
    public static function types(): array {
        $hook = new \mod_twostage\hook\question_type_support(self::TYPES);
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        return $hook->types();
    }

    /**
     * Whether other browsers can show a changed answer inside of the question.
     *
     * @param string $qtype Question type.
     * @return bool
     */
    public static function is_mirrored(string $qtype): bool {
        return in_array($qtype, self::MIRRORED, true);
    }

    /**
     * Creates the answer sheet of a team that has none yet. Needs the lock of the team.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team, gets its usage.
     */
    public static function create(activity $activity, stdClass $team): void {
        global $DB;
        if ($team->qubaid) {
            return;
        }
        $quiz = source_quiz::of($activity);
        if (!$quiz) {
            throw new refusal('noquiz');
        }
        [$chosen, $personal] = question_picker::choose($activity, $quiz, $team);
        if (!$chosen) {
            throw new refusal('noquestions');
        }
        $quba = question_engine::make_questions_usage_by_activity('mod_twostage', $activity->context);
        $quba->set_preferred_behaviour($activity->record->behaviour);
        $now = \core\di::get(\core\clock::class)->time();
        $rows = [];
        foreach ($chosen as $item) {
            $question = question_bank::load_question($item->questionid, (bool)$quiz->quiz->shuffleanswers);
            $slot = $quba->add_question($question, $question->length ? $item->maxmark : 0);
            $quba->start_question($slot, $item->variant ? min($item->variant, $question->get_num_variants()) : null, $now);
            $rows[] = (object)[
                'teamid' => $team->id,
                'slot' => $item->slot,
                'usageslot' => $slot,
                'questionid' => $item->questionid,
                'requestid' => '',
                'status' => $question->length ? 'empty' : 'info',
                'timemodified' => $now,
            ];
        }
        question_engine::save_questions_usage_by_activity($quba);
        $DB->insert_records('twostage_answer', $rows);
        $team->qubaid = (int)$quba->get_id();
        $team->personal = (int)$personal;
        $DB->update_record('twostage_team', (object)[
            'id' => $team->id, 'qubaid' => $team->qubaid, 'personal' => $team->personal,
        ]);
    }

    /**
     * Throws the answer sheet of a team away. Needs the lock of the team.
     *
     * @param stdClass $team Row of twostage_team.
     */
    public static function discard(stdClass $team): void {
        global $DB;
        if ($team->qubaid) {
            question_engine::delete_questions_usage_by_activity($team->qubaid);
        }
        $DB->delete_records('twostage_answer', ['teamid' => $team->id]);
        $DB->delete_records('twostage_opinion', ['teamid' => $team->id]);
        $team->qubaid = 0;
        $team->personal = 0;
        $DB->update_record('twostage_team', (object)['id' => $team->id, 'qubaid' => 0, 'personal' => 0, 'mark' => null]);
    }

    /**
     * Throws the answer sheets of all teams of an activity away, with everything that belongs to them.
     *
     * @param int $twostageid Activity.
     * @param bool $rehearsal Only teams of rehearsals.
     */
    public static function delete_all(int $twostageid, bool $rehearsal = false): void {
        global $DB;
        $which = 't.twostageid = :twostageid' . ($rehearsal ? ' AND t.rehearsal = 1' : '');
        $params = ['twostageid' => $twostageid];
        question_engine::delete_questions_usage_by_activities(
            new \qubaid_join('{twostage_team} t', 't.qubaid', $which . ' AND t.qubaid > 0', $params)
        );
        $teams = "SELECT t.id FROM {twostage_team} t WHERE $which";
        $DB->delete_records_select('twostage_answer', "teamid IN ($teams)", $params);
        $DB->delete_records_select('twostage_opinion', "teamid IN ($teams)", $params);
    }

    /**
     * Loads the usage of a team.
     *
     * @param stdClass $team Row of twostage_team.
     * @return question_usage_by_activity
     */
    public static function load(stdClass $team): question_usage_by_activity {
        return question_engine::load_questions_usage_by_activity((int)$team->qubaid);
    }

    /**
     * The present answer to a question as short text.
     *
     * @param question_attempt $qa Attempt at one question.
     * @return string Empty if there is no answer.
     */
    public static function summary(question_attempt $qa): string {
        $data = $qa->get_last_qt_data();
        if (!$data) {
            return '';
        }
        $summary = answer_text::tidy($qa->get_question(), (string)$qa->get_question()->summarise_response($data));
        return \core_text::substr($summary, 0, 4000);
    }

    /**
     * How far the answer to a question is.
     *
     * @param question_attempt $qa Attempt at one question.
     * @param string $summary Text of the answer.
     * @return string info, empty, partial, complete or closed.
     */
    public static function status(question_attempt $qa, string $summary): string {
        $question = $qa->get_question();
        if (!$question->length) {
            return 'info';
        }
        if ($qa->get_state()->is_finished()) {
            return 'closed';
        }
        $data = $qa->get_last_qt_data();
        if (!$data || $summary === '') {
            return 'empty';
        }
        return $question->is_complete_response($data) ? 'complete' : 'partial';
    }
}
