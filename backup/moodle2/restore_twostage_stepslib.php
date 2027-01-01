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
 * Reads a backup of a two-stage exam.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\activity;
use mod_twostage\local\answer_service;
use mod_twostage\local\locks;
use mod_twostage\local\note_service;
use mod_twostage\local\preset;
use mod_twostage\local\result_service;
use mod_twostage\local\round_service;
use mod_twostage\local\team_state;

/**
 * Checks every value as if somebody had typed it: a backup is a file that can be edited.
 */
class restore_twostage_activity_structure_step extends restore_questions_activity_structure_step {
    /** @var stdClass|null Team whose answer sheet comes next. */
    private ?stdClass $team = null;

    /** @var bool Whether the results were visible already. Nobody gets a second message about them. */
    private bool $released = false;

    /**
     * Elements of the file.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $paths = [
            new restore_path_element('twostage', '/activity/twostage'),
            new restore_path_element('ts_question', '/activity/twostage/question_list/ts_question'),
        ];
        if ($this->get_setting_value('userinfo')) {
            $team = new restore_path_element('twostage_team', '/activity/twostage/team_list/ts_team');
            $paths[] = $team;
            $this->add_question_usages($team, $paths);
            $paths[] = new restore_path_element('ts_answer', $team->get_path() . '/answer_list/ts_answer');
            $paths[] = new restore_path_element('ts_opinion', $team->get_path() . '/opinion_list/ts_opinion');
            foreach (['member', 'result', 'note', 'log'] as $name) {
                $paths[] = new restore_path_element("ts_$name", "/activity/twostage/{$name}_list/ts_$name");
            }
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Settings.
     *
     * @param array $data Record.
     */
    protected function process_twostage($data) {
        global $DB;
        $data = (object)$data;
        $users = $this->get_setting_value('userinfo');
        $data->course = $this->get_courseid();
        $data->name = core_text::substr(clean_param($data->name, PARAM_TEXT), 0, 255);
        $data->preset = $this->known($data->preset, array_keys(preset::all()), preset::TALK);
        $data->behaviour = preset::behaviour($data->preset);
        foreach (
            [
                'scoring' => [0, 2], 'weight' => [1, 99], 'neverworse' => [0, 1], 'basis' => [0, 1], 'grade' => [1, 10000],
                'timelimit' => [MINSECS, 8 * HOURSECS], 'startmode' => [0, 1], 'teamsize' => [2, 12], 'reflection' => [0, 2],
                'showright' => [0, 1], 'opinionnames' => [0, 1], 'completiontookpart' => [0, 1],
            ] as $field => [$least, $most]
        ) {
            $data->$field = max($least, min($most, (int)$data->$field));
        }
        $states = [
            activity::SETUP, activity::WAITING, activity::RUNNING, activity::PAUSED, activity::ENDED, activity::RELEASED,
        ];
        $data->state = $users ? $this->known($data->state, $states, activity::SETUP) : activity::SETUP;
        $data->timereleased = $users ? max(0, (int)$data->timereleased) : 0;
        $data->releasedby = $users ? (int)$this->get_mappingid('user', $data->releasedby) : 0;
        $this->released = $data->timereleased > 0;
        if ((int)$data->releasetime > 1) {
            $data->releasetime = $this->apply_date_offset((int)$data->releasetime);
        }
        // The quiz may be restored after this activity. It is found at the end.
        $data->quizid = (int)$data->quizid;
        $this->apply_activity_instance($DB->insert_record('twostage', $data));
    }

    /**
     * Chosen place of the quiz.
     *
     * @param array $data Record.
     */
    protected function process_ts_question($data) {
        global $DB;
        $DB->insert_record('twostage_question', (object)[
            'twostageid' => $this->get_new_parentid('twostage'),
            'slot' => (int)$data['slot'],
            'sortorder' => (int)$data['sortorder'],
            'maxmark' => max(0, (float)$data['maxmark']),
        ]);
    }

