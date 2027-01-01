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
 * Answer sheet of a team, to read only.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\display;
use mod_twostage\local\refusal;
use mod_twostage\local\sheet;
use mod_twostage\local\team_state;

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$teamid = required_param('team', PARAM_INT);
$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
require_capability('mod/twostage:view', $activity->context);

$team = $DB->get_record('twostage_team', ['id' => $teamid, 'twostageid' => $activity->id()]);
$options = $team && $team->qubaid && in_array($team->state, team_state::DONE, true)
    ? display::for_person($activity, $team, (int)$USER->id)
    : null;
if (!$options) {
    throw new refusal('team');
}

$PAGE->set_url('/mod/twostage/sheet.php', ['id' => $id, 'team' => $teamid]);
twostage_without_navigation($PAGE);
$PAGE->set_title($team->name . ': ' . $activity->name());
$PAGE->set_heading(format_string($activity->course->fullname, true, ['context' => $activity->context]));
$PAGE->activityheader->set_attrs(['description' => '']);
$quba = sheet::load($team);
foreach ($quba->get_slots() as $slot) {
    $quba->render_question_head_html($slot);
}
question_engine::initialise_js();
$back = match (true) {
    (bool)$team->rehearsal => 'rehearse',
    access::may($activity, 'viewreports') => 'report',
    default => 'view',
};

echo $OUTPUT->header();
$number = 0;
echo $OUTPUT->render_from_template('mod_twostage/sheet', [
    'name' => $team->name,
    'backurl' => (new moodle_url("/mod/twostage/$back.php", ['id' => $id]))->out(false),
    'questions' => array_map(function ($slot) use ($quba, $options, &$number) {
        $number += $quba->get_question($slot)->length;
        return ['html' => $quba->render_question($slot, $options, (string)$number)];
    }, $quba->get_slots()),
]);
echo $OUTPUT->footer();
