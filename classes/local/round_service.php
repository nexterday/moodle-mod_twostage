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
 * States and time of the team round.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use stdClass;

/**
 * Starts, pauses, extends and ends the round, for all teams or for one.
 *
 * The state of each team is what counts. The state of the round follows from it, so a teacher who may only see one group
 * can start that group while the others still wait. Time over is worked out from the clock whenever somebody asks; the
 * scheduled task only tidies up teams nobody asks for any more.
 */
final class round_service {
    /**
     * Starts teams that wait.
     *
     * @param activity $activity Activity.
     * @param stdClass[] $teams Rows of twostage_team the current person may change.
     * @return int Number of teams that have started.
     */
    public static function start(activity $activity, array $teams): int {
        global $DB;
        $started = 0;
        $seconds = (int)$activity->record->timelimit;
        // One moment for all of them, so that every team in the room has the same end on the clock.
        $begin = self::now();
        foreach ($teams as $team) {
            $started += locks::team((int)$team->id, function () use ($activity, $team, $seconds, $begin, $DB) {
                $fresh = $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
                if ($fresh->state !== team_state::FORMED) {
                    return 0;
                }
                answer_service::touch($fresh, true, [
                    'state' => team_state::RUNNING,
                    'timestart' => $begin,
                    'timeend' => $begin + $seconds,
                ]);
                // Groups of the course may change later. Who was in the room at the start is fixed here.
                $DB->set_field('twostage_member', 'tookpart', 1, ['teamid' => $fresh->id, 'present' => 1]);
                return 1;
            });
        }
        if ($started) {
            self::note($activity, $teams, 'started', \mod_twostage\event\round_started::class);
        }
        return $started;
    }

    /**
     * Stops the clock of teams.
     *
     * @param activity $activity Activity.
     * @param stdClass[] $teams Rows of twostage_team.
     * @return int Number of teams that are paused now.
     */
    public static function pause(activity $activity, array $teams): int {
        $done = self::each($teams, [team_state::RUNNING], function (stdClass $team) {
            if (self::now() > (int)$team->timeend) {
                return false;
            }
            answer_service::touch($team, true, ['state' => team_state::PAUSED, 'timepaused' => self::now()]);
            return true;
        });
        if ($done) {
            self::note($activity, $teams, 'paused', \mod_twostage\event\round_paused::class);
        }
        return $done;
    }

    /**
     * Lets the clock of teams go on. The time of the pause is given back.
     *
     * @param activity $activity Activity.
     * @param stdClass[] $teams Rows of twostage_team.
     * @return int Number of teams that go on.
     */
    public static function resume(activity $activity, array $teams): int {
        $done = self::each($teams, [team_state::PAUSED], function (stdClass $team) {
            answer_service::touch($team, true, [
                'state' => team_state::RUNNING,
                'timeend' => (int)$team->timeend + max(0, self::now() - (int)$team->timepaused),
                'timepaused' => 0,
                // Nobody could type during the pause, so nobody has lost the keyboard either.
                'leaseuntil' => $team->writerid ? self::now() + answer_service::LEASE : 0,
            ]);
            return true;
        });
        if ($done) {
            self::note($activity, $teams, 'resumed', null);
        }
        return $done;
    }

    /**
     * Gives teams more time.
     *
     * @param activity $activity Activity.
     * @param stdClass[] $teams Rows of twostage_team.
     * @param int $minutes Minutes, 1 to 120.
     * @return int Number of teams that have more time.
     */
    public static function extend(activity $activity, array $teams, int $minutes): int {
        $minutes = max(1, min(120, $minutes));
        $done = self::each($teams, team_state::ACTIVE, function (stdClass $team) use ($minutes) {
            // Time that is over counts from now, else five minutes given too late would be over at once.
            $from = $team->state === team_state::PAUSED ? (int)$team->timeend : max(self::now(), (int)$team->timeend);
            answer_service::touch($team, true, ['timeend' => $from + $minutes * MINSECS]);
            return true;
        });
        if ($done) {
            self::note($activity, $teams, 'extended', null, (string)$minutes);
        }
        return $done;
    }

