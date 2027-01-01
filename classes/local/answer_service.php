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
 * Keyboard, saving and handing in.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use question_engine;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/lib.php');

/**
 * Everything that changes the shared answer sheet.
 *
 * One person types. The right to do so is a lease in the row of the team: 45 seconds, renewed by saving and by the
 * light question "anything new?" that the page asks anyway. Each save names the revision of the answer it is based on.
 * If somebody else was faster, nothing is stored, and the browser gets both versions to choose from.
 *
 * Refusals the page has to handle (lease lost, other version, time over) are returned as a status. An exception is only
 * for requests that make no sense.
 */
final class answer_service {
    /** @var int Seconds the keyboard stays with somebody who sends no sign of life. */
    public const LEASE = 45;

    /** @var int Seconds after the end in which the last save of a slow connection is still accepted. */
    public const GRACE = 10;

    /** @var int Most bytes one answer may have. */
    private const MAXBYTES = 200000;

    /**
     * Saves the answer to one question.
     *
     * @param activity $activity Activity.
     * @param int $teamid Team, membership already checked.
     * @param int $userid Who types.
     * @param string $window Name of the browser window.
     * @param string $requestid Name of this save. The same save sent twice is stored once.
     * @param int $slot Place in the quiz.
     * @param int $base Revision of the answer the browser has.
     * @param array $fields Form fields of the question by their full names.
     * @param string $action Empty for saving, check for the button of the question.
     * @return array status (saved, same, conflict, lease, closed, paused, over) and the present answer.
     */
    public static function save(
        activity $activity,
        int $teamid,
        int $userid,
        string $window,
        string $requestid,
        int $slot,
        int $base,
        array $fields,
        string $action = ''
    ): array {
        if (strlen(json_encode($fields, JSON_INVALID_UTF8_SUBSTITUTE)) > self::MAXBYTES) {
            throw new refusal('toolong');
        }
        return locks::team($teamid, function () use (
            $activity,
            $teamid,
            $userid,
            $window,
            $requestid,
            $slot,
            $base,
            $fields,
            $action
        ) {
            global $DB;
            $team = $DB->get_record('twostage_team', ['id' => $teamid], '*', MUST_EXIST);
            $answer = $DB->get_record('twostage_answer', ['teamid' => $teamid, 'slot' => $slot]);
            if (!$answer) {
                throw new refusal('question');
            }
            if ($requestid !== '' && $answer->requestid === $requestid) {
                // The first reply was lost on its way. Same save, same result.
                return self::outcome('saved', $team, $answer);
            }
            $status = self::obstacle($team, $answer, $userid, $window, $base);
            if ($status !== '') {
                return self::outcome($status, $team, $answer);
            }
            $changed = self::apply($team, $answer, $userid, $fields, $action);
            $answer->requestid = $requestid;
            $DB->update_record('twostage_answer', $answer);
            self::touch($team, $changed, ['leaseuntil' => self::now() + self::LEASE]);
            return self::outcome($changed ? 'saved' : 'same', $team, $answer);
        });
    }

    /**
     * Why a save cannot be stored.
     *
     * @param stdClass $team Row of twostage_team.
     * @param stdClass $answer Row of twostage_answer.
     * @param int $userid Who types.
     * @param string $window Name of the browser window.
     * @param int $base Revision the browser has.
     * @return string Empty if it can.
     */
    private static function obstacle(stdClass $team, stdClass $answer, int $userid, string $window, int $base): string {
        return match (true) {
            $team->state === team_state::PAUSED => 'paused',
            !self::is_open($team) => 'over',
            (int)$team->writerid !== $userid || $team->writerwindow !== $window => 'lease',
            in_array($answer->status, ['closed', 'info'], true) => 'closed',
            (int)$answer->revision !== $base => 'conflict',
            default => '',
        };
    }

