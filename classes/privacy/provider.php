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
 * Personal data of the two-stage exam.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_twostage\local\activity;
use mod_twostage\local\display;
use mod_twostage\local\life;
use mod_twostage\local\result_service;
use stdClass;

/**
 * Tells what is stored, hands it out and deletes it.
 *
 * An export names nobody else, and contains no result the person cannot see on the page.
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[][] Columns about people by table. */
    public const COLUMNS = [
        'twostage' => ['releasedby'],
        'twostage_team' => ['ownerid', 'writerid', 'askedby', 'handedinby', 'timehandedin'],
        'twostage_member' => [
            'userid', 'teamid', 'present', 'admitted', 'tookpart', 'excused', 'excusereason', 'timeseen', 'timejoined',
        ],
        'twostage_answer' => ['userid', 'summary', 'fields', 'timemodified'],
        'twostage_opinion' => ['userid', 'slot', 'agrees', 'differed', 'reason', 'timemodified'],
        'twostage_result' => [
            'userid', 'teamid', 'individual', 'team', 'result', 'rule', 'waiting', 'timecalculated', 'timetold',
        ],
        'twostage_note' => ['userid', 'note', 'shared', 'timemodified'],
        'twostage_log' => ['teamid', 'userid', 'action', 'info', 'timecreated'],
    ];

    /** @var string[] Where people are found: a query for activity and person by table. */
    private const PEOPLE = [
        'SELECT id AS twostageid, releasedby AS userid FROM {twostage}',
        'SELECT twostageid, ownerid AS userid FROM {twostage_team}',
        'SELECT twostageid, writerid AS userid FROM {twostage_team}',
        'SELECT twostageid, askedby AS userid FROM {twostage_team}',
        'SELECT twostageid, handedinby AS userid FROM {twostage_team}',
        'SELECT twostageid, userid FROM {twostage_member}',
        'SELECT twostageid, userid FROM {twostage_result}',
        'SELECT twostageid, userid FROM {twostage_note}',
        'SELECT twostageid, userid FROM {twostage_log}',
        'SELECT t.twostageid, a.userid FROM {twostage_answer} a JOIN {twostage_team} t ON t.id = a.teamid',
        'SELECT t.twostageid, o.userid FROM {twostage_opinion} o JOIN {twostage_team} t ON t.id = o.teamid',
        'SELECT t.twostageid, s.userid FROM {question_attempt_steps} s JOIN {question_attempts} q ON q.id = s.questionattemptid
           JOIN {twostage_team} t ON t.qubaid = q.questionusageid',
    ];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        foreach (self::COLUMNS as $table => $columns) {
            $texts = [];
            foreach ($columns as $column) {
                $texts[$column] = "privacy:metadata:$column";
            }
            $collection->add_database_table($table, $texts, "privacy:metadata:$table");
        }
        $collection->add_subsystem_link('core_question', [], 'privacy:metadata:core_question');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (self::PEOPLE as $people) {
            $list->add_from_sql(
                "SELECT c.id
                   FROM {context} c
                   JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :level
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'twostage'
                   JOIN ($people) p ON p.twostageid = cm.instance
                  WHERE p.userid = :userid",
                ['level' => CONTEXT_MODULE, 'userid' => $userid]
            );
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $id = self::instance($userlist->get_context());
        foreach ($id ? self::PEOPLE : [] as $people) {
            $userlist->add_from_sql('userid', "SELECT p.userid FROM ($people) p WHERE p.twostageid = :id AND p.userid > 0", [
                'id' => $id,
            ]);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            $id = self::instance($context);
            if (!$id) {
                continue;
            }
            $data = \core_privacy\local\request\helper::get_context_data($context, $user);
            foreach (self::collect(activity::from_id($id), (int)$user->id) as $name => $value) {
                $data->$name = $value;
            }
            writer::with_context($context)->export_data([], $data);
            \core_privacy\local\request\helper::export_context_files($context, $user);
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        $id = self::instance($context);
        if ($id) {
            life::clear($id);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            $id = self::instance($context);
            if ($id) {
                life::forget($id, [(int)$contextlist->get_user()->id]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $id = self::instance($userlist->get_context());
        if ($id) {
            life::forget($id, $userlist->get_userids());
        }
    }

    /**
     * Data of a person in an activity.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return array
     */
    private static function collect(activity $activity, int $userid): array {
        global $DB;
        $own = ['twostageid' => $activity->id(), 'userid' => $userid];
        $member = $DB->get_record('twostage_member', $own);
        $team = $member && $member->teamid ? $DB->get_record('twostage_team', ['id' => $member->teamid]) : null;
        $result = result_service::may_see($activity, $userid) ? $DB->get_record('twostage_result', $own) : null;
        $note = $DB->get_record('twostage_note', $own);
        $time = fn($value) => $value ? transform::datetime($value) : null;
        return array_filter([
            'person' => $member ? [
                'team' => $team ? $team->name : '',
                'present' => (int)$member->present,
                'admitted' => transform::yesno($member->admitted),
                'tookpart' => transform::yesno($member->tookpart),
                'excused' => transform::yesno($member->excused),
                'excusereason' => $member->excusereason,
                'timeseen' => $time($member->timeseen),
                'timejoined' => $time($member->timejoined),
            ] : null,
            'result' => $result ? [
                'individual' => $result->individual,
                'team' => $result->team,
                'result' => $result->result,
                'rule' => get_string('rule_' . $result->rule, 'mod_twostage'),
                'timecalculated' => $time($result->timecalculated),
                'timetold' => $time($result->timetold),
            ] : null,
            'note' => $note ? [
                'note' => $note->note,
                'shared' => transform::yesno($note->shared),
                'timemodified' => $time($note->timemodified),
            ] : null,
            'answers' => $team && display::for_person($activity, $team, $userid) ? self::answers($team, $userid) : null,
            'opinions' => array_values(array_map(fn($row) => [
                'question' => (int)$row->slot,
                'agrees' => transform::yesno($row->agrees),
                'differed' => transform::yesno($row->differed),
                'reason' => $row->reason,
                'timemodified' => $time($row->timemodified),
            ], self::opinions($activity, $userid))),
            'journal' => array_values(array_map(fn($row) => [
                'action' => $row->action,
                'info' => $row->info,
                'timecreated' => $time($row->timecreated),
            ], $DB->get_records('twostage_log', $own, 'id'))),
        ]);
    }

    /**
     * Shared answers of a team. Whether somebody else has typed is not said.
     *
     * @param stdClass $team Row of twostage_team.
     * @param int $userid Person.
     * @return array[]
     */
    private static function answers(stdClass $team, int $userid): array {
        global $DB;
        return array_values(array_map(fn($row) => [
            'question' => (int)$row->slot,
            'answer' => (string)$row->summary,
            'typedbyyou' => transform::yesno((int)$row->userid === $userid),
            'timemodified' => transform::datetime($row->timemodified),
        ], $DB->get_records('twostage_answer', ['teamid' => $team->id], 'id')));
    }

    /**
     * Opinions of a person in all teams of an activity.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return stdClass[]
     */
    private static function opinions(activity $activity, int $userid): array {
        global $DB;
        return $DB->get_records_sql(
            'SELECT o.*
               FROM {twostage_opinion} o
               JOIN {twostage_team} t ON t.id = o.teamid
              WHERE t.twostageid = ? AND o.userid = ?
           ORDER BY o.id',
            [$activity->id(), $userid]
        );
    }

    /**
     * Activity of a context.
     *
     * @param \context $context Context.
     * @return int Id in the table twostage, 0 for other contexts.
     */
    private static function instance(\context $context): int {
        $cm = $context instanceof \context_module ? get_coursemodule_from_id('twostage', $context->instanceid) : false;
        return $cm ? (int)$cm->instance : 0;
    }
}
