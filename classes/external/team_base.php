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
 * What the services of the team page have in common.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\external;

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\round_service;
use mod_twostage\local\team_news;
use stdClass;

/**
 * Opens a team for a member, and describes the reply with the news.
 */
abstract class team_base extends base {
    /**
     * Opens a team for the current person, who must be a member with a finished individual part.
     *
     * @param int $cmid Course module.
     * @param int $teamid Team.
     * @return array Activity and row of twostage_team.
     */
    protected static function team(int $cmid, int $teamid): array {
        global $USER;
        $activity = activity::from_cmid($cmid);
        self::validate_context($activity->context);
        $team = access::require_team_member($activity, $teamid, (int)$USER->id);
        return [$activity, round_service::settle($activity, $team)];
    }

    /**
     * Parameters every service of the team page has.
     *
     * @return external_value[]
     */
    protected static function team_parameters(): array {
        return [
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'teamid' => new external_value(PARAM_INT, 'Team'),
            'window' => new external_value(PARAM_ALPHANUMEXT, 'Window of the browser'),
        ];
    }

    /**
     * News for the current person, read again after a change.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team.
     * @param string $window Window.
     * @param int $known Revision the page shows.
     * @param int $since Time of the last reply.
     * @return array
     */
    protected static function news(activity $activity, stdClass $team, string $window, int $known, int $since): array {
        global $DB, $USER;
        $fresh = $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
        return team_news::get($activity, $fresh, (int)$USER->id, $window, $known, $since);
    }

    /**
     * Description of the news.
     *
     * @return external_single_structure
     */
    protected static function news_returns(): external_single_structure {
        return new external_single_structure([
            'revision' => new external_value(PARAM_INT, 'Revision of the team'),
            'state' => new external_value(PARAM_ALPHA, 'State of the team'),
            'open' => new external_value(PARAM_BOOL, 'Whether answers can be saved'),
            'timeend' => new external_value(PARAM_INT, 'End of the round'),
            'timepaused' => new external_value(PARAM_INT, 'Begin of the pause or 0'),
            'now' => new external_value(PARAM_INT, 'Time of the server'),
            'writerid' => new external_value(PARAM_INT, 'Who types'),
            'mine' => new external_value(PARAM_BOOL, 'Whether this window may type'),
            'free' => new external_value(PARAM_BOOL, 'Whether anybody may take the keyboard'),
            'askedby' => new external_value(PARAM_INT, 'Who would like to type'),
            'changed' => new external_value(PARAM_BOOL, 'Whether the lists are filled'),
            'members' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Person'),
                'name' => new external_value(PARAM_RAW, 'Name, to be shown as text'),
                'initials' => new external_value(PARAM_RAW, 'Initials, to be shown as text'),
            ])),
            'answers' => new external_multiple_structure(new external_single_structure([
                'slot' => new external_value(PARAM_INT, 'Place in the quiz'),
                'revision' => new external_value(PARAM_INT, 'Revision of the answer'),
                'userid' => new external_value(PARAM_INT, 'Who saved it'),
                'status' => new external_value(PARAM_ALPHA, 'How complete it is'),
                'summary' => new external_value(PARAM_RAW, 'Answer, to be shown as text'),
                'fields' => new external_value(PARAM_RAW, 'Fields of the form as JSON'),
                'time' => new external_value(PARAM_INT, 'When it was saved'),
            ])),
            'opinions' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'Person'),
                'slot' => new external_value(PARAM_INT, 'Place in the quiz'),
                'agrees' => new external_value(PARAM_BOOL, 'Whether the person agrees'),
                'reason' => new external_value(PARAM_RAW, 'Reason, to be shown as text'),
            ])),
        ]);
    }

    /**
     * Description of a reply with a status and the news.
     *
     * @return external_single_structure
     */
    protected static function status_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'What happened'),
            'news' => self::news_returns(),
        ]);
    }
}
