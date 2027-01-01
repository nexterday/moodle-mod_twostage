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
 * Functions Moodle calls.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\activity;
use mod_twostage\local\access;
use mod_twostage\local\display;
use mod_twostage\local\preset;
use mod_twostage\local\question_choice;
use mod_twostage\local\sheet;

/**
 * What the activity can do.
 *
 * @param string $feature One of the FEATURE constants.
 * @return mixed
 */
function twostage_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_GROUPS, FEATURE_GROUPINGS,
        FEATURE_COMPLETION_TRACKS_VIEWS => true,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_ASSESSMENT,
        default => null,
    };
}

/**
 * Creates an activity.
 *
 * @param stdClass $data Data of the form.
 * @param mod_twostage_mod_form|null $mform Form.
 * @return int New id.
 */
function twostage_add_instance(stdClass $data, $mform = null): int {
    global $DB;
    $data->timecreated = \core\di::get(\core\clock::class)->time();
    $data->timemodified = $data->timecreated;
    $data->state = activity::SETUP;
    $data->behaviour ??= preset::behaviour($data->preset);
    $data->id = $DB->insert_record('twostage', $data);
    question_choice::choose_all($data->id, (int)$data->quizid, (int)$data->course);
    return $data->id;
}

/**
 * Changes an activity.
 *
 * @param stdClass $data Data of the form.
 * @param mod_twostage_mod_form|null $mform Form.
 * @return bool
 */
function twostage_update_instance(stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = \core\di::get(\core\clock::class)->time();
    // The state belongs to the round and never to the form.
    unset($data->state, $data->timereleased, $data->releasedby, $data->behaviour);
    $before = $DB->get_record('twostage', ['id' => $data->id], '*', MUST_EXIST);
    $activity = activity::from_id((int)$data->id);
    if (!question_choice::is_open($activity)) {
        // Teams have started. Whoever sends these fields anyway changes nothing.
        unset($data->quizid, $data->preset);
    } else if (isset($data->preset)) {
        $data->behaviour = preset::behaviour($data->preset);
    }
    $DB->update_record('twostage', $data);
    if (isset($data->quizid) && (int)$data->quizid !== (int)$before->quizid) {
        question_choice::choose_all((int)$data->id, (int)$data->quizid, (int)$before->course);
        question_choice::renew_sheets($activity);
    } else if (isset($data->behaviour) && $data->behaviour !== $before->behaviour) {
        question_choice::renew_sheets($activity);
    }
    return true;
}

/**
 * Deletes an activity with everything in it.
 *
 * @param int $id Id in the table twostage.
 * @return bool
 */
function twostage_delete_instance($id): bool {
    global $DB;
    if (!$DB->record_exists('twostage', ['id' => $id])) {
        return false;
    }
    sheet::delete_all((int)$id);
    foreach (['team', 'member', 'question', 'result', 'note', 'log'] as $table) {
        $DB->delete_records('twostage_' . $table, ['twostageid' => $id]);
    }
    $DB->delete_records('twostage', ['id' => $id]);
    return true;
}

/**
 * Sends a file of a question on the answer sheet of a team.
 *
 * Moodle calls this because the usage of a team has the component mod_twostage.
 *
 * @param stdClass $course Course.
 * @param context $context Context of the question category.
 * @param string $component Component of the file.
 * @param string $filearea Area of the file.
 * @param int $qubaid Usage.
 * @param int $slot Place in the usage.
 * @param array $args Rest of the address.
 * @param bool $forcedownload Whether the browser has to save it.
 * @param array $options Options for sending.
 */
function mod_twostage_question_pluginfile(
    $course,
    $context,
    $component,
    $filearea,
    $qubaid,
    $slot,
    $args,
    $forcedownload,
    array $options = []
): void {
    global $DB, $USER;
    $team = $DB->get_record('twostage_team', ['qubaid' => $qubaid]);
    if (!$team) {
        send_file_not_found();
    }
    $activity = activity::from_id((int)$team->twostageid);
    require_login($activity->course, false, $activity->cm);
    $display = display::for_person($activity, $team, (int)$USER->id);
    $allowed = $display
        && sheet::load($team)->check_file_access($slot, $display, $component, $filearea, $args, $forcedownload);
    if (!$allowed) {
        send_file_not_found();
    }
    $path = "/{$context->id}/$component/$filearea/" . implode('/', $args);
    $file = get_file_storage()->get_file_by_hash(sha1($path));
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Leaves the bar with the previous and next activity out. One wrong click on it would take somebody out of the exam.
 *
 * @param moodle_page $page Page.
 */
function twostage_without_navigation(moodle_page $page): void {
    // The bar exists since Moodle 5.3.
    if (method_exists($page, 'set_show_navigation_footer')) {
        $page->set_show_navigation_footer(false);
    }
}
