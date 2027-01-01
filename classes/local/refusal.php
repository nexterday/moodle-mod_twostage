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
 * A request that was understood and refused.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * Refusal with a code the browser can act on. The text comes from the language file (refuse_<code>).
 */
final class refusal extends \moodle_exception {
    /**
     * Creates a refusal.
     *
     * @param string $code End of the language key refuse_<code>.
     * @param mixed $a Value for the text.
     */
    public function __construct(string $code, mixed $a = null) {
        parent::__construct('refuse_' . $code, 'mod_twostage', '', $a);
    }
}
