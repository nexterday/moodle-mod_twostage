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
 * Page for marking the open answers of the teams.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\marking_service;
use mod_twostage\local\refusal;
use mod_twostage\output\mark_page;

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$slot = optional_param('slot', 0, PARAM_INT);
$all = optional_param('all', false, PARAM_BOOL);
$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
access::require_staff($activity, 'grade');

$url = new moodle_url('/mod/twostage/mark.php', ['id' => $id, 'slot' => $slot, 'all' => (int)$all]);
$PAGE->set_url($url);
if (data_submitted()) {
    require_sesskey();
    $problems = [];
    $saved = 0;
    foreach (optional_param_array('teams', [], PARAM_INT) as $teamid) {
        $team = access::staff_team($activity, $teamid);
        try {
            $saved += (int)marking_service::save($activity, $team, $slot);
        } catch (refusal $e) {
            $problems[] = s($team->name) . ': ' . $e->getMessage();
        }
    }
    redirect(
        $url,
        $problems ? implode('<br>', $problems) : get_string('marks_saved', 'mod_twostage', $saved),
        null,
        $problems ? \core\output\notification::NOTIFY_ERROR : \core\output\notification::NOTIFY_SUCCESS
    );
}

twostage_without_navigation($PAGE);
$PAGE->set_title(get_string('markanswers', 'mod_twostage') . ': ' . $activity->name());
$PAGE->set_heading(format_string($activity->course->fullname, true, ['context' => $activity->context]));
$PAGE->activityheader->set_attrs(['description' => '']);
$page = new mark_page($activity, $slot, $all);
$page->prepare_head();

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_twostage/mark_page', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
