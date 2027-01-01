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
 * What a student sees before the team round, and between its steps.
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
use mod_twostage\local\activity;
use mod_twostage\local\presence;
use mod_twostage\local\result_service;
use mod_twostage\local\room;
use mod_twostage\local\round_service;
use mod_twostage\local\source_quiz;
use mod_twostage\local\team_service;
use mod_twostage\local\team_state;
use stdClass;

/**
 * Says where the person stands: still to answer alone, waiting, in the team round, or finished.
 *
 * Contains no question, no answer and no mark, and of the others only the number of those who are still writing.
 */
final class waiting_room implements renderable, templatable {
    /** @var stdClass Row of twostage_member. */
    private stdClass $member;

    /** @var stdClass|null Row of twostage_team. */
    private ?stdClass $team = null;

    /** @var source_quiz|null Individual part. */
    private ?source_quiz $quiz;

    /** @var string Where the person stands. */
    private string $state;

    /**
     * Finds out where the person stands.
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
        $this->quiz = source_quiz::of($activity);
        $alone = $this->quiz ? $this->quiz->progress([$userid])[$userid]->state : source_quiz::DONE;
        $this->member = $alone === source_quiz::DONE
            ? team_service::seen($activity, $userid)
            : ($DB->get_record('twostage_member', ['twostageid' => $activity->id(), 'userid' => $userid]) ?: (object)[
                'teamid' => 0, 'present' => 0, 'admitted' => 0, 'excused' => 0, 'tookpart' => 0,
            ]);
        if ($this->member->teamid) {
            $team = $DB->get_record('twostage_team', ['id' => $this->member->teamid]);
            $this->team = $team ? round_service::settle($activity, $team) : null;
        }
        $this->state = $this->find_state($alone);
    }

    /**
     * Where the person stands.
     *
     * @param string $alone State of the individual part.
     * @return string End of the language keys wait_<state> and wait_<state>_text.
     */
    private function find_state(string $alone): string {
        if (result_service::may_see($this->activity, $this->userid)) {
            return 'released';
        }
        if ($alone !== source_quiz::DONE && !$this->member->admitted) {
            return match ($alone) {
                source_quiz::WRITING => 'writing',
                source_quiz::OVERDUE => 'overdue',
                default => 'alone',
            };
        }
        return match (true) {
            $this->activity->is_released() => 'held',
            (bool)$this->member->excused => 'excused',
            (int)$this->member->present === presence::ABSENT => 'absent',
            !$this->team => 'noteam',
            in_array($this->team->state, team_state::ACTIVE, true) => 'running',
            in_array($this->team->state, team_state::DONE, true) => 'handedin',
            default => 'team',
        };
    }

    /**
     * Page on which the person should be now.
     *
     * @return string Address, empty to stay here.
     */
    public function next_page(): string {
        $page = ['running' => 'team', 'released' => 'view'][$this->state] ?? null;
        return $page ? (new \moodle_url("/mod/twostage/$page.php", ['id' => $this->activity->cm->id]))->out(false) : '';
    }

    /**
     * Whether the team of the person works at this moment.
     *
     * @return bool
     */
    public function is_running(): bool {
        return $this->state === 'running';
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $quizurl = in_array($this->state, ['alone', 'writing', 'overdue'], true) && $this->quiz->cm->uservisible
            ? $this->quiz->cm->url->out(false)
            : null;
        $waiting = in_array($this->state, ['noteam', 'team'], true);
        return [
            'state' => $this->state,
            'title' => get_string('wait_' . $this->state, 'mod_twostage'),
            'text' => get_string('wait_' . $this->state . '_text', 'mod_twostage'),
            'steps' => $this->steps(),
            'quizurl' => $quizurl,
            'teamurl' => $this->state === 'running' ? $this->next_page() : null,
            'team' => $this->team && !in_array($this->state, ['alone', 'writing', 'overdue'], true) ? $this->team() : null,
            'writing' => $waiting ? $this->writing() : null,
            'pulse' => $waiting,
        ];
    }

    /**
     * Whether a field for the code of a team makes sense.
     *
     * @return bool
     */
    public function asks_for_code(): bool {
        global $DB;
        return $this->state !== 'excused' && !$this->team && $DB->record_exists('twostage_team', [
            'twostageid' => $this->activity->id(), 'origin' => 'code', 'state' => team_state::FORMED, 'rehearsal' => 0,
        ]);
    }

    /**
     * The three steps of the exam, with the one the person is in.
     *
     * @return array[]
     */
    private function steps(): array {
        $now = match ($this->state) {
            'alone', 'writing', 'overdue' => 0,
            'handedin', 'held', 'released' => 2,
            default => 1,
        };
        $steps = [];
        foreach (['alone', 'team', 'results'] as $i => $name) {
            $steps[] = [
                'name' => get_string('step_' . $name, 'mod_twostage'),
                'done' => $i < $now,
                'current' => $i === $now,
                'number' => $i + 1,
            ];
        }
        return $steps;
    }

    /**
     * The own team: name, place and who belongs to it.
     *
     * @return array
     */
    private function team(): array {
        $members = [];
        foreach (person::load(team_service::members($this->team)) as $user) {
            $members[] = person::export($user, $this->activity->context) + ['me' => (int)$user->id === $this->userid];
        }
        return ['name' => $this->team->name, 'place' => $this->team->place, 'members' => $members];
    }

    /**
     * How many people are still writing, as a sentence.
     *
     * @return string
     */
    private function writing(): string {
        $number = room::writing($this->activity, $this->team ? (int)$this->team->groupid : 0);
        return match ($number) {
            0 => get_string('stillwriting_none', 'mod_twostage'),
            1 => get_string('stillwriting_one', 'mod_twostage'),
            default => get_string('stillwriting', 'mod_twostage', $number),
        };
    }
}
