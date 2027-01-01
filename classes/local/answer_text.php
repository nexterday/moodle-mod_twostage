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
 * Makes the short texts of answers readable for people.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use question_definition;

/**
 * Moodle writes the summary of an answer for reports: "{grows} {smaller}", "Pressure -> Pascal; ...", "The com...".
 * Students read it beside their own answer, so it is put into plain words here. Applying it twice changes nothing.
 */
final class answer_text {
    /**
     * Summary of an answer in a readable form.
     *
     * @param question_definition $question Question.
     * @param string $summary Summary from the question engine.
     * @return string Plain text.
     */
    public static function tidy(question_definition $question, string $summary): string {
        $summary = trim($summary);
        if ($summary === '') {
            return '';
        }
        return match ($question->get_type_name()) {
            'match' => self::pairs($summary),
            'gapselect', 'ddwtos' => self::list(self::without_braces($summary)),
            'ddimageortext', 'ddmarker' => self::pairs(self::without_braces($summary)),
            'ordering' => self::ordering($question, $summary),
            default => $summary,
        };
    }

    /**
     * Shows gaps in the text of a question as numbered blanks.
     *
     * @param string $html Formatted text of the question.
     * @return string
     */
    public static function blanks(string $html): string {
        return preg_replace('/\[\[(\d+)\]\]/', '<span class="twostage-blank">$1</span>', $html) ?? $html;
    }

    /**
     * Takes the braces around chosen words away and separates the words.
     *
     * @param string $text Text.
     * @return string
     */
    private static function without_braces(string $text): string {
        $text = preg_replace('/\{(?:\d+\. )?([^{}]*)\}\s*/u', '$1; ', $text) ?? $text;
        return rtrim($text, '; ');
    }

    /**
     * Separates words by commas.
     *
     * @param string $text Words with semicolons between them.
     * @return string
     */
    private static function list(string $text): string {
        return implode(', ', array_map('trim', explode(';', $text)));
    }

    /**
     * One pair on each line.
     *
     * @param string $text Pairs with "->" between the parts and semicolons between the pairs.
     * @return string
     */
    private static function pairs(string $text): string {
        $text = preg_replace('/\s*->\s*/u', " \u{2192} ", $text) ?? $text;
        return preg_replace('/;\s+/u', "\n", $text) ?? $text;
    }

    /**
     * Full text of the items of an order. Moodle cuts them after a few letters.
     *
     * @param question_definition $question Question with its answers.
     * @param string $text Beginnings of the items with semicolons between them.
     * @return string One item on each line, or the text as it is if an item cannot be told for sure.
     */
    private static function ordering(question_definition $question, string $text): string {
        $items = array_map(
            fn($answer) => trim(html_to_text($answer->answer, 0, false)),
            array_values($question->answers ?? [])
        );
        $lines = [];
        foreach (explode('; ', $text) as $part) {
            $start = preg_replace('/(\.{3}|\x{2026})$/u', '', trim($part));
            $found = array_filter($items, fn($item) => str_starts_with($item, $start));
            if ($start === '' || count($found) !== 1) {
                return $text;
            }
            $lines[] = (count($lines) + 1) . '. ' . reset($found);
        }
        return implode("\n", $lines);
    }
}