    /**
     * Writes an answer into the usage of the team.
     *
     * Plain saving uses the autosave of the question engine: one step per question that is replaced each time. An hour of
     * typing so leaves one row and not a thousand. Handing in turns it into a real step.
     *
     * @param stdClass $team Row of twostage_team.
     * @param stdClass $answer Row of twostage_answer, gets the new values.
     * @param int $userid Who types.
     * @param array $fields Form fields.
     * @param string $action Empty or check.
     * @return bool Whether anything is different now.
     */
    private static function apply(stdClass $team, stdClass $answer, int $userid, array $fields, string $action): bool {
        $quba = sheet::load($team);
        $slot = (int)$answer->usageslot;
        $qa = $quba->get_question_attempt($slot);
        $prefix = $qa->get_field_prefix();
        $fields = array_filter($fields, fn($name) => str_starts_with((string)$name, $prefix), ARRAY_FILTER_USE_KEY);
        $data = array_filter(
            $quba->extract_responses($slot, $fields),
            fn($name) => !str_starts_with($name, '-'),
            ARRAY_FILTER_USE_KEY
        );
        if ($action !== '') {
            $quba->process_action($slot, $data + ['-submit' => 1], self::now());
        } else {
            // An answer that equals the last real step is not stored, and the older autosaved one would stay. So it goes first.
            $qa->discard_autosaved_step();
            $quba->process_autosave($slot, $data, self::now());
        }
        // Number of real steps. Another browser sees from it that there is new feedback, and loads the question again.
        $fields[$qa->get_control_field_name('sequencecheck')] = (string)$qa->get_sequence_check_count();
        ksort($fields);
        $shown = json_encode($fields, JSON_INVALID_UTF8_SUBSTITUTE);
        if ($action === '' && $shown === (string)$answer->fields) {
            return false;
        }
        question_engine::save_questions_usage_by_activity($quba);
        $answer->summary = sheet::summary($qa);
        $answer->status = sheet::status($qa, $answer->summary);
        $answer->fields = $shown;
        $answer->revision++;
        $answer->userid = $userid;
        $answer->timemodified = self::now();
        return true;
    }

    /**
     * Takes, asks for, passes on or gives back the keyboard.
     *
     * @param activity $activity Activity.
     * @param int $teamid Team, membership already checked.
     * @param int $userid Who asks.
     * @param string $window Name of the browser window.
     * @param string $action take, ask, pass, keep or free.
     * @param int $touserid Who gets it, for pass.
     * @return string done, busy (somebody else types) or over.
     */
    public static function keyboard(
        activity $activity,
        int $teamid,
        int $userid,
        string $window,
        string $action,
        int $touserid = 0
    ): string {
        return locks::team($teamid, function () use ($activity, $teamid, $userid, $window, $action, $touserid) {
            global $DB;
            $team = $DB->get_record('twostage_team', ['id' => $teamid], '*', MUST_EXIST);
            if (!self::is_open($team) && $team->state !== team_state::PAUSED) {
                return 'over';
            }
            $writer = (int)$team->writerid;
            $holds = $writer === $userid && $team->writerwindow === $window;
            $free = !$writer || (int)$team->leaseuntil < self::now();
            switch ($action) {
                case 'take':
                    // The own other window counts as free: a reloaded or closed page must not lock its owner out.
                    if (!$holds && !$free && $writer !== $userid) {
                        return 'busy';
                    }
                    self::give($activity, $team, $userid, $window);
                    return 'done';
                case 'ask':
                    if ($writer === $userid) {
                        return 'done';
                    }
                    self::touch($team, true, ['askedby' => $userid]);
                    return 'done';
                case 'keep':
                    self::touch($team, $holds && $team->askedby, $holds ? ['askedby' => 0] : []);
                    return $holds ? 'done' : 'busy';
                case 'pass':
                    if (!$holds) {
                        return 'busy';
                    }
                    $conditions = ['teamid' => $teamid, 'userid' => $touserid];
                    if (!$DB->record_exists('twostage_member', $conditions)) {
                        throw new refusal('team');
                    }
                    self::give($activity, $team, $touserid, '');
                    return 'done';
                case 'free':
                    if (!$holds) {
                        return 'busy';
                    }
                    self::give($activity, $team, 0, '');
                    return 'done';
                default:
                    throw new refusal('action');
            }
        });
    }

