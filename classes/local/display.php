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
 * What of a question is shown to whom, and when.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use question_display_options;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/lib.php');

/**
 * Display options for the questions of a team.
 *
 * Kept in one place because the page, the services and the files of questions have to agree. A picture in the feedback
 * must not be served before the feedback itself is shown.
 */
final class display {
    /**
     * Options for members while the team works.
     *
     * Feedback and marks of a single question appear as soon as the behaviour has closed a try. With the behaviour
     * "deferred feedback" that never happens before the end, so nothing has to be hidden here one by one.
     *
     * @param activity $activity Activity.
     * @param bool $writes Whether this browser holds the keyboard.
     * @return question_display_options
     */
    public static function working(activity $activity, bool $writes): question_display_options {
        $options = self::base();
        $options->readonly = !$writes;
        $shows = $activity->record->behaviour !== 'deferredfeedback';
        $options->feedback = $shows ? question_display_options::VISIBLE : question_display_options::HIDDEN;
        $options->correctness = $options->feedback;
        $options->numpartscorrect = $options->feedback;
        $options->generalfeedback = $options->feedback;
        $options->rightanswer = question_display_options::HIDDEN;
        $options->marks = $shows && (int)$activity->record->scoring !== activity::SCORING_NONE
            ? question_display_options::MARK_AND_MAX
            : question_display_options::MAX_ONLY;
        return $options;
    }

    /**
     * Options for members after the results were released.
     *
     * @param activity $activity Activity.
     * @return question_display_options
     */
    public static function released(activity $activity): question_display_options {
        $options = self::base();
        $options->readonly = true;
        $options->marks = (int)$activity->record->scoring === activity::SCORING_NONE
            ? question_display_options::HIDDEN
            : question_display_options::MARK_AND_MAX;
        $options->rightanswer = $activity->record->showright
            ? question_display_options::VISIBLE
            : question_display_options::HIDDEN;
        $options->generalfeedback = $options->rightanswer;
        $options->manualcomment = question_display_options::VISIBLE;
        return $options;
    }

    /**
     * Options for staff who look at or mark a finished answer sheet.
     *
     * @param bool $marks Whether the form for a mark and a comment is wanted.
     * @return question_display_options
     */
    public static function staff(bool $marks): question_display_options {
        $options = self::base();
        $options->readonly = true;
        $options->marks = question_display_options::MARK_AND_MAX;
        $options->rightanswer = question_display_options::VISIBLE;
        $options->generalfeedback = question_display_options::VISIBLE;
        $options->manualcomment = $marks ? question_display_options::EDITABLE : question_display_options::VISIBLE;
        return $options;
    }

    /**
     * Options that apply to one person for the answer sheet of a team now.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team.
     * @param int $userid Person.
     * @return question_display_options|null Null if the person may see nothing.
     */
    public static function for_person(activity $activity, stdClass $team, int $userid): ?question_display_options {
        if (!$team->rehearsal && access::can_see_team($activity, $team) && in_array($team->state, team_state::DONE, true)) {
            if (access::may($activity, 'grade') || access::may($activity, 'viewreports')) {
                return self::staff(false);
            }
        }
        if ($team->rehearsal && in_array($team->state, team_state::DONE, true)) {
            return (int)$team->ownerid === $userid && access::may($activity, 'conduct') ? self::staff(false) : null;
        }
        if (!$team->rehearsal && $activity->is_released() && in_array($team->state, team_state::DONE, true)) {
            $member = access::member($activity, $userid);
            $own = $member && (int)$member->teamid === (int)$team->id && $member->tookpart;
            return $own && access::is_participant($activity, $userid) && result_service::may_see($activity, $userid)
                ? self::released($activity)
                : null;
        }
        if (!in_array($team->state, team_state::ACTIVE, true)) {
            return null;
        }
        try {
            access::require_team_member($activity, (int)$team->id, $userid);
        } catch (refusal $e) {
            return null;
        }
        return self::working($activity, (int)$team->writerid === $userid);
    }

    /**
     * What all of them have in common.
     *
     * @return question_display_options
     */
    private static function base(): question_display_options {
        $options = new question_display_options();
        $options->flags = question_display_options::HIDDEN;
        $options->history = question_display_options::HIDDEN;
        $options->markdp = 2;
        $options->versioninfo = question_display_options::HIDDEN;
        return $options;
    }
}
