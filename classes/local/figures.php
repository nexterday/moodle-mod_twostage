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
 * Figures per question for the next lecture.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use question_engine_data_mapper;
use qubaid_list;
use stdClass;

/**
 * Compares what people answered alone with what their teams answered.
 *
 * Counts only people who took part, and only when there are enough of them that a figure says something.
 */
final class figures {
    /** @var int Smaller groups get no figures. */
    public const MINIMUM = 5;

    /** @var int Number of people who are counted. */
    public readonly int $people;

    /** @var stdClass[] Questions by place. */
    private array $questions = [];

    /**
     * Counts.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group, 0 for all the current staff member may see.
     */
    public function __construct(
        /** @var activity Activity. */
        private readonly activity $activity,
        int $groupid,
    ) {
        global $DB;
        $visible = access::people($activity, $groupid);
        $members = $DB->get_records('twostage_member', ['twostageid' => $activity->id(), 'tookpart' => 1, 'excused' => 0]);
        $teamof = [];
        foreach ($members as $member) {
            if ($member->teamid && isset($visible[$member->userid])) {
                $teamof[(int)$member->userid] = (int)$member->teamid;
            }
        }
        $this->people = count($teamof);
        if ($this->people < self::MINIMUM) {
            return;
        }
        $teams = $this->of_teams(array_unique($teamof));
        $alone = source_quiz::of($activity)?->answers(array_keys($teamof)) ?? [];
        foreach ($teams as $answers) {
            foreach ($answers as $slot => $answer) {
                $row = $this->row($slot);
                $row->teams++;
                $row->teamsright += (int)$answer->right;
            }
        }
        foreach ($teamof as $userid => $teamid) {
            foreach ($teams[$teamid] ?? [] as $slot => $answer) {
                $own = $alone[$userid][$slot] ?? null;
                // With a random place somebody may have had another question alone. That says nothing about a change.
                if (!$own || $own->right === null || $own->questionid !== $answer->questionid) {
                    continue;
                }
                $row = $this->row($slot);
                $row->alone++;
                $row->aloneright += (int)$own->right;
                $row->better += (int)(!$own->right && $answer->right);
                $row->worse += (int)($own->right && !$answer->right);
            }
        }
        $this->add_opinions(array_unique($teamof), $visible);
    }

    /**
     * Questions, those that most teams got wrong first.
     *
     * @return stdClass[] slot, teams, teamsright, alone, aloneright, better, worse, differed, reasons.
     */
    public function questions(): array {
        $list = array_values($this->questions);
        $share = fn(int $right, int $all) => $all ? $right / $all : 2;
        usort($list, fn($a, $b) => [$share($a->teamsright, $a->teams), $share($a->aloneright, $a->alone), $a->slot]
            <=> [$share($b->teamsright, $b->teams), $share($b->aloneright, $b->alone), $b->slot]);
        return $list;
    }

    /**
     * Answers of finished teams that are marked.
     *
     * @param int[] $teamids Teams.
     * @return array[] Team id => place => questionid and right.
     */
    private function of_teams(array $teamids): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($teamids, SQL_PARAMS_NAMED);
        [$states, $more] = $DB->get_in_or_equal(team_state::DONE, SQL_PARAMS_NAMED, 'st');
        $usages = $DB->get_records_select_menu(
            'twostage_team',
            "id $in AND state $states AND qubaid > 0 AND rehearsal = 0",
            $params + $more,
            '',
            'qubaid, id'
        );
        if (!$usages) {
            return [];
        }
        $places = [];
        foreach ($DB->get_records_select('twostage_answer', "teamid $in", $params, '', 'id, teamid, slot, usageslot') as $row) {
            $places[$row->teamid][$row->usageslot] = (int)$row->slot;
        }
        $steps = (new question_engine_data_mapper())->load_questions_usages_latest_steps(
            new qubaid_list(array_keys($usages)),
            null,
            'qa.id AS questionattemptid, qa.questionusageid, qa.slot, qa.questionid, qa.maxmark, qas.state'
        );
        $result = [];
        foreach ($steps as $step) {
            $teamid = (int)$usages[$step->questionusageid];
            $right = source_quiz::is_right($step);
            if ($right !== null && isset($places[$teamid][$step->slot])) {
                $result[$teamid][$places[$teamid][$step->slot]] = (object)[
                    'questionid' => (int)$step->questionid,
                    'right' => $right,
                ];
            }
        }
        return $result;
    }

    /**
     * Adds how many people saw an answer differently, with their reasons.
     *
     * @param int[] $teamids Teams.
     * @param stdClass[] $people People the current staff member may see.
     */
    private function add_opinions(array $teamids, array $people): void {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($teamids);
        $names = (bool)$this->activity->record->opinionnames;
        foreach ($DB->get_records_select('twostage_opinion', "differed = 1 AND teamid $in", $params, 'slot, id') as $opinion) {
            if (!isset($people[$opinion->userid])) {
                continue;
            }
            $row = $this->row((int)$opinion->slot);
            $row->differed++;
            if ($opinion->reason !== '') {
                $row->reasons[] = ['reason' => $opinion->reason, 'userid' => $names ? (int)$opinion->userid : 0];
            }
        }
    }

    /**
     * Row of a question.
     *
     * @param int $slot Place.
     * @return stdClass
     */
    private function row(int $slot): stdClass {
        return $this->questions[$slot] ??= (object)([
            'slot' => $slot, 'reasons' => [],
        ] + array_fill_keys(['teams', 'teamsright', 'alone', 'aloneright', 'better', 'worse', 'differed'], 0));
    }
}
