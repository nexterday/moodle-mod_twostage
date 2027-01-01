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
 * The page on which a team answers together.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\refusal;
use mod_twostage\local\round_service;
use mod_twostage\local\team_service;
use mod_twostage\local\team_state;
use mod_twostage\output\team_page;

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
// Only staff have a rehearsal, and only the own one is accepted below.
$rehearsal = optional_param('team', 0, PARAM_INT);
if ($rehearsal) {
    access::require_staff($activity, 'conduct');
} else {
    require_capability('mod/twostage:participate', $activity->context);
}

$back = new moodle_url($rehearsal ? '/mod/twostage/rehearse.php' : '/mod/twostage/view.php', ['id' => $id]);
$teamid = $rehearsal ?: (int)access::member($activity, (int)$USER->id)?->teamid;
if (!$teamid) {
    redirect($back);
}
try {
    $team = access::require_team_member($activity, $teamid, (int)$USER->id);
} catch (refusal $e) {
    // The waiting room says what is missing.
    redirect($back);
}
$team = round_service::settle($activity, $team);
if (!in_array($team->state, team_state::ACTIVE, true)) {
    redirect($back);
}
$team = round_service::prepare($activity, $team);
if (!$team->rehearsal) {
    team_service::seen($activity, (int)$USER->id, true);
}

$PAGE->set_url('/mod/twostage/team.php', ['id' => $id] + ($rehearsal ? ['team' => $rehearsal] : []));
$PAGE->set_pagelayout('secure');
twostage_without_navigation($PAGE);
$PAGE->set_title($team->name . ': ' . $activity->name());
$PAGE->set_heading($activity->name());
$PAGE->activityheader->disable();
$PAGE->add_body_class('twostage-teampage');
$page = new team_page($activity, $team, (int)$USER->id);
$page->prepare_head();
$PAGE->requires->js_call_amd('mod_twostage/teampage', 'init');

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_twostage/team_page', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
