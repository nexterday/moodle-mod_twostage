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
 * Page for the projector: teams, places and the clock.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\output\screen_board;

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);
$names = optional_param('names', true, PARAM_BOOL);
$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
access::require_staff($activity, 'conduct');
if (!isset(access::group_menu($activity)[$groupid])) {
    $groupid = 0;
}

$url = new moodle_url('/mod/twostage/screen.php', ['id' => $id, 'groupid' => $groupid, 'names' => (int)$names]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('embedded');
$PAGE->set_title($activity->name());
$PAGE->activityheader->disable();
twostage_without_navigation($PAGE);
$PAGE->requires->js_call_amd('mod_twostage/screen', 'init');
$board = (new screen_board($activity, $groupid, $names))->export_for_template($OUTPUT);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_twostage/screen', [
    'cmid' => $id,
    'groupid' => $groupid,
    'names' => $names,
    'version' => sha1(json_encode($board, JSON_INVALID_UTF8_SUBSTITUTE)),
    'now' => \core\di::get(\core\clock::class)->time(),
    'board' => $board,
    'name' => $activity->name(),
    'backurl' => (new moodle_url('/mod/twostage/conduct.php', ['id' => $id]))->out(false),
    'namesurl' => (new moodle_url($url, ['names' => (int)!$names]))->out(false),
]);
echo $OUTPUT->footer();
