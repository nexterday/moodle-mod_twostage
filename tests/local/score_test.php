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
 * Tests for the formulas.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * The examples of the guide for teachers, calculated.
 *
 * @covers \mod_twostage\local\score
 */
#[\PHPUnit\Framework\Attributes\CoversClass(score::class)]
final class score_test extends \basic_testcase {
    /**
     * Cases: alone, team, took part, scoring, weight, never worse, result, rule.
     *
     * @return array
     */
    public static function cases(): array {
        $combined = activity::SCORING_COMBINED;
        return [
            'The team helps' => [70.0, 90.0, true, $combined, 85, true, 73.0, 'combined'],
            'The team would pull down' => [95.0, 90.0, true, $combined, 85, true, 95.0, 'neverworse'],
            'The team pulls down where that is allowed' => [95.0, 90.0, true, $combined, 85, false, 94.25, 'combined'],
            'Nothing right alone' => [0.0, 80.0, true, $combined, 85, true, 12.0, 'combined'],
            'Took no part' => [60.0, null, false, $combined, 85, true, 60.0, 'alone'],
            'Took no part, team counts alone' => [60.0, null, false, activity::SCORING_TEAM, 85, true, 60.0, 'alone'],
            'No individual attempt, admitted by staff' => [null, 80.0, true, $combined, 85, true, 12.0, 'combined'],
            'Team counts alone' => [70.0, 90.0, true, activity::SCORING_TEAM, 85, true, 90.0, 'team'],
            'Team is not marked yet' => [70.0, null, true, activity::SCORING_TEAM, 85, true, null, 'waiting'],
            'No marks' => [70.0, 90.0, true, activity::SCORING_NONE, 85, true, null, 'none'],
            'Weight of an edited backup' => [70.0, 90.0, true, $combined, 400, false, 70.0, 'combined'],
            'Nothing at all' => [null, null, false, $combined, 85, true, null, 'alone'],
        ];
    }

    /**
     * Each case gives the expected result and names the rule.
     *
     * @dataProvider cases
     * @param float|null $alone Result alone.
     * @param float|null $team Result of the team.
     * @param bool $tookpart Whether the person was there.
     * @param int $scoring What counts.
     * @param int $weight Share of the individual part.
     * @param bool $neverworse Whether the team can only help.
     * @param float|null $expected Result.
     * @param string $rule Rule.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('cases')]
    public function test_combine(
        ?float $alone,
        ?float $team,
        bool $tookpart,
        int $scoring,
        int $weight,
        bool $neverworse,
        ?float $expected,
        string $rule
    ): void {
        [$result, $used] = score::combine($alone, $team, $tookpart, $scoring, $weight, $neverworse);
        $this->assertSame($rule, $used);
        if ($expected === null) {
            $this->assertNull($result);
        } else {
            $this->assertEqualsWithDelta($expected, $result, 0.000001);
        }
    }
}
