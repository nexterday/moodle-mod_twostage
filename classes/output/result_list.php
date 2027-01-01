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
 * Results of all people for staff.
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
use mod_twostage\local\result_service;
use mod_twostage\local\source_quiz;
use stdClass;

/**
 * One row for each person, with the parts and the rule, so that every result can be checked by hand.
 */
final class result_list implements renderable, templatable {
    /** @var array[] Rows. */
    private array $rows = [];

    /** @var int[] People on the page. */
    private array $userids;

    /**
     * Loads the results of the people the current staff member may see.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group, 0 for all visible ones.
     */
    public function __construct(
        /** @var activity Activity. */
        private readonly activity $activity,
        /** @var int Group. */
        private readonly int $groupid,
    ) {
        global $DB;
        $people = access::people($activity, $groupid);
        $this->userids = array_map('intval', array_keys($people));
        $conditions = ['twostageid' => $activity->id()];
        $teams = $DB->get_records('twostage_team', $conditions + ['rehearsal' => 0], '', 'id, name, mark');
        $members = array_column($DB->get_records('twostage_member', $conditions), null, 'userid');
        $results = array_column($DB->get_records('twostage_result', $conditions), null, 'userid');
        foreach ($people as $userid => $user) {
            $this->rows[] = $this->row($user, $members[$userid] ?? null, $results[$userid] ?? null, $teams);
        }
    }

    /**
     * One person.
     *
     * @param stdClass $user User.
     * @param stdClass|null $member Row of twostage_member.
     * @param stdClass|null $result Row of twostage_result.
     * @param stdClass[] $teams Teams by id.
     * @return array
     */
    private function row(stdClass $user, ?stdClass $member, ?stdClass $result, array $teams): array {
        $rule = $result->rule ?? 'nothing';
        if ($rule === 'alone' && $result->individual === null) {
            $rule = 'nothing';
        }
        $waiting = $result->waiting ?? '';
        $percent = fn($value) => $value === null ? '' : format_float((float)$value, 1, true, true) . ' %';
        return person::export($user, $this->activity->context) + [
            'team' => $member ? ($teams[$member->teamid]->name ?? '') : '',
            'sheeturl' => $member && ($teams[$member->teamid]->mark ?? null) !== null
                ? (new \moodle_url('/mod/twostage/sheet.php', [
                    'id' => $this->activity->cm->id, 'team' => $member->teamid,
                ]))->out(false)
                : null,
            'individual' => $percent($result->individual ?? null),
            'teamresult' => $percent($result->team ?? null),
            'result' => $percent($result->result ?? null),
            'rule' => $waiting ? get_string('waiting_' . $waiting, 'mod_twostage') : get_string('rule_' . $rule, 'mod_twostage'),
            'open' => (bool)$waiting,
            'part' => $member && $member->excused ? 'excused' : ($member && $member->tookpart ? 'yes' : 'no'),
            'canpart' => $member && isset($teams[$member->teamid]),
            'reason' => $member->excusereason ?? '',
        ];
    }

    /**
     * Rows for a file: header and values as text.
     *
     * @return array Columns and rows.
     */
    public function table(): array {
        $columns = ['name', 'team', 'individual', 'teamresult', 'result', 'rule', 'reason'];
        $rows = [];
        foreach ($this->rows as $row) {
            $rows[] = array_map(function ($column) use ($row) {
                $text = (string)$row[$column];
                // A spreadsheet must not take a name for a formula.
                return preg_match('/^[=+\-@\t\r]/', $text) ? "'" . $text : $text;
            }, $columns);
        }
        return [array_map(fn($column) => get_string('column_' . $column, 'mod_twostage'), $columns), $rows];
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $id = $this->activity->cm->id;
        $open = count(array_filter(array_column($this->rows, 'open')));
        $released = $this->activity->is_released();
        $held = $this->activity->record->state === activity::SETUP ? 0 : result_service::held_back($this->activity, $this->userids);
        $quiz = $released || $this->activity->record->state !== activity::ENDED ? null : source_quiz::of($this->activity);
        $begin = $quiz ? count($quiz->can_begin_another($this->userids)) : 0;
        $quizcm = get_fast_modinfo($this->activity->course)->instances['quiz'][$this->activity->record->quizid] ?? null;
        return [
            'cmid' => $id,
            'sesskey' => sesskey(),
            'groupid' => $this->groupid,
            'rows' => $this->rows,
            'marks' => (int)$this->activity->record->scoring !== activity::SCORING_NONE,
            'canchange' => access::may($this->activity, 'grade'),
            'open' => $open,
            'released' => $released,
            'releasedtext' => $released ? get_string('released_since', 'mod_twostage', userdate(
                (int)$this->activity->record->timereleased,
                get_string('strftimedatetimeshort', 'langconfig')
            )) : '',
            'canrelease' => !$released && $this->activity->record->state === activity::ENDED
                && access::may($this->activity, 'release'),
            'cantakeback' => $released && access::may($this->activity, 'release'),
            'planned' => !$released && (int)$this->activity->record->releasetime > 1
                ? userdate((int)$this->activity->record->releasetime)
                : '',
            'held' => $held ? (string)$held : '',
            'canbegin' => $begin ? (string)$begin : '',
            'quizurl' => $quizcm && has_capability('moodle/course:manageactivities', $quizcm->context)
                ? (new \moodle_url('/course/modedit.php', ['update' => $quizcm->id], 'id_reviewoptionshdr'))->out(false)
                : null,
            'downloadurl' => (new \moodle_url('/mod/twostage/report.php', [
                'id' => $id, 'group' => $this->groupid, 'download' => 1,
            ]))->out(false),
        ];
    }
}
