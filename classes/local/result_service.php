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
 * Results of people: calculated, released and sent to the gradebook.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use stdClass;

/**
 * The only place that writes results and grades.
 *
 * A result is stored as soon as it can be worked out, so that staff can look at it. It reaches the gradebook only when it
 * was released and the person may see the mark of the quiz as well. Otherwise one could be worked out from the other.
 */
final class result_service {
    /** @var string[] Ways in which a result came about, end of the language key rule_<name>. */
    public const RULES = ['alone', 'combined', 'excused', 'neverworse', 'none', 'nothing', 'team', 'waiting'];

    /**
     * Calculates results again and brings the gradebook up to date.
     *
     * @param activity $activity Activity.
     * @param int[]|null $userids People, null for all who can take part.
     */
    public static function calculate(activity $activity, ?array $userids = null): void {
        global $DB;
        $userids ??= self::everybody($activity);
        if (!$userids) {
            return;
        }
        $record = $activity->record;
        $quiz = source_quiz::of($activity);
        $slots = (int)$record->basis
            ? array_map('intval', $DB->get_fieldset('twostage_question', 'slot', ['twostageid' => $record->id]))
            : null;
        $alone = $quiz?->percentages($userids, $slots) ?? [];
        $members = self::by_user('twostage_member', $activity);
        $old = self::by_user('twostage_result', $activity);
        $teams = $DB->get_records('twostage_team', ['twostageid' => $record->id, 'rehearsal' => 0], '', 'id, state, mark');
        foreach ($userids as $userid) {
            $before = $old[$userid] ?? null;
            if (!$quiz) {
                // The quiz was deleted. What was calculated before stays, and what was not is open, not zero.
                $alone[$userid] = (object)[
                    'percent' => $before?->individual === null ? null : (float)$before->individual,
                    'waiting' => !$before || $before->waiting === 'individual',
                ];
            }
            $member = $members[$userid] ?? null;
            self::store($activity, $userid, $before, self::of_person(
                $record,
                $alone[$userid],
                $member,
                $member ? ($teams[$member->teamid] ?? null) : null
            ));
        }
        self::publish($activity, $userids);
    }

    /**
     * Result of one person.
     *
     * @param stdClass $record Row of twostage.
     * @param stdClass $alone Result alone: percent and waiting.
     * @param stdClass|null $member Row of twostage_member.
     * @param stdClass|null $team Team of the person.
     * @return array Fields of twostage_result.
     */
    private static function of_person(stdClass $record, stdClass $alone, ?stdClass $member, ?stdClass $team): array {
        $tookpart = $member && $member->tookpart && $team;
        $share = $tookpart && $team->mark !== null ? 100 * (float)$team->mark : null;
        $values = [
            'teamid' => $team ? (int)$team->id : 0,
            'individual' => $alone->percent,
            'team' => $share,
            'result' => null,
            'rule' => 'waiting',
            'waiting' => '',
        ];
        if ($member && $member->excused) {
            return ['rule' => 'excused'] + $values;
        }
        $scoring = (int)$record->scoring;
        $needsalone = !$tookpart || $scoring === activity::SCORING_COMBINED;
        if ($scoring !== activity::SCORING_NONE) {
            if ($tookpart && $share === null) {
                $values['waiting'] = in_array($team->state, team_state::DONE, true) ? 'team' : 'round';
                return $values;
            }
            if ($needsalone && $alone->waiting) {
                $values['waiting'] = 'individual';
                return $values;
            }
        }
        [$values['result'], $values['rule']] = score::combine(
            $alone->percent,
            $share,
            (bool)$tookpart,
            $scoring,
            (int)$record->weight,
            (bool)$record->neverworse
        );
        return $values;
    }

    /**
     * Writes a result if it has changed.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @param stdClass|null $before Stored row.
     * @param array $values New values.
     */
    private static function store(activity $activity, int $userid, ?stdClass $before, array $values): void {
        global $DB;
        $same = $before !== null;
        foreach ($values as $name => $value) {
            $stored = $before->$name ?? null;
            // The database keeps five decimals.
            $same = $same && (is_float($value) && $stored !== null
                ? abs((float)$stored - $value) < 0.00001
                : (string)$stored === (string)$value && ($stored === null) === ($value === null));
        }
        if ($same) {
            return;
        }
        $row = (object)($values + ['twostageid' => $activity->id(), 'userid' => $userid, 'timecalculated' => self::now()]);
        if ($before) {
            $row->id = $before->id;
            $DB->update_record('twostage_result', $row);
            return;
        }
        try {
            $DB->insert_record('twostage_result', $row);
        } catch (\dml_write_exception $e) {
            // Calculated by somebody else at the same moment, from the same numbers.
            if (!$DB->record_exists('twostage_result', ['twostageid' => $activity->id(), 'userid' => $userid])) {
                throw $e;
            }
        }
    }