    /**
     * Gives the keyboard to somebody. Needs the lock of the team.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team.
     * @param int $userid New person, 0 for nobody.
     * @param string $window Window of that person, empty if it is not known yet.
     */
    public static function give(activity $activity, stdClass $team, int $userid, string $window): void {
        $before = (int)$team->writerid;
        self::touch($team, true, [
            'writerid' => $userid,
            'writerwindow' => $window,
            'leaseuntil' => $userid ? self::now() + self::LEASE : 0,
            'askedby' => 0,
        ]);
        if ($before !== $userid && !$team->rehearsal) {
            journal::add($activity->id(), (int)$team->id, 'keyboard');
            \mod_twostage\event\keyboard_passed::fire($activity, $team, $userid);
        }
    }

    /**
     * Keeps the keyboard with somebody whose page is open. Writes at most every 15 seconds.
     *
     * @param stdClass $team Row of twostage_team.
     * @param int $userid Who asks.
     * @param string $window Name of the browser window.
     */
    public static function renew(stdClass $team, int $userid, string $window): void {
        global $DB;
        if (!$userid || (int)$team->writerid !== $userid || $window === '') {
            return;
        }
        // After "pass" the window of the new person is not known. The first page that asks for work gets it.
        $unnamed = $team->writerwindow === '';
        $until = self::now() + self::LEASE;
        if ((!$unnamed && $team->writerwindow !== $window) || (!$unnamed && $until - (int)$team->leaseuntil < 15)) {
            return;
        }
        // The condition repeats what was read: if somebody took over in between, nothing happens.
        $DB->execute(
            'UPDATE {twostage_team} SET leaseuntil = ?, writerwindow = ? WHERE id = ? AND writerid = ? AND writerwindow = ?',
            [$until, $window, $team->id, $userid, $team->writerwindow]
        );
        $team->leaseuntil = $until;
        $team->writerwindow = $window;
    }

    /**
     * Stores whether a member agrees with the present answer.
     *
     * @param int $teamid Team, membership already checked.
     * @param int $userid Member.
     * @param int $slot Place in the quiz.
     * @param int $revision Revision of the answer the member has seen.
     * @param bool $agrees Whether the member agrees.
     * @param string $reason Short reason, optional.
     * @return string done, conflict (the answer is another one now) or over.
     */
    public static function opinion(int $teamid, int $userid, int $slot, int $revision, bool $agrees, string $reason): string {
        return locks::team($teamid, function () use ($teamid, $userid, $slot, $revision, $agrees, $reason) {
            global $DB;
            $team = $DB->get_record('twostage_team', ['id' => $teamid], '*', MUST_EXIST);
            $answer = $DB->get_record('twostage_answer', ['teamid' => $teamid, 'slot' => $slot]);
            if (!$answer || $answer->status === 'info') {
                throw new refusal('question');
            }
            if (!self::is_open($team)) {
                return 'over';
            }
            if ((int)$answer->revision !== $revision) {
                return 'conflict';
            }
            $key = ['teamid' => $teamid, 'slot' => $slot, 'userid' => $userid];
            $row = $DB->get_record('twostage_opinion', $key) ?: (object)($key + ['differed' => 0]);
            $row->answerrevision = $revision;
            $row->agrees = (int)$agrees;
            $row->differed = (int)($row->differed || !$agrees);
            $row->reason = \core_text::substr(trim(fix_utf8($reason)), 0, 255);
            $row->timemodified = self::now();
            isset($row->id) ? $DB->update_record('twostage_opinion', $row) : $DB->insert_record('twostage_opinion', $row);
            self::touch($team, true);
            return 'done';
        });
    }

