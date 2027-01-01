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
 * Short record of what happened in a round.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * Writes the rows staff look at when they want to know when something happened. Never answers or marks.
 */
final class journal {
    /**
     * Adds a row.
     *
     * @param int $twostageid Activity.
     * @param int $teamid Team, 0 for the whole round.
     * @param string $action What happened, end of the language key journal_<action>.
     * @param string $info Short detail without answers or marks.
     * @param int|null $userid Who did it, 0 for the server, null for the current user.
     */
    public static function add(int $twostageid, int $teamid, string $action, string $info = '', ?int $userid = null): void {
        global $DB, $USER;
        $DB->insert_record('twostage_log', (object)[
            'twostageid' => $twostageid,
            'teamid' => $teamid,
            'userid' => $userid ?? (int)$USER->id,
            'action' => $action,
            'info' => \core_text::substr($info, 0, 100),
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]);
    }
}
