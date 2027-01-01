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

use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\display;
use mod_twostage\local\life;
use mod_twostage\local\preset;
use mod_twostage\local\question_choice;
use mod_twostage\local\result_service;
use mod_twostage\local\sheet;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

/**
 * What the activity can do.
 *
 * @param string $feature One of the FEATURE constants.
 * @return mixed
 */
function twostage_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_GROUPS, FEATURE_GROUPINGS,
        FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_COMPLETION_HAS_RULES, FEATURE_GRADE_HAS_GRADE,
        FEATURE_BACKUP_MOODLE2 => true,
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
    twostage_grade_item_update($data);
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
    $activity->refresh();
    twostage_grade_item_update($activity->record);
    result_service::settle($activity);
    if (in_array($activity->record->state, [activity::ENDED, activity::RELEASED], true)) {
        // The weight or the maximum may have changed.
        result_service::calculate($activity);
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
    grade_update('mod/twostage', $DB->get_field('twostage', 'course', ['id' => $id]), 'mod', 'twostage', $id, 0, null, [
        'deleted' => 1,
    ]);
    life::clear((int)$id);
    $DB->delete_records('twostage_question', ['twostageid' => $id]);
    $DB->delete_records('twostage', ['id' => $id]);
    return true;
}

/**
 * What the course page needs to know about an activity.
 *
 * @param stdClass $cm Row of course_modules.
 * @return cached_cm_info|false
 */
function twostage_get_coursemodule_info(stdClass $cm) {
    global $DB;
    $fields = 'id, name, intro, introformat, completiontookpart';
    $twostage = $DB->get_record('twostage', ['id' => $cm->instance], $fields);
    if (!$twostage) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $twostage->name;
    if ($cm->showdescription) {
        $info->content = format_module_intro('twostage', $twostage, $cm->id, false);
    }
    if ((int)$cm->completion === COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completiontookpart'] = (int)$twostage->completiontookpart;
    }
    return $info;
}

/**
 * Adds a choice to the form for resetting a course.
 *
 * @param MoodleQuickForm $mform Form.
 */
function twostage_reset_course_form_definition($mform): void {
    $mform->addElement('header', 'twostageheader', get_string('modulenameplural', 'mod_twostage'));
    $mform->addElement('advcheckbox', 'reset_twostage', get_string('reset_rounds', 'mod_twostage'));
}

/**
 * Defaults for that form.
 *
 * @param stdClass $course Course.
 * @return int[]
 */
function twostage_reset_course_form_defaults($course): array {
    return ['reset_twostage' => 1];
}

/**
 * Empties the columns of all two-stage exams of a course in the gradebook.
 *
 * @param int $courseid Course.
 * @param string $type Not used.
 */
function twostage_reset_gradebook($courseid, $type = ''): void {
    global $DB;
    foreach ($DB->get_records('twostage', ['course' => $courseid]) as $twostage) {
        twostage_grade_item_update($twostage, 'reset');
    }
}

/**
 * Makes the two-stage exams of a course ready for new students.
 *
 * @param stdClass $data Data of the form for the reset.
 * @return array[] What was done.
 */
function twostage_reset_userdata($data): array {
    global $DB;
    $name = get_string('modulenameplural', 'mod_twostage');
    $status = [];
    if (!empty($data->reset_twostage)) {
        array_map(
            fn($id) => life::clear((int)$id),
            $DB->get_fieldset_select('twostage', 'id', 'course = ?', [$data->courseid])
        );
        if (empty($data->reset_gradebook_grades)) {
            twostage_reset_gradebook($data->courseid);
        }
        $status[] = ['component' => $name, 'item' => get_string('reset_rounds', 'mod_twostage'), 'error' => false];
    }
    if (!empty($data->timeshift)) {
        // 0 and 1 are no dates but ways to release.
        $DB->execute(
            'UPDATE {twostage} SET releasetime = releasetime + ? WHERE course = ? AND releasetime > 1',
            [$data->timeshift, $data->courseid]
        );
        $status[] = ['component' => $name, 'item' => get_string('date'), 'error' => false];
    }
    return $status;
}

/**
 * Creates or changes the column in the gradebook.
 *
 * @param stdClass $twostage Row of twostage.
 * @param stdClass[]|string|null $grades Grades, "reset", or null for the column alone.
 * @return int One of the GRADE_UPDATE constants.
 */
function twostage_grade_item_update(stdClass $twostage, $grades = null): int {
    $params = [
        'itemname' => $twostage->name,
        'gradetype' => (int)$twostage->scoring === activity::SCORING_NONE ? GRADE_TYPE_NONE : GRADE_TYPE_VALUE,
        'grademax' => (float)$twostage->grade,
        'grademin' => 0,
    ];
    if (isset($twostage->cmidnumber)) {
        $params['idnumber'] = $twostage->cmidnumber;
    }
    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/twostage', $twostage->course, 'mod', 'twostage', $twostage->id, 0, $grades, $params);
}

/**
 * Sends results to the gradebook. Called by Moodle when a column was unlocked or is out of date.
 *
 * @param stdClass $twostage Row of twostage.
 * @param int $userid Person, 0 for everybody.
 * @param bool $nullifnone Not needed: people without a result have no grade.
 */
function twostage_update_grades(stdClass $twostage, int $userid = 0, bool $nullifnone = true): void {
    twostage_grade_item_update($twostage);
    result_service::publish(activity::from_id((int)$twostage->id), $userid ? [$userid] : null);
}

/**
 * Adds the pages for staff to the tabs of the activity.
 *
 * @param settings_navigation $settings Navigation.
 * @param navigation_node $node Node of the activity.
 */
function twostage_extend_settings_navigation(settings_navigation $settings, navigation_node $node): void {
    $cm = $settings->get_page()->cm;
    if (!$cm) {
        return;
    }
    $activity = activity::from_cmid((int)$cm->id);
    $pages = [
        'conduct' => ['conduct', 'conduct'],
        'grade' => ['mark', 'markanswers'],
        'viewreports' => ['report', 'results'],
    ];
    foreach ($pages as $capability => [$page, $text]) {
        if (access::may($activity, $capability)) {
            $node->add(
                get_string($text, 'mod_twostage'),
                new moodle_url("/mod/twostage/$page.php", ['id' => $cm->id]),
                navigation_node::TYPE_SETTING,
                null,
                'mod_twostage_' . $page
            );
        }
    }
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
