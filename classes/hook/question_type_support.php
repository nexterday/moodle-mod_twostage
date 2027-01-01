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
 * Lets question types say that they work with teams.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\hook;

/**
 * Asked when the plugin builds the list of question types that teams can answer.
 *
 * A question type is fit for teams if its answer is complete in the form fields of the question: no uploads, no own
 * requests to the server, and a summary of the answer that makes sense to somebody who reads it as text.
 */
#[\core\attribute\label('Question types can declare that they work with a shared answer sheet.')]
#[\core\attribute\tags('mod_twostage', 'question')]
final class question_type_support {
    /**
     * Creates the hook.
     *
     * @param string[] $types Names of the types known to work, without the prefix qtype_.
     */
    public function __construct(
        /** @var string[] Names of question types. */
        private array $types
    ) {
    }

    /**
     * Declares a question type as fit for teams.
     *
     * @param string $qtype Name without the prefix qtype_.
     */
    public function add(string $qtype): void {
        $this->types[] = $qtype;
    }

    /**
     * All question types that teams can answer.
     *
     * @return string[]
     */
    public function types(): array {
        return array_values(array_unique($this->types));
    }
}