    /**
     * Hands in on behalf of the team.
     *
     * @param activity $activity Activity.
     * @param int $teamid Team, membership already checked.
     * @param int $userid Who confirms.
     * @param string $window Name of the browser window.
     * @param int $revision Revision of the team the overview was made from.
     * @return string done, lease, conflict or over.
     */
    public static function hand_in(activity $activity, int $teamid, int $userid, string $window, int $revision): string {
        $status = locks::team($teamid, function () use ($activity, $teamid, $userid, $window, $revision) {
            global $DB;
            $team = $DB->get_record('twostage_team', ['id' => $teamid], '*', MUST_EXIST);
            if (in_array($team->state, [team_state::HANDEDIN, team_state::MARKED], true)) {
                return 'done';
            }
            if (!self::is_open($team)) {
                return 'over';
            }
            if ((int)$team->writerid !== $userid || $team->writerwindow !== $window) {
                return 'lease';
            }
            if ((int)$team->revision !== $revision) {
                return 'conflict';
            }
            self::finish($activity, $team, $userid);
            return 'done';
        });
        if ($status === 'done') {
            round_service::sync($activity);
        }
        return $status;
    }

    /**
     * Closes the answer sheet with what is saved and works out the mark. Needs the lock of the team.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Row of twostage_team.
     * @param int $userid Who did it, 0 for the server at the end of time.
     */
    public static function finish(activity $activity, stdClass $team, int $userid): void {
        global $DB;
        if (!$team->qubaid) {
            // Nobody has opened the page of this team. It hands in an empty sheet.
            sheet::create($activity, $team);
        }
        $quba = sheet::load($team);
        $quba->finish_all_questions(self::now());
        question_engine::save_questions_usage_by_activity($quba);
        foreach ($DB->get_records('twostage_answer', ['teamid' => $team->id]) as $answer) {
            if ($answer->status === 'info') {
                continue;
            }
            $qa = $quba->get_question_attempt((int)$answer->usageslot);
            $answer->summary = sheet::summary($qa);
            $answer->status = 'closed';
            $DB->update_record('twostage_answer', $answer);
        }
        $mark = marking_service::share($quba);
        self::touch($team, true, [
            'state' => $mark === null ? team_state::HANDEDIN : team_state::MARKED,
            'mark' => $mark,
            'handedinby' => $userid,
            'timehandedin' => self::now(),
            'writerid' => 0,
            'writerwindow' => '',
            'leaseuntil' => 0,
            'askedby' => 0,
        ]);
        if (!$team->rehearsal) {
            journal::add($activity->id(), (int)$team->id, $userid ? 'handedin' : 'timeover', '', $userid);
            \mod_twostage\event\team_handed_in::fire($activity, $team, $userid);
            \mod_twostage\completion\custom_completion::update($activity, team_service::members($team));
        }
    }

    /**
     * Whether answers of the team are accepted now.
     *
     * @param stdClass $team Row of twostage_team.
     * @return bool
     */
    public static function is_open(stdClass $team): bool {
        return $team->state === team_state::RUNNING && self::now() <= (int)$team->timeend + self::GRACE;
    }

    /**
     * Changes the row of a team. A new revision tells the other browsers that there is something to fetch.
     *
     * @param stdClass $team Row of twostage_team, gets the new values.
     * @param bool $visible Whether the others have to know.
     * @param array $values New values by column.
     */
    public static function touch(stdClass $team, bool $visible, array $values = []): void {
        global $DB;
        if ($visible) {
            $values['revision'] = (int)$team->revision + 1;
            $values['timemodified'] = self::now();
        }
        if (!$values) {
            return;
        }
        foreach ($values as $name => $value) {
            $team->$name = $value;
        }
        $DB->update_record('twostage_team', (object)(['id' => $team->id] + $values));
    }

    /**
     * What the browser gets back.
     *
     * @param string $status Result of the request.
     * @param stdClass $team Row of twostage_team.
     * @param stdClass $answer Row of twostage_answer.
     * @return array
     */
    private static function outcome(string $status, stdClass $team, stdClass $answer): array {
        return [
            'status' => $status,
            'revision' => (int)$answer->revision,
            'teamrevision' => (int)$team->revision,
            'summary' => (string)$answer->summary,
            'answerstatus' => $answer->status,
            'userid' => (int)$answer->userid,
            'time' => (int)$answer->timemodified,
        ];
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
