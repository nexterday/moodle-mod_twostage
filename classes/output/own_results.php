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
 * Result of a student, with the own and the shared answers side by side.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\answer_text;
use mod_twostage\local\note_service;
use mod_twostage\local\sheet;
use mod_twostage\local\source_quiz;
use mod_twostage\local\team_state;
use question_attempt;
use stdClass;

/**
 * "You had B, your team chose C." Shown only after result_service::may_see() has agreed.
 */
final class own_results implements renderable, templatable {
    /** @var stdClass|null Team, if the person took part. */
    private ?stdClass $team = null;

    /** @var stdClass|null Row of twostage_result. */
    private ?stdClass $result;

    /**
     * Loads what belongs to the person.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     */
    public function __construct(
        /** @var activity Activity. */
        private readonly activity $activity,
        /** @var int Person. */
        private readonly int $userid,
    ) {
        global $DB;
        $member = access::member($activity, $userid);
        if ($member && $member->teamid && $member->tookpart) {
            $team = $DB->get_record('twostage_team', ['id' => $member->teamid]);
            $this->team = $team && $team->qubaid && in_array($team->state, team_state::DONE, true) ? $team : null;
        }
        $this->result = $DB->get_record('twostage_result', ['twostageid' => $activity->id(), 'userid' => $userid]) ?: null;
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $questions = $this->questions();
        $changed = count(array_filter(array_column($questions, 'better')));
        $note = note_service::get($this->activity, $this->userid);
        $mode = (int)$this->activity->record->reflection;
        $id = (int)$this->activity->cm->id;
        return $this->head() + [
            'cmid' => $id,
            'sesskey' => sesskey(),
            'team' => $this->team?->name,
            'questions' => $questions,
            'changed' => $changed ? (string)$changed : '',
            'showright' => (bool)$this->activity->record->showright,
            'sheeturl' => $this->team
                ? (new \moodle_url('/mod/twostage/sheet.php', ['id' => $id, 'team' => $this->team->id]))->out(false)
                : null,
            'reflection' => $mode !== note_service::OFF,
            'mode' => $mode,
            'shared' => $mode === note_service::SHARED,
            'note' => $note->note ?? '',
            'length' => note_service::LENGTH,
        ];
    }

    /**
     * Result in numbers and the rule in words.
     *
     * @return array
     */
    private function head(): array {
        $result = $this->result;
        $percent = fn($value) => $value === null ? null : format_float((float)$value, 1, true, true) . ' %';
        $rule = $result->rule ?? 'nothing';
        if ($rule === 'alone' && $result->individual === null) {
            $rule = 'nothing';
        }
        $marks = (int)$this->activity->record->scoring !== activity::SCORING_NONE;
        $weight = (int)$this->activity->record->weight;
        return [
            'marks' => $marks,
            'result' => $marks ? $percent($result->result ?? null) : null,
            'individual' => $marks ? $percent($result->individual ?? null) : null,
            'teamresult' => $marks && $this->team ? $percent($result->team ?? null) : null,
            'rule' => get_string('own_' . $rule, 'mod_twostage', (object)['alone' => $weight, 'team' => 100 - $weight]),
        ];
    }

    /**
     * Each question with both answers.
     *
     * @return array[]
     */
    private function questions(): array {
        global $DB;
        if (!$this->team) {
            return [];
        }
        $quiz = source_quiz::of($this->activity);
        $alone = $quiz?->answers([$this->userid])[$this->userid] ?? [];
        $numbers = array_column($quiz?->places() ?? [], 'number', 'slot');
        $quba = sheet::load($this->team);
        $list = [];
        foreach ($DB->get_records('twostage_answer', ['teamid' => $this->team->id], 'slot') as $row) {
            $qa = $quba->get_question_attempt((int)$row->usageslot);
            if ($row->status === 'info') {
                continue;
            }
            $question = $qa->get_question();
            $own = $alone[(int)$row->slot] ?? null;
            $same = $own && $own->questionid === (int)$row->questionid;
            $right = $this->activity->record->showright
                ? answer_text::tidy($question, (string)$qa->get_right_answer_summary())
                : '';
            $teamright = self::team_right($qa);
            $list[] = [
                'number' => $numbers[$row->slot] ?? $row->slot,
                'text' => answer_text::blanks($question->format_questiontext($qa)),
                'own' => $same ? $this->text(answer_text::tidy($question, $own->summary)) : '',
                'other' => $own && !$same,
                'ownmark' => $same && $own->summary !== '' ? self::sign($own->right) : null,
                'answer' => $this->text((string)$row->summary),
                'teammark' => (string)$row->summary !== '' ? self::sign($teamright) : null,
                'right' => $this->text($right),
                'better' => $same && $own->right === false && $teamright === true,
                'comment' => $qa->has_manual_comment()
                    ? $qa->get_behaviour()->format_comment(null, null, $this->activity->context)
                    : '',
            ];
        }
        return $list;
    }

    /**
     * Whether the answer of the team is right.
     *
     * @param question_attempt $qa Attempt at the question.
     * @return bool|null Null while nobody has marked it.
     */
    private static function team_right(question_attempt $qa): ?bool {
        return source_quiz::is_right((object)['state' => (string)$qa->get_state(), 'maxmark' => $qa->get_max_mark()]);
    }

    /**
     * Name and look of a sign beside an answer. Never colour alone.
     *
     * @param bool|null $right Whether the answer is right.
     * @return array
     */
    private static function sign(?bool $right): array {
        $name = match ($right) {
            true => 'right',
            false => 'wrong',
            null => 'open',
        };
        return ['look' => $name, 'name' => get_string('sign_' . $name, 'mod_twostage')];
    }

    /**
     * Plain text with formulas drawn by the filters of the site.
     *
     * @param string $text Plain text.
     * @return string HTML, escaped.
     */
    private function text(string $text): string {
        $options = ['context' => $this->activity->context, 'para' => false];
        return $text === '' ? '' : format_text(nl2br(s($text)), FORMAT_HTML, $options);
    }
}