    /**
     * Brings the gradebook in line with the results people may see.
     *
     * @param activity $activity Activity.
     * @param int[]|null $userids People, null for everybody.
     */
    public static function publish(activity $activity, ?array $userids = null): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/mod/twostage/lib.php');
        if ((int)$activity->record->scoring === activity::SCORING_NONE) {
            return;
        }
        $userids ??= self::everybody($activity);
        $results = self::by_user('twostage_result', $activity);
        $visible = self::visible($activity, $userids);
        $stored = $DB->get_records_sql_menu(
            "SELECT g.userid, g.rawgrade
               FROM {grade_grades} g
               JOIN {grade_items} i ON i.id = g.itemid
              WHERE i.itemtype = 'mod' AND i.itemmodule = 'twostage' AND i.iteminstance = ? AND i.itemnumber = 0
                    AND g.rawgrade IS NOT NULL",
            [$activity->id()]
        );
        $grades = [];
        foreach ($userids as $userid) {
            $result = $visible[$userid] ? ($results[$userid]->result ?? null) : null;
            $grade = $result === null ? null : (float)$result * (float)$activity->record->grade / 100;
            $before = isset($stored[$userid]) ? (float)$stored[$userid] : null;
            // Writing a grade is slow, so only what has changed is sent.
            if (($grade === null) !== ($before === null) || ($grade !== null && abs($grade - $before) >= 0.00001)) {
                $grades[$userid] = (object)['userid' => $userid, 'rawgrade' => $grade];
            }
        }
        if ($grades) {
            twostage_grade_item_update($activity->record, $grades);
        }
    }

    /**
     * Who may see the own result now.
     *
     * @param activity $activity Activity.
     * @param int[] $userids People.
     * @return bool[] By user id.
     */
    public static function visible(activity $activity, array $userids): array {
        if (!$activity->is_released()) {
            return array_fill_keys($userids, false);
        }
        $quiz = (int)$activity->record->scoring === activity::SCORING_NONE ? null : source_quiz::of($activity);
        return $quiz ? $quiz->mark_visible($userids) : array_fill_keys($userids, true);
    }

    /**
     * Whether a person may see the own result and the answers of the team now.
     *
     * Somebody who can still answer the quiz would find the right answers here, so they wait for the quiz first.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return bool
     */
    public static function may_see(activity $activity, int $userid): bool {
        return self::may_see_all($activity, [$userid])[$userid];
    }

    /**
     * The same for many people at once.
     *
     * @param activity $activity Activity.
     * @param int[] $userids People.
     * @return bool[] By user id.
     */
    public static function may_see_all(activity $activity, array $userids): array {
        $result = self::visible($activity, $userids);
        $quiz = source_quiz::of($activity);
        $left = array_keys(array_filter($result));
        if (!$quiz || !$left) {
            return $result;
        }
        $progress = $quiz->progress($left);
        $early = array_filter($left, fn($userid) => $progress[$userid]->state !== source_quiz::DONE);
        $begin = $quiz->can_begin_another($early);
        foreach ($early as $userid) {
            $writes = in_array($progress[$userid]->state, [source_quiz::WRITING, source_quiz::OVERDUE], true);
            $result[$userid] = !$writes && !in_array($userid, $begin);
        }
        return $result;
    }

    /**
     * Shows the results to the students.
     *
     * @param activity $activity Activity.
     * @param int $userid Who did it, 0 for the planned date.
     */
    public static function release(activity $activity, int $userid): void {
        $done = locks::round($activity->id(), function () use ($activity, $userid) {
            global $DB;
            $activity->refresh();
            if ($activity->record->state === activity::RELEASED) {
                return false;
            }
            if ($activity->record->state !== activity::ENDED) {
                throw new refusal('notended');
            }
            $DB->update_record('twostage', (object)[
                'id' => $activity->id(),
                'state' => activity::RELEASED,
                'timereleased' => self::now(),
                'releasedby' => $userid,
            ]);
            $activity->refresh();
            return true;
        });
        if ($done) {
            journal::add($activity->id(), 0, 'released', '', $userid);
            self::calculate($activity);
            \mod_twostage\task\tell_results::plan($activity);
            \mod_twostage\event\results_released::fire($activity, 0);
        }
    }

    /**
     * Hides the results again, for example after a mistake in a question. Grades leave the gradebook until the next release.
     *
     * @param activity $activity Activity.
     */
    public static function take_back(activity $activity): void {
        locks::round($activity->id(), function () use ($activity) {
            global $DB;
            $activity->refresh();
            if (!$activity->is_released()) {
                throw new refusal('notreleased');
            }
            // A planned date would show them again at once. From now on the button decides.
            $DB->update_record('twostage', (object)[
                'id' => $activity->id(),
                'state' => activity::ENDED,
                'timereleased' => 0,
                'releasetime' => 0,
                'releasedby' => 0,
            ]);
            $activity->refresh();
        });
        journal::add($activity->id(), 0, 'takenback');
        self::publish($activity);
    }

    /**
     * Carries out a planned release whose time has come.
     *
     * @param activity $activity Activity.
     */
    public static function settle(activity $activity): void {
        if ($activity->record->state === activity::ENDED && $activity->is_released()) {
            self::release($activity, 0);
        }
    }

    /**
     * Number of people with a result who cannot see it, because the mark of the quiz is still hidden from them.
     *
     * @param activity $activity Activity.
     * @param int[] $userids People.
     * @return int
     */
    public static function held_back(activity $activity, array $userids): int {
        $quiz = (int)$activity->record->scoring === activity::SCORING_NONE ? null : source_quiz::of($activity);
        return $quiz ? count(array_filter($quiz->mark_visible($userids), fn($visible) => !$visible)) : 0;
    }

    /**
     * Everybody who can take part, without regard to who is asking.
     *
     * @param activity $activity Activity.
     * @return int[]
     */
    public static function everybody(activity $activity): array {
        $people = get_enrolled_users($activity->context, 'mod/twostage:participate', 0, 'u.id', 'u.id', 0, 0, true);
        return array_map('intval', array_keys($people));
    }

    /**
     * Rows of a table of this activity by user id.
     *
     * @param string $table Table.
     * @param activity $activity Activity.
     * @return stdClass[]
     */
    private static function by_user(string $table, activity $activity): array {
        global $DB;
        $rows = [];
        foreach ($DB->get_records($table, ['twostageid' => $activity->id()]) as $row) {
            $rows[(int)$row->userid] = $row;
        }
        return $rows;
    }

    /**
     * Time of the server.
     *
     * @return int
     */
    private static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }
}
