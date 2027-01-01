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
 * The three ways to run a team round.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * A preset decides how questions behave in the team round and proposes what counts.
 *
 * Teachers choose a situation and not a list of technical settings. The behaviour itself comes from Moodle.
 */
final class preset {
    /** @var string Feedback after each answer, no marks. */
    public const TALK = 'talk';

    /** @var string Several tries, each wrong one costs a part of the mark. */
    public const SCRATCH = 'scratch';

    /** @var string One answer, results later. */
    public const EXAM = 'exam';

    /**
     * All presets with their question behaviour and what they propose for the marks.
     *
     * @return array By name: behaviour, scoring.
     */
    public static function all(): array {
        return [
            self::TALK => ['behaviour' => 'immediatefeedback', 'scoring' => activity::SCORING_NONE],
            self::SCRATCH => ['behaviour' => 'adaptive', 'scoring' => activity::SCORING_TEAM],
            self::EXAM => ['behaviour' => 'deferredfeedback', 'scoring' => activity::SCORING_COMBINED],
        ];
    }

    /**
     * Question behaviour of a preset.
     *
     * @param string $name Preset.
     * @return string Name of the behaviour, the strictest one for an unknown preset.
     */
    public static function behaviour(string $name): string {
        return self::all()[$name]['behaviour'] ?? 'deferredfeedback';
    }
}