    /**
     * Ends the round of teams now, with what they have saved.
     *
     * @param activity $activity Activity.
     * @param stdClass[] $teams Rows of twostage_team.
     * @return int Number of teams that were still working.
     */
    public static function end(activity $activity, array $teams): int {
        global $USER;
        $done = self::each($teams, team_state::ACTIVE, function (stdClass $team) use ($activity, $USER) {
            answer_service::finish($activity, $team, (int)$USER->id);
            return true;
        });
        if ($done) {
            self::note($activity, $teams, 'ended', \mod_twostage\event\round_ended::class);
        }
        return $done;
    }

    /**
     * Hands in for a team whose time is over, and returns its present row.
     *
     * Every request of a team passes here first. The last seconds are left to saves that are still on their way.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team.
     * @return stdClass
     */
    public static function settle(activity $activity, stdClass $team): stdClass {
        global $DB;
        if ($team->state !== team_state::RUNNING || self::now() <= (int)$team->timeend + answer_service::GRACE) {
            return $team;
        }
        $fresh = locks::team((int)$team->id, function () use ($activity, $team, $DB) {
            $fresh = $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
            $over = self::now() > (int)$fresh->timeend + answer_service::GRACE;
            if ($fresh->state === team_state::RUNNING && $over) {
                answer_service::finish($activity, $fresh, 0);
            }
            return $fresh;
        });
        self::sync($activity);
        return $fresh;
    }

    /**
     * Makes sure that a team has its answer sheet.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team.
     * @return stdClass Present row.
     */
    public static function prepare(activity $activity, stdClass $team): stdClass {
        global $DB;
        if ($team->qubaid) {
            return $team;
        }
        return locks::team((int)$team->id, function () use ($activity, $team, $DB) {
            $fresh = $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
            sheet::create($activity, $fresh);
            return $fresh;
        });
    }

    /**
     * Brings the state of the round in line with its teams.
     *
     * @param activity $activity Activity, gets the new state.
     */
    public static function sync(activity $activity): void {
        $ended = locks::round($activity->id(), function () use ($activity) {
            global $DB;
            $states = $DB->get_records_sql_menu(
                'SELECT state, COUNT(1) FROM {twostage_team} WHERE twostageid = ? AND rehearsal = 0 GROUP BY state',
                [$activity->id()]
            );
            $activity->refresh();
            $state = match (true) {
                (int)$activity->record->timereleased > 0 => activity::RELEASED,
                !$states => activity::SETUP,
                isset($states[team_state::RUNNING]) => activity::RUNNING,
                isset($states[team_state::PAUSED]) => activity::PAUSED,
                isset($states[team_state::FORMED]) => activity::WAITING,
                default => activity::ENDED,
            };
            if ($state !== $activity->record->state) {
                $activity->record->state = $state;
                $DB->update_record('twostage', (object)['id' => $activity->id(), 'state' => $state]);
                return $state === activity::ENDED;
            }
            return false;
        });
        if ($ended) {
            // Everybody is done. Results can be worked out, and shown if that was planned.
            result_service::calculate($activity);
            result_service::settle($activity);
        }
    }

    /**
     * Runs a change for each team that is in one of some states.
     *
     * @param stdClass[] $teams Rows of twostage_team.
     * @param string[] $states States in which the change makes sense.
     * @param callable $change Gets the present row, returns whether it has changed something.
     * @return int Number of changed teams.
     */
    private static function each(array $teams, array $states, callable $change): int {
        global $DB;
        $done = 0;
        foreach ($teams as $team) {
            $done += locks::team((int)$team->id, function () use ($team, $states, $change, $DB) {
                $fresh = $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
                return in_array($fresh->state, $states, true) && $change($fresh) ? 1 : 0;
            });
        }
        return $done;
    }

    /**
     * Records a change of the round and tells the rest of Moodle.
     *
     * @param activity $activity Activity.
     * @param stdClass[] $teams Teams that were meant.
     * @param string $action End of the language key journal_<action>.
     * @param string|null $event Class of the event, null for none.
     * @param string $info Detail for the journal.
     */
    private static function note(activity $activity, array $teams, string $action, ?string $event, string $info = ''): void {
        if (reset($teams)->rehearsal) {
            return;
        }
        $teamid = count($teams) === 1 ? (int)reset($teams)->id : 0;
        journal::add($activity->id(), $teamid, $action, $info);
        self::sync($activity);
        if ($event) {
            $event::fire($activity, count($teams));
        }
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
