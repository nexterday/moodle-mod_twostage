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
 * Figures per question for staff.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_twostage\local\activity;
use mod_twostage\local\figures;
use mod_twostage\local\source_quiz;

/**
 * What to talk about in the next lecture: questions that even the teams got wrong come first.
 */
final class question_figures implements renderable, templatable {
    /** @var figures Figures. */
    private figures $figures;

    /**
     * Counts.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group, 0 for all visible ones.
     */
    public function __construct(
        /** @var activity Activity. */
        private readonly activity $activity,
        int $groupid,
    ) {
        $this->figures = new figures($activity, $groupid);
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        if ($this->figures->people < figures::MINIMUM) {
            return ['few' => true, 'minimum' => figures::MINIMUM, 'people' => $this->figures->people, 'questions' => []];
        }
        $places = source_quiz::of($this->activity)?->places() ?? [];
        $list = $this->figures->questions();
        $names = person::load(array_filter(array_merge(...array_map(fn($row) => array_column($row->reasons, 'userid'), $list))));
        $questions = [];
        foreach ($list as $row) {
            $alone = $row->alone ? (int)round(100 * $row->aloneright / $row->alone) : null;
            $teams = $row->teams ? (int)round(100 * $row->teamsright / $row->teams) : null;
            $questions[] = [
                'number' => $places[$row->slot]->number ?? $row->slot,
                'name' => $places[$row->slot]->name ?? '',
                'hasalone' => $alone !== null,
                'alone' => $alone,
                'hasteams' => $teams !== null,
                'teams' => $teams,
                'talk' => $teams !== null && $teams < 50,
                'better' => $row->better,
                'worse' => $row->worse,
                'differed' => $row->differed,
                'reasons' => array_map(fn($item) => [
                    'reason' => $item['reason'],
                    'name' => isset($names[$item['userid']])
                        ? person::export($names[$item['userid']], $this->activity->context)['name']
                        : '',
                ], $row->reasons),
            ];
        }
        return ['few' => false, 'people' => $this->figures->people, 'questions' => $questions];
    }
}
