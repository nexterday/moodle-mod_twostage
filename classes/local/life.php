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
 * Removes what people have left behind, all of it or that of one person.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * Used by the deletion of an activity, the reset of a course and requests for privacy.
 */
final class life {
    /** @var string[] Tables with a row per activity and person, or about the course of the round. */
    private const TABLES = ['team', 'member', 'result', 'note', 'log'];

    /**
     * Removes teams, answers, results, notes and the journal. Settings and chosen questions stay.
     *
     * @param int $twostageid Activity.
     */
    public static function clear(int $twostageid): void {
        global $DB;
        sheet::delete_all($twostageid);
        foreach (self::TABLES as $table) {
            $DB->delete_records('twostage_' . $table, ['twostageid' => $twostageid]);
        }
        $DB->update_record('twostage', (object)[
            'id' => $twostageid, 'state' => activity::SETUP, 'timereleased' => 0, 'releasedby' => 0,
        ]);
    }

    /**
     * Removes people. What a team has answered together stays, without their names.
     *
     * @param int $twostageid Activity.
     * @param int[] $userids People.
     */
    public static function forget(int $twostageid, array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'user');
        $params['twostageid'] = $twostageid;
        foreach (['member', 'result', 'note'] as $table) {
            $DB->delete_records_select('twostage_' . $table, "twostageid = :twostageid AND userid $in", $params);
        }
        array_map(
            fn($userid) => rehearsal::discard(activity::from_id($twostageid), (int)$userid),
            $DB->get_fieldset_select(
                'twostage_team',
                'DISTINCT ownerid',
                "twostageid = :twostageid AND rehearsal = 1 AND ownerid $in",
                $params
            )
        );
        $teams = 'SELECT t.id FROM {twostage_team} t WHERE t.twostageid = :twostageid';
        $DB->delete_records_select('twostage_opinion', "userid $in AND teamid IN ($teams)", $params);
        $DB->set_field_select('twostage_answer', 'userid', 0, "userid $in AND teamid IN ($teams)", $params);
        $DB->set_field_select('twostage_log', 'userid', 0, "userid $in AND twostageid = :twostageid", $params);
        $DB->set_field_select('twostage', 'releasedby', 0, "releasedby $in AND id = :twostageid", $params);
        foreach (['writerid', 'askedby', 'handedinby'] as $field) {
            $DB->set_field_select('twostage_team', $field, 0, "$field $in AND twostageid = :twostageid", $params);
        }
        // Who typed or marked is also noted in each step of the question engine.
        $DB->set_field_select(
            'question_attempt_steps',
            'userid',
            0,
            "userid $in AND questionattemptid IN (
                SELECT qa.id
                  FROM {question_attempts} qa
                  JOIN {twostage_team} t ON t.qubaid = qa.questionusageid
                 WHERE t.twostageid = :twostageid)",
            $params
        );
    }
}
