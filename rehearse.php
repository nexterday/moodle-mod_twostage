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
 * Page to try the team round without students.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\refusal;
use mod_twostage\local\rehearsal;
use mod_twostage\local\round_service;
use mod_twostage\local\team_state;

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
access::require_staff($activity, 'conduct');

$url = new moodle_url('/mod/twostage/rehearse.php', ['id' => $id]);
$teampage = fn($team) => new moodle_url('/mod/twostage/team.php', ['id' => $id, 'team' => $team->id]);
$PAGE->set_url($url);
$team = rehearsal::of($activity, (int)$USER->id);

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    try {
        if ($action === 'begin') {
            redirect($teampage(rehearsal::begin($activity, (int)$USER->id)));
        } else if ($action === 'discard') {
            rehearsal::discard($activity, (int)$USER->id);
        } else if ($team) {
            match ($action) {
                'pause' => round_service::pause($activity, [$team]),
                'resume' => round_service::resume($activity, [$team]),
                'extend' => round_service::extend($activity, [$team], 5),
                'end' => round_service::end($activity, [$team]),
                default => throw new refusal('action'),
            };
        }
    } catch (refusal $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($url);
}

twostage_without_navigation($PAGE);
$PAGE->set_title(get_string('rehearsal', 'mod_twostage') . ': ' . $activity->name());
$PAGE->set_heading(format_string($activity->course->fullname, true, ['context' => $activity->context]));
$PAGE->activityheader->set_attrs(['description' => '']);
$state = $team->state ?? '';
$done = in_array($state, team_state::DONE, true);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_twostage/rehearse', [
    'sesskey' => sesskey(),
    'action' => $url->out(false),
    'none' => !$team,
    'active' => $team && !$done,
    'running' => $state === team_state::RUNNING,
    'paused' => $state === team_state::PAUSED,
    'end' => $team && $state === team_state::RUNNING
        ? userdate((int)$team->timeend, get_string('strftimetime', 'langconfig'))
        : '',
    'done' => $done,
    'mark' => $done && $team->mark !== null ? format_float(100 * $team->mark, 1, true, true) . ' %' : '',
    'teamurl' => $team ? $teampage($team)->out(false) : null,
    'sheeturl' => $done ? (new moodle_url('/mod/twostage/sheet.php', ['id' => $id, 'team' => $team->id]))->out(false) : null,
]);
echo $OUTPUT->footer();
