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
 * What the page of a team has to know, as small as possible.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use mod_twostage\output\person;
use stdClass;

/**
 * State of a team for the browsers of its members.
 *
 * With nothing new, a request reads the team and the rights of the person and no question at all.
 */
final class team_news {
    /**
     * Everything that can change while a team is answering.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Fresh row of twostage_team.
     * @param int $userid Person who asks.
     * @param string $window Window of the person.
     * @param int $known Revision of the team the page shows already, -1 for everything.
     * @param int $since Time of the last reply. Only answers changed since then are sent.
     * @return array
     */
    public static function get(
        activity $activity,
        stdClass $team,
        int $userid,
        string $window,
        int $known = -1,
        int $since = 0
    ): array {
        $now = self::now();
        $changed = (int)$team->revision !== $known;
        $writer = (int)$team->writerid;
        return [
            'revision' => (int)$team->revision,
            'state' => $team->state,
            'open' => answer_service::is_open($team),
            'timeend' => (int)$team->timeend,
            'timepaused' => (int)$team->timepaused,
            'now' => $now,
            'writerid' => $writer,
            // Another window of the same person holds the keyboard as well. Only one of them may type.
            'mine' => $writer === $userid && ($team->writerwindow === $window || $team->writerwindow === ''),
            'free' => !$writer || (int)$team->leaseuntil < $now,
            'askedby' => (int)$team->askedby,
            'changed' => $changed,
            'members' => $changed ? self::members($activity, $team) : [],
            // Two seconds more, so that nothing falls between two requests.
            'answers' => $changed ? self::answers($team, $known < 0 ? 0 : max(0, $since - 2)) : [],
            'opinions' => $changed ? self::opinions($team) : [],
        ];
    }

    /**
     * People of the team.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Team.
     * @return array[]
     */
    private static function members(activity $activity, stdClass $team): array {
        $userids = team_service::members($team);
        return array_values(array_map(
            fn($user) => person::export($user, $activity->context),
            person::load($userids)
        ));
    }

    /**
     * Answers changed since a moment.
     *
     * @param stdClass $team Team.
     * @param int $since Time.
     * @return array[]
     */
    private static function answers(stdClass $team, int $since): array {
        global $DB;
        $fields = 'id, slot, revision, userid, status, summary, fields, timemodified';
        $rows = $DB->get_records_select(
            'twostage_answer',
            'teamid = ? AND timemodified >= ?',
            [$team->id, $since],
            'id',
            $fields
        );
        return array_values(array_map(fn($row) => [
            'slot' => (int)$row->slot,
            'revision' => (int)$row->revision,
            'userid' => (int)$row->userid,
            'status' => $row->status,
            'summary' => (string)$row->summary,
            'fields' => (string)$row->fields,
            'time' => (int)$row->timemodified,
        ], $rows));
    }

    /**
     * What members think about the present answers. Opinions about older answers no longer count.
     *
     * @param stdClass $team Team.
     * @return array[]
     */
    private static function opinions(stdClass $team): array {
        global $DB;
        $rows = $DB->get_records_sql(
            'SELECT o.id, o.userid, o.slot, o.agrees, o.reason
               FROM {twostage_opinion} o
               JOIN {twostage_answer} a ON a.teamid = o.teamid AND a.slot = o.slot AND a.revision = o.answerrevision
              WHERE o.teamid = ?
           ORDER BY o.id',
            [$team->id]
        );
        return array_values(array_map(fn($row) => [
            'userid' => (int)$row->userid,
            'slot' => (int)$row->slot,
            'agrees' => (bool)$row->agrees,
            'reason' => (string)$row->reason,
        ], $rows));
    }

    /**
     * Time of the server.
     *
     * @return int
     */
    private static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }
}
