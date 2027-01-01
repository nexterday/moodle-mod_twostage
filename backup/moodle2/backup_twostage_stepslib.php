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
 * What a backup of a two-stage exam contains.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Writes settings, and with user data the teams, their sheets, results and shared notes.
 *
 * Left out on purpose: rehearsals, the live state of browsers, and private notes, because students were told that nobody
 * else can read them.
 */
class backup_twostage_activity_structure_step extends backup_questions_activity_structure_step {
    /**
     * Describes the file.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $users = $this->get_setting_value('userinfo');
        $twostage = new backup_nested_element('twostage', ['id'], [
            'name', 'intro', 'introformat', 'quizid', 'preset', 'behaviour', 'scoring', 'weight', 'neverworse', 'basis', 'grade',
            'timelimit', 'startmode', 'teamsize', 'reflection', 'showright', 'opinionnames', 'completiontookpart', 'state',
            'timereleased', 'releasetime', 'releasedby', 'timecreated', 'timemodified',
        ]);
        $question = $this->list($twostage, 'question', ['slot', 'sortorder', 'maxmark']);
        $team = $this->list($twostage, 'team', [
            'groupid', 'name', 'place', 'code', 'origin', 'qubaid', 'state', 'personal', 'timestart', 'timeend', 'timepaused',
            'mark', 'handedinby', 'timehandedin', 'timecreated', 'timemodified',
        ]);
        $this->add_question_usages($team, 'qubaid');
        $answer = $this->list($team, 'answer', [
            'slot', 'usageslot', 'revision', 'userid', 'status', 'summary', 'timemodified',
        ]);
        $opinion = $this->list($team, 'opinion', [
            'userid', 'slot', 'answerrevision', 'agrees', 'differed', 'reason', 'timemodified',
        ]);
        $member = $this->list($twostage, 'member', [
            'userid', 'teamid', 'present', 'admitted', 'tookpart', 'excused', 'excusereason', 'timeseen', 'timejoined',
        ]);
        $result = $this->list($twostage, 'result', [
            'userid', 'teamid', 'individual', 'team', 'result', 'rule', 'waiting', 'timecalculated', 'timetold',
        ]);
        $note = $this->list($twostage, 'note', ['userid', 'note', 'shared', 'timemodified']);
        $log = $this->list($twostage, 'log', ['teamid', 'userid', 'action', 'info', 'timecreated']);

        $twostage->set_source_table('twostage', ['id' => backup::VAR_ACTIVITYID]);
        $question->set_source_table('twostage_question', ['twostageid' => backup::VAR_PARENTID], 'id');
        if ($users) {
            $no = backup_helper::is_sqlparam(0);
            $yes = backup_helper::is_sqlparam(1);
            $team->set_source_table('twostage_team', ['twostageid' => backup::VAR_PARENTID, 'rehearsal' => $no], 'id');
            $answer->set_source_table('twostage_answer', ['teamid' => backup::VAR_PARENTID], 'id');
            $opinion->set_source_table('twostage_opinion', ['teamid' => backup::VAR_PARENTID], 'id');
            $member->set_source_table('twostage_member', ['twostageid' => backup::VAR_PARENTID], 'id');
            $result->set_source_table('twostage_result', ['twostageid' => backup::VAR_PARENTID], 'id');
            $note->set_source_table('twostage_note', ['twostageid' => backup::VAR_PARENTID, 'shared' => $yes], 'id');
            $log->set_source_table('twostage_log', ['twostageid' => backup::VAR_PARENTID], 'id');
        }
        $twostage->annotate_ids('user', 'releasedby');
        $team->annotate_ids('user', 'handedinby');
        $team->annotate_ids('group', 'groupid');
        foreach ([$answer, $opinion, $member, $result, $note, $log] as $element) {
            $element->annotate_ids('user', 'userid');
        }
        $twostage->annotate_files('mod_twostage', 'intro', null);
        return $this->prepare_activity_structure($twostage);
    }

    /**
     * Adds a list of records to an element.
     *
     * @param backup_nested_element $parent Element the list belongs to.
     * @param string $name Name of one record.
     * @param string[] $fields Its fields.
     * @return backup_nested_element One record.
     */
    private function list(backup_nested_element $parent, string $name, array $fields): backup_nested_element {
        $list = new backup_nested_element($name . '_list');
        $item = new backup_nested_element('ts_' . $name, ['id'], $fields);
        $parent->add_child($list);
        $list->add_child($item);
        return $item;
    }
}
