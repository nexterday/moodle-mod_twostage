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
 * What staff see before teams exist.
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
use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\finding;
use mod_twostage\local\setup_check;

/**
 * List of the checks with one clear answer on top: ready, or what is left to do.
 */
final class setup_panel implements renderable, templatable {
    /**
     * Keeps the activity.
     *
     * @param activity $activity Activity.
     */
    public function __construct(
        /** @var activity Activity. */
        private readonly activity $activity,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $findings = setup_check::activity($this->activity);
        $level = finding::worst($findings);
        // What needs a hand comes first, in the order of the checks.
        $order = [finding::STOP => 0, finding::LOOK => 1, finding::GOOD => 2];
        usort($findings, fn($a, $b) => $order[$a->level] <=> $order[$b->level]);
        $edit = has_capability('moodle/course:manageactivities', $this->activity->context);
        $cmid = $this->activity->cm->id;
        return [
            'level' => $level,
            'headline' => get_string('setup_' . $level, 'mod_twostage'),
            'findings' => array_map(fn($finding) => $finding->export(), $findings),
            'preset' => get_string('preset_' . $this->activity->record->preset, 'mod_twostage'),
            'minutes' => (int)round($this->activity->record->timelimit / MINSECS),
            'marks' => get_string('scoringshort_' . $this->activity->record->scoring, 'mod_twostage', (object)[
                'alone' => (int)$this->activity->record->weight,
                'team' => 100 - (int)$this->activity->record->weight,
            ]),
            'ended' => in_array($this->activity->record->state, [activity::ENDED, activity::RELEASED], true),
            'reporturl' => access::may($this->activity, 'viewreports')
                ? (new \moodle_url('/mod/twostage/report.php', ['id' => $cmid]))->out(false)
                : null,
            'rehearseurl' => (new \moodle_url('/mod/twostage/rehearse.php', ['id' => $cmid]))->out(false),
            'conducturl' => (new \moodle_url('/mod/twostage/conduct.php', ['id' => $cmid]))->out(false),
            'questionsurl' => $edit ? (new \moodle_url('/mod/twostage/questions.php', ['id' => $cmid]))->out(false) : null,
            'settingsurl' => $edit ? (new \moodle_url('/course/modedit.php', ['update' => $cmid]))->out(false) : null,
        ];
    }
}
