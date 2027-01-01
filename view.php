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
 * Start page of the activity.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\note_service;
use mod_twostage\local\refusal;
use mod_twostage\local\result_service;
use mod_twostage\output\own_results;
use mod_twostage\output\setup_panel;
use mod_twostage\output\waiting_room;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$activity = activity::from_cmid($id);
require_login($activity->course, true, $activity->cm);
require_capability('mod/twostage:view', $activity->context);

$PAGE->set_url('/mod/twostage/view.php', ['id' => $id]);
$participant = access::is_participant($activity, (int)$USER->id);
if (optional_param('action', '', PARAM_ALPHA) === 'note' && data_submitted()) {
    require_sesskey();
    require_capability('mod/twostage:participate', $activity->context);
    $message = get_string('note_saved', 'mod_twostage');
    $type = \core\output\notification::NOTIFY_SUCCESS;
    try {
        $text = required_param('note', PARAM_RAW);
        note_service::save($activity, (int)$USER->id, $text, required_param('mode', PARAM_INT));
    } catch (refusal $e) {
        $message = $e->getMessage();
        $type = \core\output\notification::NOTIFY_ERROR;
    }
    redirect($PAGE->url, $message, null, $type);
}
$PAGE->set_title($activity->name());
$PAGE->set_heading(format_string($activity->course->fullname, true, ['context' => $activity->context]));

\mod_twostage\event\course_module_viewed::create([
    'objectid' => $activity->id(),
    'context' => $activity->context,
])->trigger();
(new completion_info($activity->course))->set_module_viewed($activity->cm);

$room = null;
if ($participant && !access::may($activity, 'conduct')) {
    // Somebody who comes late does not wait for the next question to the server.
    $room = new waiting_room($activity, (int)$USER->id);
    if ($room->is_running()) {
        redirect($room->next_page());
    }
}

echo $OUTPUT->header();
if (access::may($activity, 'conduct')) {
    echo html_writer::start_div('twostage');
    $panel = new setup_panel($activity);
    echo $OUTPUT->render_from_template('mod_twostage/setup_panel', $panel->export_for_template($OUTPUT));
    echo html_writer::end_div();
} else if ($participant && result_service::may_see($activity, (int)$USER->id)) {
    result_service::settle($activity);
    $results = new own_results($activity, (int)$USER->id);
    echo $OUTPUT->render_from_template('mod_twostage/own_results', $results->export_for_template($OUTPUT));
} else if ($room) {
    $content = $room->export_for_template($OUTPUT);
    echo $OUTPUT->render_from_template('mod_twostage/waiting', [
        'cmid' => $id,
        'version' => sha1(json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE)),
        'content' => $content,
        'askcode' => $room->asks_for_code(),
    ]);
    $PAGE->requires->js_call_amd('mod_twostage/waiting', 'init');
} else {
    echo $OUTPUT->notification(get_string('onlyparticipants', 'mod_twostage'), 'info', false);
}
echo $OUTPUT->footer();
