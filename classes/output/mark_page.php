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
 * Open answers of the teams to one question.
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
use mod_twostage\local\display;
use mod_twostage\local\sheet;
use mod_twostage\local\team_state;
use question_engine_data_mapper;
use qubaid_list;
use stdClass;

/**
 * Goes through the answers question by question, because that is fairer and faster than team by team.
 */
final class mark_page implements renderable, templatable {
    /** @var int Answers on one page. Each has an editor for the comment. */
    private const PERPAGE = 10;

    /** @var stdClass[] Teams that have handed in, by id. */
    private array $teams;

    /** @var array[] By place in the quiz: team id => usage slot and whether the answer is open. */
    private array $answers = [];

    /** @var int[] Teams on this page. */
    private array $shown = [];

    /**
     * Finds the open answers.
     *
     * @param activity $activity Activity.
     * @param int $slot Place in the quiz, 0 for the first with an open answer.
     * @param bool $all Whether marked answers are wanted as well.
     */
    public function __construct(
        /** @var activity Activity. */
        private readonly activity $activity,
        /** @var int Place in the quiz. */
        private int $slot,
        /** @var bool Whether marked answers are wanted as well. */
        private readonly bool $all,
    ) {
        $this->teams = array_filter(
            access::staff_teams($activity),
            fn($team) => in_array($team->state, team_state::DONE, true) && $team->qubaid
        );
        $this->find();
        if (!isset($this->answers[$this->slot])) {
            $open = array_filter($this->answers, fn($list) => array_filter(array_column($list, 'open')));
            $this->slot = (int)(array_key_first($open) ?? array_key_first($this->answers));
        }
        $list = $this->answers[$this->slot] ?? [];
        $this->shown = array_slice(array_keys($this->all ? $list : array_filter($list, fn($a) => $a->open)), 0, self::PERPAGE);
        if ($this->all) {
            $this->shown = array_keys($list);
        }
    }

    /**
     * Reads the last state of every answer that needs a person.
     */
    private function find(): void {
        global $DB;
        if (!$this->teams) {
            return;
        }
        $byusage = array_column($this->teams, 'id', 'qubaid');
        $steps = (new question_engine_data_mapper())->load_questions_usages_latest_steps(
            new qubaid_list(array_keys($byusage)),
            null,
            'qa.id AS questionattemptid, qa.questionusageid, qa.slot, qa.behaviour, qas.state'
        );
        [$in, $params] = $DB->get_in_or_equal(array_keys($this->teams));
        $places = [];
        foreach ($DB->get_records_select('twostage_answer', "teamid $in", $params, '', 'id, teamid, slot, usageslot') as $row) {
            $places[$row->teamid][$row->usageslot] = (int)$row->slot;
        }
        foreach ($steps as $step) {
            $open = $step->state === 'needsgrading';
            if (!$open && $step->behaviour !== 'manualgraded') {
                continue;
            }
            $teamid = (int)$byusage[$step->questionusageid];
            if (isset($places[$teamid][$step->slot])) {
                $this->answers[$places[$teamid][$step->slot]][$teamid] = (object)['slot' => (int)$step->slot, 'open' => $open];
            }
        }
        ksort($this->answers);
        foreach ($this->answers as &$list) {
            // The order of the teams, so that a page looks the same after saving.
            $list = array_replace(array_intersect_key($this->teams, $list), $list);
        }
    }

    /**
     * Number of answers that wait for a mark.
     *
     * @return int
     */
    public function open(): int {
        return array_sum(array_map(fn($list) => count(array_filter(array_column($list, 'open'))), $this->answers));
    }

    /**
     * Loads scripts and styles of the questions. Call it before the header is printed.
     */
    public function prepare_head(): void {
        foreach ($this->shown as $teamid) {
            sheet::load($this->teams[$teamid])->render_question_head_html($this->answers[$this->slot][$teamid]->slot);
        }
        \question_engine::initialise_js();
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $cmid = (int)$this->activity->cm->id;
        $url = fn(array $more) => (new \moodle_url('/mod/twostage/mark.php', ['id' => $cmid] + $more))->out(false);
        $questions = [];
        foreach ($this->answers as $slot => $list) {
            $open = count(array_filter(array_column($list, 'open')));
            $questions[] = [
                'name' => get_string('questionnumber', 'mod_twostage', $slot),
                'open' => $open,
                'current' => $slot === $this->slot,
                'url' => $url(['slot' => $slot, 'all' => (int)$this->all]),
            ];
        }
        $cards = [];
        $seen = [];
        foreach ($this->shown as $teamid) {
            $quba = sheet::load($this->teams[$teamid]);
            $usageslot = $this->answers[$this->slot][$teamid]->slot;
            $questionid = $quba->get_question($usageslot)->id;
            $cards[] = [
                'teamid' => $teamid,
                'name' => $this->teams[$teamid]->name,
                'open' => $this->answers[$this->slot][$teamid]->open,
                // The question is the same for most teams. One time is enough to read it.
                'again' => isset($seen[$questionid]),
                'html' => $quba->render_question($usageslot, display::staff(true), (string)$this->slot),
            ];
            $seen[$questionid] = true;
        }
        return [
            'cmid' => $cmid,
            'sesskey' => sesskey(),
            'action' => $url(['slot' => $this->slot, 'all' => (int)$this->all]),
            'slot' => $this->slot,
            'questions' => $questions,
            'nothing' => !$this->answers,
            'alldone' => $this->answers && !$cards,
            'cards' => $cards,
            'all' => $this->all,
            'toggleurl' => $url(['slot' => $this->slot, 'all' => (int)!$this->all]),
            'reporturl' => access::may($this->activity, 'viewreports')
                ? (new \moodle_url('/mod/twostage/report.php', ['id' => $this->activity->cm->id]))->out(false)
                : null,
        ];
    }
}
