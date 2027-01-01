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
 * Locks of teams and rounds.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * Runs code while nobody else changes the same team or round.
 *
 * The transaction begins after the lock was taken and ends before it is given back. The other way round, the next
 * holder would not see the new rows yet.
 */
final class locks {
    /** @var int Seconds to wait for a lock before the browser is told to try again. */
    private const WAIT = 8;

    /**
     * Runs a function under a lock and inside of a transaction.
     *
     * @param string $key Name of what is locked, for example team_12.
     * @param callable $work Function to run.
     * @return mixed What the function returns.
     */
    public static function run(string $key, callable $work): mixed {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('mod_twostage')->get_lock($key, self::WAIT);
        if (!$lock) {
            throw new refusal('busy');
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            try {
                $result = $work();
                $transaction->allow_commit();
                return $result;
            } catch (\Throwable $e) {
                if (!$transaction->is_disposed()) {
                    $transaction->rollback($e);
                }
                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Runs a function while nobody else changes this team.
     *
     * @param int $teamid Team.
     * @param callable $work Function to run.
     * @return mixed What the function returns.
     */
    public static function team(int $teamid, callable $work): mixed {
        return self::run('team_' . $teamid, $work);
    }

    /**
     * Runs a function while nobody else changes the teams or the state of this round.
     *
     * @param int $twostageid Activity.
     * @param callable $work Function to run.
     * @return mixed What the function returns.
     */
    public static function round(int $twostageid, callable $work): mixed {
        return self::run('round_' . $twostageid, $work);
    }
}