    /**
     * Team.
     *
     * @param array $data Record.
     */
    protected function process_twostage_team($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $states = [team_state::FORMED, ...team_state::ACTIVE, ...team_state::DONE];
        $data->twostageid = $this->get_new_parentid('twostage');
        $data->groupid = (int)$this->get_mappingid('group', $data->groupid);
        $data->name = $this->text($data->name, 100);
        $data->place = $this->text($data->place, 100);
        $data->code = core_text::substr(clean_param($data->code, PARAM_ALPHANUM), 0, 12);
        $data->origin = $this->known($data->origin, ['drawn', 'group', 'code', 'hand'], 'hand');
        $data->state = $this->known($data->state, $states, team_state::FORMED);
        $data->mark = is_numeric($data->mark) ? max(0, min(1, (float)$data->mark)) : null;
        $data->handedinby = (int)$this->get_mappingid('user', $data->handedinby);
        $data->personal = (int)(bool)$data->personal;
        $data->qubaid = 0;
        $data->writerwindow = '';
        $data->id = $DB->insert_record('twostage_team', $data);
        $this->set_mapping('twostage_team', $oldid, $data->id);
        $this->team = $data;
    }

    /**
     * Joins the answer sheet that was just restored to its team.
     *
     * @param int $newusageid Usage.
     */
    protected function inform_new_usage_id($newusageid) {
        global $DB;
        $DB->set_field('twostage_team', 'qubaid', $newusageid, ['id' => $this->team->id]);
    }

    /**
     * State of an answer.
     *
     * @param array $data Record.
     */
    protected function process_ts_answer($data) {
        global $DB;
        $data = (object)$data;
        $data->teamid = $this->get_new_parentid('twostage_team');
        $data->userid = (int)$this->get_mappingid('user', $data->userid);
        $data->status = $this->known($data->status, ['empty', 'partial', 'complete', 'closed', 'info'], 'empty');
        $data->requestid = '';
        $DB->insert_record('twostage_answer', $data);
    }

    /**
     * Opinion of a member.
     *
     * @param array $data Record.
     */
    protected function process_ts_opinion($data) {
        $data = (object)$data;
        $data->teamid = $this->get_new_parentid('twostage_team');
        $data->reason = $this->text($data->reason, 255);
        $data->agrees = (int)(bool)$data->agrees;
        $data->differed = (int)(bool)$data->differed;
        $this->of_person('twostage_opinion', $data);
    }

    /**
     * Person.
     *
     * @param array $data Record.
     */
    protected function process_ts_member($data) {
        $data = (object)$data;
        $data->twostageid = $this->get_new_parentid('twostage');
        $data->teamid = (int)$this->get_mappingid('twostage_team', $data->teamid);
        $data->present = max(0, min(2, (int)$data->present));
        foreach (['admitted', 'tookpart', 'excused'] as $field) {
            $data->$field = (int)(bool)$data->$field;
        }
        $data->excusereason = $this->text($data->excusereason, 255);
        $this->of_person('twostage_member', $data);
    }

    /**
     * Result.
     *
     * @param array $data Record.
     */
    protected function process_ts_result($data) {
        $data = (object)$data;
        $data->twostageid = $this->get_new_parentid('twostage');
        $data->teamid = (int)$this->get_mappingid('twostage_team', $data->teamid);
        foreach (['individual', 'team', 'result'] as $field) {
            $data->$field = is_numeric($data->$field) ? max(0, min(100, (float)$data->$field)) : null;
        }
        $data->rule = $this->known($data->rule, result_service::RULES, 'waiting');
        $data->waiting = $this->known($data->waiting, ['', 'team', 'round', 'individual'], '');
        $data->timetold = (int)$data->timetold ?: ($this->released ? time() : 0);
        $this->of_person('twostage_result', $data);
    }

    /**
     * Note a student has shared.
     *
     * @param array $data Record.
     */
    protected function process_ts_note($data) {
        $data = (object)$data;
        $data->twostageid = $this->get_new_parentid('twostage');
        $data->note = $this->text($data->note, note_service::LENGTH);
        $data->shared = (int)(bool)$data->shared;
        $this->of_person('twostage_note', $data);
    }

    /**
     * Entry of the journal.
     *
     * @param array $data Record.
     */
    protected function process_ts_log($data) {
        global $DB;
        $data = (object)$data;
        $data->twostageid = $this->get_new_parentid('twostage');
        $data->teamid = (int)$this->get_mappingid('twostage_team', $data->teamid);
        $data->userid = (int)$this->get_mappingid('user', $data->userid);
        $data->action = core_text::substr(clean_param($data->action, PARAM_ALPHAEXT), 0, 30);
        $data->info = $this->text($data->info, 100);
        $DB->insert_record('twostage_log', $data);
    }

