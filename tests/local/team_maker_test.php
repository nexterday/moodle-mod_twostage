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
 * Tests for the arithmetic of forming teams.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * Sizes, mixing and codes.
 *
 * @covers \mod_twostage\local\team_maker
 */
#[\PHPUnit\Framework\Attributes\CoversClass(team_maker::class)]
final class team_maker_test extends \basic_testcase {
    /**
     * Nobody is alone, nobody is lost, and the sizes differ by one at most.
     */
    public function test_sizes(): void {
        foreach (range(2, 130) as $people) {
            foreach (range(2, 8) as $size) {
                $sizes = team_maker::sizes($people, $size);
                $this->assertSame($people, array_sum($sizes));
                $this->assertGreaterThanOrEqual(2, min($sizes), "$people people, teams of $size");
                $this->assertLessThanOrEqual(1, max($sizes) - min($sizes));
            }
        }
        $this->assertSame([4, 3], team_maker::sizes(7, 4));
        $this->assertSame([5], team_maker::sizes(5, 4));
        $this->assertSame([3], team_maker::sizes(3, 2));
        $this->assertSame([1], team_maker::sizes(1, 4));
        $this->assertSame([], team_maker::sizes(0, 4));
    }

    /**
     * Mixed teams are close to each other, with everybody exactly once.
     */
    public function test_mixed(): void {
        $percentages = array_combine(range(1, 24), range(4, 96, 4));
        $percentages[24] = null;
        $teams = team_maker::mixed($percentages, 4);
        $this->assertCount(6, $teams);
        $this->assertEqualsCanonicalizing(range(1, 24), array_merge(...$teams));
        $sums = array_map(fn($team) => array_sum(array_map(fn($id) => $percentages[$id] ?? 50, $team)), $teams);
        $this->assertLessThan(40, max($sums) - min($sums));
        $random = team_maker::random(range(1, 10), 4);
        $this->assertEqualsCanonicalizing(range(1, 10), array_merge(...$random));
        $this->assertCount(3, $random);
    }

    /**
     * Codes have four clear letters and are never used twice.
     */
    public function test_codes(): void {
        $codes = [];
        for ($i = 0; $i < 300; $i++) {
            $codes[] = team_maker::code($codes);
        }
        $this->assertCount(300, array_unique($codes));
        $this->assertSame(300, count(preg_grep('/^[B-DF-HJ-NP-TV-XZ]{4}$/', $codes)));
    }
}
