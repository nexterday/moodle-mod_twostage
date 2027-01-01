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
 * Choice of the questions for the team round.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\activity;
use mod_twostage\local\question_choice;
use mod_twostage\local\refusal;
use mod_twostage\local\setup_check;
use mod_twostage\local\source_quiz;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
require_capability('moodle/course:manageactivities', $activity->context);
$quiz = source_quiz::of($activity);
if (!$quiz) {
    throw new refusal('noquiz');
}
require_capability('mod/quiz:viewreports', $quiz->context);

$url = new moodle_url('/mod/twostage/questions.php', ['id' => $id]);
$back = new moodle_url('/mod/twostage/view.php', ['id' => $id]);
$open = question_choice::is_open($activity);
if (data_submitted() && confirm_sesskey()) {
    if (!$open) {
        throw new refusal('started');
    }
    $slots = optional_param_array('slots', [], PARAM_INT);
    $count = question_choice::save($activity, array_map('intval', $slots));
    if ($count) {
        redirect($back, get_string('questionssaved', 'mod_twostage', $count), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect($url, get_string('choosequestion', 'mod_twostage'), null, \core\output\notification::NOTIFY_WARNING);
}

$PAGE->set_url($url);
$PAGE->set_title(get_string('questions', 'mod_twostage') . ': ' . $activity->name());
$PAGE->set_heading(format_string($activity->course->fullname, true, ['context' => $activity->context]));
$PAGE->navbar->add(get_string('questions', 'mod_twostage'));
$PAGE->requires->js_call_amd('mod_twostage/questions', 'init');

$chosen = $DB->get_fieldset('twostage_question', 'slot', ['twostageid' => $activity->id()]);
$items = [];
foreach (setup_check::places($quiz) as $slot => $place) {
    $items[] = [
        'slot' => $slot,
        'number' => $place->qtype === 'description' ? '' : $place->number,
        'name' => $place->name,
        'type' => $place->random
            ? get_string('random', 'quiz')
            : (question_bank::is_qtype_installed($place->qtype)
                ? question_bank::get_qtype_name($place->qtype)
                : s($place->qtype)),
        'points' => $place->qtype === 'description' ? '' : format_float($place->maxmark, 2, true, true),
        'minutes' => $place->minutes,
        'obstacle' => $place->obstacle === '' ? '' : get_string('obstacle_' . $place->obstacle, 'mod_twostage'),
        'checked' => $place->obstacle === '' && in_array($slot, $chosen),
        'disabled' => $place->obstacle !== '' || !$open,
    ];
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_twostage/questions', [
    'url' => $url->out(false),
    'back' => $back->out(false),
    'sesskey' => sesskey(),
    'items' => $items,
    'open' => $open,
    'given' => (int)round($activity->record->timelimit / MINSECS),
]);
echo $OUTPUT->footer();
