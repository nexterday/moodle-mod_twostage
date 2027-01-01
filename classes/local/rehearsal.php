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
 * A round for one teacher that leaves nothing behind.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use stdClass;

/**
 * A rehearsal is a team without people that belongs to the staff member who has made it.
 *
 * It uses the same sheet, the same page and the same clock as a real team, so what works here works on the day.
 */
final class rehearsal {
    /** @var int A forgotten rehearsal is deleted after this time. */
    public const KEEP = DAYSECS;

    /**
     * Rehearsal of a person.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return stdClass|null Row of twostage_team.
     */
    public static function of(activity $activity, int $userid): ?stdClass {
        global $DB;
        $team = $DB->get_record('twostage_team', [
            'twostageid' => $activity->id(), 'rehearsal' => 1, 'ownerid' => $userid,
        ], '*', IGNORE_MULTIPLE);
        return $team ? round_service::settle($activity, $team) : null;
    }

    /**
     * Begins a new one and throws the one before away.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return stdClass Row of twostage_team.
     */
    public static function begin(activity $activity, int $userid): stdClass {
        global $DB;
        self::discard($activity, $userid);
        $now = \core\di::get(\core\clock::class)->time();
        $id = $DB->insert_record('twostage_team', (object)[
            'twostageid' => $activity->id(),
            'rehearsal' => 1,
            'ownerid' => $userid,
            'name' => get_string('rehearsalteam', 'mod_twostage'),
            'place' => '',
            'code' => '',
            'origin' => 'hand',
            'state' => team_state::FORMED,
            'writerwindow' => '',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $team = $DB->get_record('twostage_team', ['id' => $id], '*', MUST_EXIST);
        try {
            round_service::prepare($activity, $team);
            round_service::start($activity, [$team]);
        } catch (\Throwable $e) {
            $DB->delete_records('twostage_team', ['id' => $id]);
            throw $e;
        }
        return $DB->get_record('twostage_team', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Deletes the rehearsals of a person with everything that was answered.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     */
    public static function discard(activity $activity, int $userid): void {
        global $DB;
        $conditions = ['twostageid' => $activity->id(), 'rehearsal' => 1, 'ownerid' => $userid];
        array_map([self::class, 'delete'], $DB->get_records('twostage_team', $conditions));
    }

    /**
     * Deletes rehearsals nobody has ended.
     */
    public static function tidy(): void {
        global $DB;
        $before = \core\di::get(\core\clock::class)->time() - self::KEEP;
        array_map(
            [self::class, 'delete'],
            $DB->get_records_select('twostage_team', 'rehearsal = 1 AND timecreated < ?', [$before], 'id', '*', 0, 100)
        );
    }

    /**
     * Deletes one.
     *
     * @param stdClass $team Row of twostage_team.
     */
    private static function delete(stdClass $team): void {
        locks::team((int)$team->id, function () use ($team) {
            global $DB;
            $fresh = $DB->get_record('twostage_team', ['id' => $team->id, 'rehearsal' => 1]);
            if ($fresh) {
                sheet::discard($fresh);
                $DB->delete_records('twostage_team', ['id' => $fresh->id]);
            }
        });
    }
}
