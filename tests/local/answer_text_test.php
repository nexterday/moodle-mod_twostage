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
 * Tests for readable answers.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * Summaries as Moodle writes them, and what people read.
 *
 * @covers \mod_twostage\local\answer_text
 */
#[\PHPUnit\Framework\Attributes\CoversClass(answer_text::class)]
final class answer_text_test extends \advanced_testcase {
    /**
     * Type, summary, expected text.
     *
     * @return array
     */
    public static function summaries(): array {
        return [
            'Gaps' => ['gapselect', '{grows} {smaller}', 'grows, smaller'],
            'Pairs' => ['match', "Pressure\n-> Pascal; Power\n-> Watt", "Pressure \u{2192} Pascal\nPower \u{2192} Watt"],
            'Picture' => [
                'ddimageortext', 'Drop zone 1 -> {1. battery} Drop zone 2 -> {2. lamp}',
                "Drop zone 1 \u{2192} battery\nDrop zone 2 \u{2192} lamp",
            ],
            'Order' => ['ordering', 'The com...; Machine...', "1. The compiler reads the text\n2. Machine code is written"],
            'Order that is not clear' => ['ordering', 'The...; Machine...', 'The...; Machine...'],
            'Text with the same signs' => ['essay', 'a -> b; {c} p<0.05', 'a -> b; {c} p<0.05'],
            'Nothing' => ['match', ' ', ''],
        ];
    }

    /**
     * The text is readable and does not change when it is tidied again.
     *
     * @dataProvider summaries
     * @param string $type Question type.
     * @param string $summary Summary.
     * @param string $expected Text.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('summaries')]
    public function test_tidy(string $type, string $summary, string $expected): void {
        \question_bank::load_question_definition_classes($type);
        $class = "qtype_{$type}_question";
        $question = new $class();
        $question->qtype = \question_bank::get_qtype($type);
        if ($type === 'ordering') {
            $question->answers = array_map(fn($text) => (object)['answer' => $text], [
                '<p>The compiler reads the text</p>', 'The linker adds the libraries', 'Machine code is written',
            ]);
        }
        $once = answer_text::tidy($question, $summary);
        $this->assertSame($expected, $once);
        $this->assertSame($expected, answer_text::tidy($question, $once));
    }

    /**
     * Gaps in a text become blanks.
     */
    public function test_blanks(): void {
        $this->assertSame('a <span class="twostage-blank">12</span> b', answer_text::blanks('a [[12]] b'));
    }
}
