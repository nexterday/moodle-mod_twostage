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
 * The page for the day of the exam: who is ready, teams, and the round.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\source_quiz;
use mod_twostage\output\conduct_board;

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
access::require_staff($activity, 'conduct');

$url = new moodle_url('/mod/twostage/conduct.php', ['id' => $id]);
$PAGE->set_url($url);
twostage_without_navigation($PAGE);
$PAGE->set_title(get_string('conduct', 'mod_twostage') . ': ' . $activity->name());
$PAGE->set_heading(format_string($activity->course->fullname, true, ['context' => $activity->context]));
$PAGE->add_body_class('limitedwidth-off');
$PAGE->activityheader->set_attrs(['description' => '']);

$groupid = (int)groups_get_activity_group($activity->cm, true);
$menu = access::group_menu($activity);
if ($groupid && !isset($menu[$groupid])) {
    $groupid = 0;
}
$quiz = source_quiz::of($activity);
$board = (new conduct_board($activity, $groupid))->export_for_template($OUTPUT);
$PAGE->requires->js_call_amd('mod_twostage/conduct', 'init');

echo $OUTPUT->header();
groups_print_activity_menu($activity->cm, $url);
echo $OUTPUT->render_from_template('mod_twostage/conduct', [
    'cmid' => $id,
    'groupid' => $groupid,
    'version' => sha1(json_encode($board, JSON_INVALID_UTF8_SUBSTITUTE)),
    'now' => \core\di::get(\core\clock::class)->time(),
    'board' => $board,
    'screenurl' => (new moodle_url('/mod/twostage/screen.php', ['id' => $id, 'groupid' => $groupid]))->out(false),
    'minutes' => (int)round($activity->record->timelimit / MINSECS),
    'size' => (int)$activity->record->teamsize,
    'groups' => array_map(fn($key, $name) => ['id' => $key, 'name' => $name], array_keys($menu), $menu),
    'canmix' => $quiz && has_capability('mod/quiz:viewreports', $quiz->context),
]);
echo $OUTPUT->footer();
