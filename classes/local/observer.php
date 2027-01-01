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
 * Calculates again when something has changed in the quiz.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

/**
 * Marks of the quiz can change long after the team round: an open answer is marked, a question is regraded.
 */
final class observer {
    /**
     * An attempt of the quiz was marked, regraded, opened again or deleted.
     *
     * @param \core\event\base $event Event of the quiz.
     */
    public static function attempt_changed(\core\event\base $event): void {
        global $DB;
        $quizid = (int)($event->other['quizid'] ?? 0);
        if (!$quizid && $event->contextlevel === CONTEXT_MODULE) {
            $quizid = (int)$DB->get_field('course_modules', 'instance', ['id' => $event->contextinstanceid]);
        }
        $userid = (int)$event->relateduserid;
        if (!$userid && isset($event->other['attemptid'])) {
            $userid = (int)$DB->get_field('quiz_attempts', 'userid', ['id' => $event->other['attemptid']]);
        }
        if (!$quizid || !$userid) {
            return;
        }
        // While people are still writing nothing has to be calculated yet.
        $ids = $DB->get_fieldset_select(
            'twostage',
            'id',
            'quizid = ? AND state IN (?, ?)',
            [$quizid, activity::ENDED, activity::RELEASED]
        );
        foreach ($ids as $id) {
            try {
                result_service::calculate(activity::from_id((int)$id), [$userid]);
            } catch (\Throwable $e) {
                // The quiz must go on. The nightly task calculates everything again.
                debugging('Two-stage exam ' . $id . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }
}
