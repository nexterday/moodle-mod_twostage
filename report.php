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
 * Results of the two-stage exam for staff.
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
use mod_twostage\local\team_service;
use mod_twostage\output\person;
use mod_twostage\output\question_figures;
use mod_twostage\output\result_list;

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
access::require_staff($activity, 'viewreports');

$view = optional_param('view', 'people', PARAM_ALPHA);
$url = new moodle_url('/mod/twostage/report.php', ['id' => $id, 'view' => $view]);
$PAGE->set_url($url);
$groupid = (int)groups_get_activity_group($activity->cm, true);
if ($groupid && !isset(access::group_menu($activity)[$groupid])) {
    $groupid = 0;
}

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    $message = get_string('changessaved');
    $type = \core\output\notification::NOTIFY_SUCCESS;
    try {
        if ($action === 'part') {
            access::require_staff($activity, 'grade');
            team_service::correct_part(
                $activity,
                required_param('userid', PARAM_INT),
                required_param('part', PARAM_ALPHA),
                optional_param('reason', '', PARAM_TEXT)
            );
        } else {
            access::require_staff($activity, 'release');
            match ($action) {
                'release' => result_service::release($activity, (int)$USER->id),
                'takeback' => result_service::take_back($activity),
                default => throw new refusal('action'),
            };
        }
    } catch (refusal $e) {
        $message = $e->getMessage();
        $type = \core\output\notification::NOTIFY_ERROR;
    }
    redirect($url, $message, null, $type);
}

result_service::settle($activity);
if (in_array($activity->record->state, [activity::ENDED, activity::RELEASED, activity::RUNNING, activity::PAUSED], true)) {
    // Something may have changed in the quiz that no event has told.
    result_service::calculate($activity);
}
if (optional_param('download', false, PARAM_BOOL)) {
    [$columns, $rows] = (new result_list($activity, $groupid))->table();
    \core\dataformat::download_data(clean_filename($activity->name()), 'csv', $columns, $rows);
    die;
}

twostage_without_navigation($PAGE);
$PAGE->set_title(get_string('results', 'mod_twostage') . ': ' . $activity->name());
$PAGE->set_heading(format_string($activity->course->fullname, true, ['context' => $activity->context]));
$PAGE->activityheader->set_attrs(['description' => '']);
$PAGE->requires->js_call_amd('mod_twostage/report', 'init');

echo $OUTPUT->header();
groups_print_activity_menu($activity->cm, $url);
echo html_writer::start_div('twostage', ['data-region' => 'twostage-report']);
$tabs = ['people' => 'people', 'questions' => 'figures'];
if ((int)$activity->record->reflection === note_service::SHARED) {
    $tabs['notes'] = 'notes';
}
echo html_writer::start_tag('nav', ['class' => 'twostage-tabs', 'aria-label' => get_string('results', 'mod_twostage')]);
foreach ($tabs as $name => $text) {
    echo html_writer::link(
        new moodle_url($url, ['view' => $name]),
        get_string($text, 'mod_twostage'),
        ['class' => 'twostage-tab'] + ($name === $view ? ['aria-current' => 'page'] : [])
    );
}
echo html_writer::end_tag('nav');
if ($view === 'questions') {
    $figures = new question_figures($activity, $groupid);
    echo $OUTPUT->render_from_template('mod_twostage/question_figures', $figures->export_for_template($OUTPUT));
} else if ($view === 'notes' && isset($tabs['notes'])) {
    echo $OUTPUT->render_from_template('mod_twostage/note_list', ['notes' => array_map(
        fn($item) => person::export($item['user'], $activity->context) + ['note' => $item['note']],
        note_service::shared($activity, $groupid)
    )]);
} else {
    $list = new result_list($activity, $groupid);
    echo $OUTPUT->render_from_template('mod_twostage/result_list', $list->export_for_template($OUTPUT));
}
echo html_writer::end_div();
echo $OUTPUT->footer();