    /**
     * Files of answers and of the introduction.
     */
    protected function after_execute() {
        parent::after_execute();
        $this->add_related_files('mod_twostage', 'intro', null);
    }

    /**
     * Joins the activity to its quiz and ends what cannot go on. Everything in the backup has been restored now.
     */
    protected function after_restore() {
        global $DB;
        $id = $this->task->get_activityid();
        $courseid = $this->get_courseid();
        $record = $DB->get_record('twostage', ['id' => $id], '*', MUST_EXIST);
        $DB->set_field('twostage', 'quizid', $this->quiz((int)$record->quizid, $courseid), ['id' => $id]);
        // The identity of a question on a sheet comes from the sheet itself.
        foreach ($DB->get_records('twostage_team', ['twostageid' => $id]) as $team) {
            $used = $DB->get_records_menu('question_attempts', ['questionusageid' => $team->qubaid], '', 'slot, questionid');
            foreach ($DB->get_records('twostage_answer', ['teamid' => $team->id], '', 'id, usageslot') as $answer) {
                if (isset($used[$answer->usageslot])) {
                    $DB->set_field('twostage_answer', 'questionid', $used[$answer->usageslot], ['id' => $answer->id]);
                } else {
                    $DB->delete_records('twostage_answer', ['id' => $answer->id]);
                }
            }
        }
        rebuild_course_cache($courseid, true);
        $activity = activity::from_id($id);
        $this->end_running($activity);
        round_service::sync($activity);
    }

    /**
     * A team that was in the middle of its work when the backup was made hands in what it had.
     *
     * @param activity $activity Activity.
     */
    private function end_running(activity $activity): void {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal([...team_state::ACTIVE, ...team_state::DONE]);
        foreach ($DB->get_records_select('twostage_team', "twostageid = ? AND state $in", [$activity->id(), ...$params]) as $team) {
            if (!$team->qubaid) {
                // Edited by hand: a round without an answer sheet.
                $DB->update_record('twostage_team', (object)['id' => $team->id, 'state' => team_state::FORMED, 'mark' => null]);
            } else if (in_array($team->state, team_state::ACTIVE, true)) {
                locks::team((int)$team->id, fn() => answer_service::finish($activity, $team, 0));
            }
        }
    }

    /**
     * New id of the quiz. Without the quiz in the backup, for example when only this activity is duplicated, the same quiz
     * is used if it is in the same course.
     *
     * @param int $oldid Id in the backup.
     * @param int $courseid Course.
     * @return int 0 for none. A teacher then has to choose one.
     */
    private function quiz(int $oldid, int $courseid): int {
        $newid = (int)$this->get_mappingid('quiz', $oldid);
        if ($newid) {
            return $newid;
        }
        $cm = $this->task->is_samesite() ? get_coursemodule_from_instance('quiz', $oldid, $courseid) : false;
        $allowed = $cm
            && has_capability('mod/quiz:viewreports', context_module::instance($cm->id), $this->task->get_userid());
        return $allowed ? $oldid : 0;
    }

    /**
     * Stores a record of a person. Somebody who was not restored gets none, and nobody gets two.
     *
     * @param string $table Table.
     * @param stdClass $data Record with the old user id.
     */
    private function of_person(string $table, stdClass $data): void {
        global $DB;
        $data->userid = (int)$this->get_mappingid('user', $data->userid);
        $unique = ['userid' => $data->userid] + (isset($data->twostageid)
            ? ['twostageid' => $data->twostageid]
            : ['teamid' => $data->teamid, 'slot' => $data->slot]);
        if ($data->userid && !$DB->record_exists($table, $unique)) {
            $DB->insert_record($table, $data);
        }
    }

    /**
     * Plain text as people have typed it. Pages escape it, so "p<0.05" has to survive.
     *
     * @param mixed $value Value from the file.
     * @param int $length Most characters.
     * @return string
     */
    private function text($value, int $length): string {
        return core_text::substr(fix_utf8((string)$value), 0, $length);
    }

    /**
     * Returns a value only if it is one of the known ones.
     *
     * @param mixed $value Value from the file.
     * @param array $known Known values.
     * @param string $default Used for everything else.
     * @return string
     */
    private function known($value, array $known, string $default): string {
        return in_array((string)$value, $known, true) ? (string)$value : $default;
    }
}
