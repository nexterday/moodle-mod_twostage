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
 * Tells students that their results are there.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\task;

use mod_twostage\local\activity;
use mod_twostage\local\result_service;

/**
 * Runs after a release. Everything is checked again when it runs, because the results may have been hidden in the meantime.
 */
final class tell_results extends \core\task\adhoc_task {
    /**
     * Plans the task for an activity. Two releases within a short time send one message.
     *
     * @param activity $activity Activity.
     */
    public static function plan(activity $activity): void {
        $task = new self();
        $task->set_component('mod_twostage');
        $task->set_custom_data((object)['twostageid' => $activity->id()]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function execute() {
        global $DB;
        $id = (int)$this->get_custom_data()->twostageid;
        if (!$DB->record_exists('twostage', ['id' => $id])) {
            return;
        }
        self::tell(activity::from_id($id));
    }

    /**
     * Sends a message to everybody who can see a result now and was not told before.
     *
     * @param activity $activity Activity.
     */
    public static function tell(activity $activity): void {
        global $DB;
        if (!$activity->is_released() || !$activity->cm->visible) {
            return;
        }
        $waiting = $DB->get_records_sql(
            "SELECT r.userid, r.id
               FROM {twostage_result} r
               JOIN {twostage_member} m ON m.twostageid = r.twostageid AND m.userid = r.userid
              WHERE r.twostageid = ? AND r.timetold = 0 AND m.tookpart = 1 AND m.excused = 0 AND r.waiting = ''",
            [$activity->id()]
        );
        $userids = array_intersect(array_map('intval', array_keys($waiting)), result_service::everybody($activity));
        foreach (array_keys(array_filter(result_service::may_see_all($activity, $userids))) as $userid) {
            // Noted first: after a crash in the middle somebody gets no message rather than the same one twice.
            $DB->set_field('twostage_result', 'timetold', \core\di::get(\core\clock::class)->time(), [
                'id' => $waiting[$userid]->id,
            ]);
            self::send($activity, $userid);
        }
    }

    /**
     * Sends the message. It names the activity and contains no result.
     *
     * @param activity $activity Activity.
     * @param int $userid Receiver.
     */
    private static function send(activity $activity, int $userid): void {
        $user = \core_user::get_user($userid);
        if (!$user || $user->deleted || $user->suspended) {
            return;
        }
        $strings = fn(string $key) => get_string_manager()->get_string($key, 'mod_twostage', $activity->name(), $user->lang);
        $url = new \moodle_url('/mod/twostage/view.php', ['id' => $activity->cm->id]);
        $message = new \core\message\message();
        $message->component = 'mod_twostage';
        $message->name = 'results';
        $message->courseid = $activity->course->id;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $strings('message_results');
        $message->fullmessage = $strings('message_results_text') . "\n" . $url->out(false);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '<p>' . s($strings('message_results_text')) . '</p>'
            . \html_writer::link($url, $strings('message_open'));
        $message->smallmessage = $strings('message_results');
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $activity->name();
        message_send($message);
    }
}
