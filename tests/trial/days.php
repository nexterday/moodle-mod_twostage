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
 * Whole exam days with everything that goes wrong on such a day, and a second calculation of all results.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\activity;
use mod_twostage\local\answer_service;
use mod_twostage\local\marking_service;
use mod_twostage\local\presence;
use mod_twostage\local\refusal;
use mod_twostage\local\result_service;
use mod_twostage\local\round_service;
use mod_twostage\local\sheet;
use mod_twostage\local\team_service;

define('CLI_SCRIPT', true);

require(dirname($_SERVER['argv'][0] ?? __FILE__) . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');

[$options] = cli_get_params(['course' => 'PHYS', 'days' => 10, 'seed' => 1, 'job' => '', 'keep' => 0]);

if ($options['job'] !== '') {
    // Saves one answer in a process of its own, which is killed from outside.
    $job = json_decode(base64_decode($options['job']));
    \core\session\manager::set_user($DB->get_record('user', ['id' => $job->user]));
    answer_service::save(
        activity::from_id($job->activity),
        $job->team,
        $job->user,
        $job->window,
        $job->request,
        $job->slot,
        $job->base,
        (array)$job->fields
    );
    exit(0);
}

// Deleted days are not kept, which would write a backup for each of them.
$CFG->forced_plugin_settings['tool_recyclebin'] = ['coursebinenable' => 0];
$admin = get_admin();
$course = $DB->get_record('course', ['shortname' => $options['course']], '*', MUST_EXIST);
$quiz = $DB->get_record_select('quiz', 'course = ?', [$course->id], '*', IGNORE_MULTIPLE);
$faults = [];
$sums = ['saved' => 0, 'sent twice' => 0, 'refused' => 0, 'killed' => 0, 'people' => 0, 'results' => 0];

// Says what is wrong, and goes on.
$check = function (bool $fine, string $text) use (&$faults, &$day): void {
    if (!$fine) {
        $faults[] = $text;
        cli_writeln("  day $day: $text");
    }
};
$become = fn(int $userid) => \core\session\manager::set_user($DB->get_record('user', ['id' => $userid]));

if (
    $DB->record_exists('grade_items', ['itemmodule' => 'quiz', 'iteminstance' => $quiz->id, 'hidden' => 1])
    || $DB->record_exists('quiz_attempts', ['quiz' => $quiz->id, 'state' => 'finished', 'sumgrades' => null])
) {
    // Then there is rightly no result, and nothing to compare.
    cli_error('The mark of the quiz has to be visible, and all its attempts have to be marked.');
}
// Result alone, straight from the tables of the quiz: the best finished attempt.
$alone = fn(): array => array_map(
    fn($row) => 100 * $row->best / $quiz->sumgrades,
    $DB->get_records_sql(
        "SELECT userid, MAX(sumgrades) AS best FROM {quiz_attempts}
          WHERE quiz = ? AND state = 'finished' AND preview = 0 GROUP BY userid",
        [$quiz->id]
    )
);

for ($day = 1; $day <= $options['days']; $day++) {
    mt_srand($options['seed'] * 1000 + $day);
    \core\session\manager::set_user($admin);
    $module = create_module((object)[
        'modulename' => 'twostage', 'course' => $course->id, 'section' => 1, 'visible' => 1, 'name' => "Exam day $day",
        'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0], 'quizid' => $quiz->id, 'preset' => 'exam',
        'scoring' => mt_rand(1, 2), 'weight' => [50, 80, 85, 100][mt_rand(0, 3)], 'neverworse' => mt_rand(0, 1),
        'timelimit' => 1800, 'grade' => [10, 100][mt_rand(0, 1)], 'cmidnumber' => '', 'groupmode' => 0, 'groupingid' => 0,
    ]);
    $activity = activity::from_id((int)$module->instance);
    $people = team_service::without_team($activity, 0, false);
    shuffle($people);

    // One is ill, one comes late, one is excused afterwards. The others form teams.
    [$ill, $late, $excused] = $people;
    team_service::set_person($activity, $ill, ['present' => presence::ABSENT]);
    team_service::draw($activity, 0, mt_rand(3, 5), false, (bool)mt_rand(0, 1));
    foreach ([$ill, $late] as $userid) {
        team_service::move($activity, $userid, 0);
    }
    $teams = $DB->get_records('twostage_team', ['twostageid' => $activity->id()]);
    foreach ($teams as $id => $team) {
        $teams[$id] = round_service::prepare($activity, $team);
    }
    $check(round_service::start($activity, array_values($teams)) === count($teams), 'not every team has started');
    $teams = $DB->get_records('twostage_team', ['twostageid' => $activity->id()]);

    // What each team should have at the end: place => share of the mark.
    $ledger = array_fill_keys(array_keys($teams), []);
    $took = [];
    $stored = fn($teamid, $slot) => $DB->get_record('twostage_answer', ['teamid' => $teamid, 'slot' => $slot], '*', MUST_EXIST);

    $answer = function (
        stdClass $team,
        int $userid,
        bool $kill = false
    ) use (
        $DB,
        $activity,
        $become,
        $check,
        $stored,
        &$ledger,
        &$sums
    ): void {
        $become($userid);
        $slots = $DB->get_fieldset_select('twostage_answer', 'slot', "teamid = ? AND status <> 'info'", [$team->id]);
        $slot = (int)$slots[array_rand($slots)];
        $quba = sheet::load($DB->get_record('twostage_team', ['id' => $team->id]));
        $row = $stored($team->id, $slot);
        $qa = $quba->get_question_attempt($row->usageslot);
        $right = $qa->get_correct_response();
        $share = 1.0;
        if (!$right) {
            $right = ['answer' => 'Twice the speed, four times the energy.', 'answerformat' => FORMAT_PLAIN];
            $share = null;
        } else if (in_array($qa->get_question()->get_type_name(), ['shortanswer', 'numerical'], true) && mt_rand(0, 2) === 0) {
            $right = ['answer' => '17'];
            $share = 0.0;
        }
        $fields = [$qa->get_control_field_name('sequencecheck') => $qa->get_sequence_check_count()];
        foreach ($right as $name => $value) {
            $fields[$qa->get_field_prefix() . $name] = (string)$value;
        }
        $window = "w$userid";
        $request = uniqid();
        $base = (int)$row->revision;
        if ($kill) {
            $job = base64_encode(json_encode([
                'activity' => $activity->id(), 'team' => (int)$team->id, 'user' => $userid, 'window' => $window,
                'request' => $request, 'slot' => $slot, 'base' => $base, 'fields' => $fields,
            ]));
            $process = proc_open([PHP_BINARY, $_SERVER['argv'][0], "--job=$job"], [1 => ['file', '/dev/null', 'w']], $pipes);
            usleep(mt_rand(50000, 450000));
            proc_terminate($process, 9);
            proc_close($process);
            $sums['killed']++;
        }
        $save = fn($base, $request) => answer_service::save(
            $activity,
            (int)$team->id,
            $userid,
            $window,
            $request,
            $slot,
            $base,
            $fields
        );
        $result = $save($base, $request);
        $check(in_array($result['status'], ['saved', 'same'], true), "answer refused: {$result['status']}");
        $ledger[$team->id][$slot] = $share;
        $sums['saved']++;
        if (mt_rand(0, 3) === 0) {
            // The reply was lost on the way, so the page sends it again.
            $again = $save($base, $request);
            $check($again['revision'] === $result['revision'], 'an answer sent twice counts twice');
            $sums['sent twice']++;
        }
    };

    $moments = mt_rand(20, 40);
    $pause = mt_rand(3, $moments - 3);
    $arrival = mt_rand(3, $moments - 3);
    for ($moment = 0; $moment < $moments; $moment++) {
        \core\session\manager::set_user($admin);
        $now = array_values($DB->get_records('twostage_team', ['twostageid' => $activity->id()]));
        if ($moment === $arrival) {
            team_service::move($activity, $late, (int)$now[0]->id);
        }
        if ($moment === 5) {
            round_service::extend($activity, [$now[count($now) - 1]], 10);
        }
        if ($moment === $pause) {
            round_service::pause($activity, $now);
            $members = team_service::members($now[0]);
            $become($members[0]);
            $row = $DB->get_record_select(
                'twostage_answer',
                "teamid = ? AND status <> 'info'",
                [$now[0]->id],
                '*',
                IGNORE_MULTIPLE
            );
            try {
                $reply = answer_service::save(
                    $activity,
                    (int)$now[0]->id,
                    $members[0],
                    'w' . $members[0],
                    uniqid(),
                    (int)$row->slot,
                    (int)$row->revision,
                    []
                );
                $check($reply['status'] !== 'saved', 'an answer was saved during the pause');
            } catch (refusal $e) {
                // Also fine: nothing was saved.
                unset($e);
            }
            $sums['refused']++;
            \core\session\manager::set_user($admin);
            round_service::resume($activity, $now);
        }
        $team = $now[array_rand($now)];
        $members = team_service::members($team);
        $userid = (int)$members[array_rand($members)];
        $become($userid);
        team_service::seen($activity, $userid, true);
        $took[$userid] = true;
        $DB->set_field('twostage_team', 'leaseuntil', 0, ['id' => $team->id]);
        answer_service::keyboard($activity, (int)$team->id, $userid, "w$userid", 'take');
        $answer($team, $userid, $moment % 8 === 7);
        // Somebody else of the team tries to save without the keyboard.
        $other = current(array_diff($members, [$userid]));
        if ($other) {
            $become((int)$other);
            $slot = (int)array_key_last($ledger[$team->id]);
            $row = $stored($team->id, $slot);
            $reply = answer_service::save(
                $activity,
                (int)$team->id,
                (int)$other,
                'x',
                uniqid(),
                $slot,
                (int)$row->revision,
                []
            );
            $check($reply['status'] !== 'saved', 'somebody without the keyboard has saved');
            $sums['refused']++;
        }
    }

    // Some hand in, for the others the time runs out.
    \core\session\manager::set_user($admin);
    foreach ($DB->get_records('twostage_team', ['twostageid' => $activity->id()]) as $team) {
        if (mt_rand(0, 1) && $team->writerid) {
            $become((int)$team->writerid);
            answer_service::hand_in(
                $activity,
                (int)$team->id,
                (int)$team->writerid,
                "w$team->writerid",
                (int)$team->revision
            );
        } else {
            $DB->set_field('twostage_team', 'timeend', time() - 60, ['id' => $team->id]);
            round_service::settle($activity, $DB->get_record('twostage_team', ['id' => $team->id]));
        }
    }
    \core\session\manager::set_user($admin);
    round_service::sync($activity);
    $activity->refresh();
    $check($activity->record->state === activity::ENDED, "the round is {$activity->record->state} after the end");

    // Essays are marked with half of the points. Then the answers in the sheet are compared with the ledger.
    $reached = [];
    foreach ($DB->get_records('twostage_team', ['twostageid' => $activity->id()]) as $team) {
        foreach (array_keys($ledger[$team->id], null, true) as $slot) {
            $qa = sheet::load($team)->get_question_attempt($stored($team->id, $slot)->usageslot);
            $prefix = $qa->get_field_prefix();
            $_POST = [
                'sesskey' => sesskey(),
                $prefix . '-mark' => (string)($qa->get_max_mark() / 2), $prefix . '-maxmark' => (string)$qa->get_max_mark(),
                $prefix . '-comment' => 'p<0.05', $prefix . '-commentformat' => FORMAT_HTML,
                $prefix . ':sequencecheck' => $qa->get_sequence_check_count(),
                $qa->get_control_field_name('sequencecheck') => $qa->get_sequence_check_count(),
                $prefix . '-comment:itemid' => file_get_unused_draft_itemid(),
            ];
            $_REQUEST = $_POST;
            $check(marking_service::save($activity, $team, $slot), 'an essay was not marked');
            $ledger[$team->id][$slot] = 0.5;
        }
        $quba = sheet::load($team);
        $sum = $max = 0;
        foreach ($DB->get_records('twostage_answer', ['teamid' => $team->id]) as $row) {
            $possible = $quba->get_question_max_mark($row->usageslot);
            $expected = ($ledger[$team->id][$row->slot] ?? 0) * $possible;
            $real = (float)$quba->get_question_mark($row->usageslot);
            $type = $quba->get_question($row->usageslot)->get_type_name();
            if ($type === 'ordering' && !isset($ledger[$team->id][$row->slot])) {
                // A list to be sorted has an order from the beginning. Moodle marks it, also in the quiz.
                $expected = $real;
            }
            $check(abs($expected - $real) < 0.0001, "team $team->id place $row->slot ($type): $real instead of $expected");
            $sum += $expected;
            $max += $possible;
        }
        $reached[$team->id] = 100 * $sum / $max;
    }

    // Afterwards one person is excused, and the mark of another one alone is changed without an event.
    team_service::correct_part($activity, $excused, 'excused', 'Was ill & left');
    $attempts = $DB->get_records('quiz_attempts', ['quiz' => $quiz->id, 'state' => 'finished']);
    $changed = $attempts[array_rand($attempts)];
    $DB->set_field('quiz_attempts', 'sumgrades', round($quiz->sumgrades * mt_rand(0, 100) / 100, 2), ['id' => $changed->id]);
    result_service::release($activity, (int)$admin->id);
    ob_start();
    (new \mod_twostage\task\recalculate())->execute();
    ob_end_clean();

    // The second calculation: only from the ledger, the quiz and the settings.
    $percent = $alone();
    $settings = $activity->record;
    $grades = grade_get_grades($course->id, 'mod', 'twostage', $activity->id(), $people)->items[0]->grades;
    $rows = $DB->get_records('twostage_result', ['twostageid' => $activity->id()], '', 'userid, result');
    foreach ($people as $userid) {
        $own = $percent[$userid] ?? null;
        $team = (int)$DB->get_field('twostage_member', 'teamid', ['twostageid' => $activity->id(), 'userid' => $userid]);
        if ($userid === $excused) {
            $expected = null;
        } else if (!isset($took[$userid])) {
            $expected = $own;
        } else if ((int)$settings->scoring === 1) {
            $expected = $reached[$team];
        } else {
            $expected = ($settings->weight * $own + (100 - $settings->weight) * $reached[$team]) / 100;
            $expected = $settings->neverworse ? max($own, $expected) : $expected;
        }
        $real = $rows[$userid]->result ?? null;
        $same = fn($a, $b, $limit) => ($a === null) === ($b === null) && abs((float)$a - (float)$b) < $limit;
        $check($same($expected, $real, 0.001), "person $userid: result " . json_encode([$real, $expected]));
        $grade = $grades[$userid]->grade ?? null;
        $points = $expected === null ? null : $expected * $settings->grade / 100;
        $check($same($points, $grade, 0.001), "person $userid: gradebook " . json_encode([$grade, $points]));
        $sums['results']++;
    }
    $DB->set_field('quiz_attempts', 'sumgrades', $changed->sumgrades, ['id' => $changed->id]);
    $sums['people'] += count($people);
    cli_writeln("day $day: " . count($teams) . ' teams, ' . count($took) . " people at work, scoring $settings->scoring, "
        . "weight $settings->weight, never worse $settings->neverworse");
    if (!$options['keep']) {
        ob_start();
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($course)->delete($module->coursemodule);
        } else {
            course_delete_module($module->coursemodule);
        }
        ob_end_clean();
    }
}
cli_writeln(json_encode($sums));
cli_writeln(count($faults) . ' faults');
exit($faults ? 1 : 0);
