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
 * Many processes type into the same answer sheet at the same moment.
 *
 * Checks that no confirmed answer is lost and no refused one is stored. Needs the course of seed.php:
 * php mod/twostage/tests/trial/parallel.php --people=6 --seconds=20
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\activity;
use mod_twostage\local\answer_service;
use mod_twostage\local\refusal;
use mod_twostage\local\round_service;
use mod_twostage\local\sheet;

define('CLI_SCRIPT', true);

require(dirname($_SERVER['argv'][0] ?? __FILE__) . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');

[$options] = cli_get_params([
    'people' => 6, 'seconds' => 20, 'course' => 'PHYS', 'worker' => 0, 'team' => 0, 'user' => 0, 'until' => 0,
]);

if ($options['worker']) {
    // One person: takes the keyboard when it is free, saves a few times, gives it back. Prints every confirmed save.
    $team = $DB->get_record('twostage_team', ['id' => $options['team']], '*', MUST_EXIST);
    $activity = activity::from_id((int)$team->twostageid);
    $userid = (int)$options['user'];
    \core\session\manager::set_user($DB->get_record('user', ['id' => $userid]));
    $window = 'p' . getmypid();
    $answers = array_values($DB->get_records_select('twostage_answer', "teamid = ? AND status <> 'info'", [$team->id]));
    $text = $DB->get_records_sql_menu(
        "SELECT a.slot, a.usageslot FROM {twostage_answer} a JOIN {question} q ON q.id = a.questionid
          WHERE a.teamid = ? AND q.qtype = 'shortanswer'",
        [$team->id]
    );
    $slot = (int)array_key_first($text);
    $prefix = "q{$team->qubaid}:{$text[$slot]}_";
    $number = 0;
    while (microtime(true) < $options['until']) {
        try {
            if (answer_service::keyboard($activity, (int)$team->id, $userid, $window, 'take') !== 'done') {
                // Somebody without the keyboard tries to save anyway. This must never get through.
                $base = (int)$DB->get_field('twostage_answer', 'revision', ['teamid' => $team->id, 'slot' => $slot]);
                $fields = [$prefix . 'answer' => 'FORBIDDEN'];
                $result = answer_service::save($activity, (int)$team->id, $userid, 'x', uniqid(), $slot, $base, $fields);
                echo $result['status'] === 'saved' ? "BROKEN\n" : "refused\n";
                usleep(mt_rand(5000, 60000));
                continue;
            }
            for ($i = 0; $i < 3; $i++) {
                $base = (int)$DB->get_field('twostage_answer', 'revision', ['teamid' => $team->id, 'slot' => $slot]);
                $value = "$window-" . ++$number;
                $fields = [$prefix . 'answer' => $value];
                $result = answer_service::save($activity, (int)$team->id, $userid, $window, uniqid(), $slot, $base, $fields);
                echo $result['status'] === 'saved' ? "saved {$result['revision']} $value\n" : "other {$result['status']}\n";
            }
            answer_service::keyboard($activity, (int)$team->id, $userid, $window, 'free');
        } catch (refusal $e) {
            echo "busy\n";
        }
    }
    exit(0);
}

$course = $DB->get_record('course', ['shortname' => $options['course']], '*', MUST_EXIST);
\core\session\manager::set_user(get_admin());
$quizid = $DB->get_field('quiz', 'id', ['course' => $course->id], IGNORE_MULTIPLE);
$module = create_module((object)[
    'modulename' => 'twostage', 'course' => $course->id, 'section' => 1, 'visible' => 1, 'name' => 'Parallel typing',
    'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0], 'quizid' => $quizid, 'preset' => 'exam',
    'behaviour' => 'deferredfeedback', 'cmidnumber' => '', 'groupmode' => 0, 'groupingid' => 0,
]);
$activity = activity::from_id((int)$module->instance);
foreach ($DB->get_records('quiz_slots', ['quizid' => $quizid], 'slot') as $place) {
    $DB->insert_record('twostage_question', (object)[
        'twostageid' => $activity->id(), 'slot' => $place->slot, 'sortorder' => $place->slot, 'maxmark' => $place->maxmark,
    ]);
}
$now = time();
$teamid = $DB->insert_record('twostage_team', (object)[
    'twostageid' => $activity->id(), 'name' => 'T', 'place' => '', 'code' => '', 'origin' => 'hand', 'state' => 'formed',
    'writerwindow' => '', 'timecreated' => $now, 'timemodified' => $now,
]);
$people = $DB->get_fieldset_sql(
    "SELECT userid FROM {quiz_attempts} WHERE quiz = ? AND state = 'finished' ORDER BY id",
    [$quizid]
);
$people = array_slice($people, 0, $options['people']);
foreach ($people as $userid) {
    $DB->insert_record('twostage_member', (object)[
        'twostageid' => $activity->id(), 'userid' => $userid, 'teamid' => $teamid, 'present' => 1, 'excusereason' => '',
        'timejoined' => $now,
    ]);
}
$team = round_service::prepare($activity, $DB->get_record('twostage_team', ['id' => $teamid]));
round_service::start($activity, [$team]);

$until = microtime(true) + $options['seconds'];
$running = [];
foreach ($people as $userid) {
    $command = [PHP_BINARY, $_SERVER['argv'][0], '--worker=1', "--team=$teamid", "--user=$userid", "--until=$until"];
    $running[] = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $outputs[] = $pipes[1];
    $errors[] = $pipes[2];
}
$lines = [];
foreach ($running as $i => $process) {
    $lines = array_merge($lines, explode("\n", trim(stream_get_contents($outputs[$i]))));
    fwrite(STDERR, stream_get_contents($errors[$i]));
    proc_close($process);
}
$saved = [];
$counts = [];
foreach ($lines as $line) {
    $parts = explode(' ', $line);
    $counts[$parts[0]] = ($counts[$parts[0]] ?? 0) + 1;
    if ($parts[0] === 'saved') {
        $saved[(int)$parts[1]][] = $parts[2];
    }
}
ksort($saved);
$slots = $DB->get_records_select('twostage_answer', 'teamid = ? AND revision > 0', [$teamid]);
$answer = reset($slots);
$quba = sheet::load($DB->get_record('twostage_team', ['id' => $teamid]));
$stored = $quba->get_question_attempt((int)$answer->usageslot)->get_last_qt_var('answer');
$good = empty($counts['BROKEN'])
    && array_keys($saved) === range(1, count($saved))
    && max(array_map('count', $saved)) === 1
    && (int)$answer->revision === count($saved)
    && end($saved)[0] === $stored;
cli_writeln(json_encode($counts) . ", last confirmed: " . end($saved)[0] . ", stored: $stored");
cli_writeln($good ? 'PASS: each confirmed save has its own revision, and the last one is what is stored.' : 'FAIL');
exit($good ? 0 : 1);
