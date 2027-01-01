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
 * States of a team.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * A team goes through these states in this order; only running and paused can alternate.
 */
final class team_state {
    /** @var string The team exists and waits. */
    public const FORMED = 'formed';

    /** @var string The clock runs. */
    public const RUNNING = 'running';

    /** @var string The clock stands still. */
    public const PAUSED = 'paused';

    /** @var string Handed in, an open answer waits for its mark. */
    public const HANDEDIN = 'handedin';

    /** @var string Handed in and marked. */
    public const MARKED = 'marked';

    /** @var string[] The team has handed in. */
    public const DONE = [self::HANDEDIN, self::MARKED];

    /** @var string[] The team has started and not handed in. */
    public const ACTIVE = [self::RUNNING, self::PAUSED];
}
