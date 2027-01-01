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
 * Asks whether all answers of an individual attempt have arrived.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\hook;

/**
 * Asked before a team round starts.
 *
 * A plugin that delivers answers later than Moodle expects, for example after a lost connection, adds the people whose
 * answers are still on their way. Nobody listening means that everybody is ready.
 */
#[\core\attribute\label('Individual answers may still be on their way before a team round starts.')]
#[\core\attribute\tags('mod_twostage', 'mod_quiz')]
final class individual_part_ready {
    /** @var int[] People whose answers are not complete yet. */
    private array $late = [];

    /**
     * Creates the hook.
     *
     * @param int $quizid Quiz of the individual part.
     * @param int[] $userids People who are about to start.
     */
    public function __construct(
        /** @var int Quiz of the individual part. */
        public readonly int $quizid,
        /** @var int[] People who are about to start. */
        public readonly array $userids
    ) {
    }

    /**
     * Says that answers of a person are still on their way.
     *
     * @param int $userid Person.
     */
    public function not_ready(int $userid): void {
        if (in_array($userid, $this->userids)) {
            $this->late[$userid] = $userid;
        }
    }

    /**
     * People who are not ready.
     *
     * @return int[]
     */
    public function late(): array {
        return array_values($this->late);
    }
}
