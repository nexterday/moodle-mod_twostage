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
 * One result of the checks before a round.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * What a check has found, with a place where it can be changed.
 */
final class finding {
    /** @var string Nothing to do. */
    public const GOOD = 'good';

    /** @var string Works, but somebody should have a look. */
    public const LOOK = 'look';

    /** @var string The round cannot start like this. */
    public const STOP = 'stop';

    /**
     * Creates a finding.
     *
     * @param string $code End of the language keys check_<code> and check_<code>_text.
     * @param string $level One of the constants.
     * @param mixed $a Value for the texts.
     * @param \moodle_url|null $fix Page where it can be changed, if the current person may go there.
     */
    public function __construct(
        /** @var string End of the language keys. */
        public readonly string $code,
        /** @var string Level. */
        public readonly string $level,
        /** @var mixed Value for the texts. */
        public readonly mixed $a = null,
        /** @var \moodle_url|null Page to change it. */
        public readonly ?\moodle_url $fix = null,
    ) {
    }

    /**
     * Data for the template.
     *
     * @return array
     */
    public function export(): array {
        return [
            'code' => $this->code,
            'level' => $this->level,
            'levelname' => get_string('level_' . $this->level, 'mod_twostage'),
            'title' => get_string('check_' . $this->code, 'mod_twostage', $this->a),
            'text' => get_string('check_' . $this->code . '_text', 'mod_twostage', $this->a),
            'fix' => $this->fix?->out(false),
        ];
    }

    /**
     * The worst level of some findings.
     *
     * @param self[] $findings Findings.
     * @return string
     */
    public static function worst(array $findings): string {
        $levels = array_column($findings, 'level');
        return match (true) {
            in_array(self::STOP, $levels, true) => self::STOP,
            in_array(self::LOOK, $levels, true) => self::LOOK,
            default => self::GOOD,
        };
    }
}
