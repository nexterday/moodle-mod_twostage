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
 * Fills a test site with a course, people, a quiz and answers.
 *
 * Only for a test site: php mod/twostage/tests/trial/seed.php --students=20 --questions=13 --password=...
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;

define('CLI_SCRIPT', true);

// The plugin may be a link to another folder, so the way to config.php starts at the called script.
require(dirname($_SERVER['argv'][0] ?? __FILE__) . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/question/format.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');

[$options] = cli_get_params([
    'students' => 20, 'questions' => 13, 'password' => '', 'course' => 'PHYS', 'writing' => 0, 'absent' => 0,
    'seed' => 1, 'attempts' => 1,
]);
if ($options['password'] === '') {
    cli_error('Choose a password for the people of the test site: --password=...');
}
raise_memory_limit(MEMORY_HUGE);
\core_php_time_limit::raise();
\core\session\manager::set_user(get_admin());
mt_srand((int)$options['seed']);

// People. Some names are long, written from right to left, or look like code.
$first = ['Maya', 'Jonas', 'Lea', 'Omar', 'Sofia', 'Ben', 'Aylin', 'Noah', 'Emma', 'Luca', 'Zoë', 'Mateo', '<b>Ann</b>', 'نور'];
$last = ['Roth', 'Keller', 'Brandt', 'Haddad', 'Meier', 'Costa', 'Yildiz', 'Novak', 'Frei', 'O\'Neill', 'von Hohenstein-Waldburg'];
$hash = hash_internal_user_password($options['password']);
$person = function (string $username, string $firstname, string $lastname) use ($hash, $CFG): int {
    global $DB;
    $id = $DB->get_field('user', 'id', ['username' => $username]);
    return $id ?: user_create_user((object)[
        'username' => $username, 'password' => $hash, 'firstname' => $firstname, 'lastname' => $lastname,
        'email' => $username . '@example.com', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
    ], false, false);
};

if ($old = $DB->get_record('course', ['shortname' => $options['course']])) {
    delete_course($old, false);
}
$course = create_course((object)[
    'fullname' => 'Physics & Engineering 1', 'shortname' => $options['course'],
    'category' => \core_course_category::get_default()->id,
    'enablecompletion' => 1, 'numsections' => 3, 'format' => 'topics',
]);
$enrol = enrol_get_plugin('manual');
$instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
// No welcome messages for invented people.
$DB->set_field('enrol', 'customint4', 0, ['id' => $instance->id]);
$instance->customint4 = 0;
$roles = $DB->get_records_menu('role', null, '', 'shortname, id');
$enrol->enrol_user($instance, $person('teacher', 'Dana', 'Weber'), $roles['editingteacher']);
$enrol->enrol_user($instance, $person('assistant', 'Tim', 'Aebi'), $roles['teacher']);
$groups = [];
for ($i = 1; $i <= 2; $i++) {
    $groups[] = groups_create_group((object)['courseid' => $course->id, 'name' => "Lab $i"]);
}
$students = [];
for ($i = 1; $i <= $options['students']; $i++) {
    $id = $person(sprintf('s%03d', $i), $first[$i % count($first)], $last[$i % count($last)]);
    $enrol->enrol_user($instance, $id, $roles['student']);
    groups_add_member($groups[$i % 2], $id);
    $students[] = $id;
}
groups_add_member($groups[1], $person('assistant', 'Tim', 'Aebi'));

// The quiz: results are shown after it has closed, as the team round needs it.
$phases = ['during' => 0, 'immediately' => 0, 'open' => 0, 'closed' => 1];
$review = [];
foreach ($phases as $phase => $value) {
    foreach (
        ['correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer', 'overallfeedback'] as $what
    ) {
        $review[$what . $phase] = $what === 'maxmarks' ? 1 : $value;
    }
    $review['attempt' . $phase] = 1;
}
$quiz = create_module((object)($review + [
    'modulename' => 'quiz', 'course' => $course->id, 'section' => 1, 'visible' => 1, 'name' => 'Midterm, part 1: alone',
    'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0], 'timeopen' => 0, 'timeclose' => 0,
    'timelimit' => 1800, 'overduehandling' => 'autosubmit', 'graceperiod' => 0, 'preferredbehaviour' => 'deferredfeedback',
    'attempts' => $options['attempts'], 'attemptonlast' => 0, 'grademethod' => QUIZ_GRADEHIGHEST, 'decimalpoints' => 2,
    'questiondecimalpoints' => -1, 'questionsperpage' => 5, 'shuffleanswers' => 1, 'sumgrades' => 0, 'grade' => 100,
    'quizpassword' => '', 'subnet' => '', 'browsersecurity' => '-', 'delay1' => 0, 'delay2' => 0, 'showuserpicture' => 0,
    'showblocks' => 0, 'navmethod' => 'free', 'cmidnumber' => '', 'groupmode' => 0, 'groupingid' => 0,
]));

// Questions from the file next to this one. The circuit is drawn here: battery, switch, resistor and lamp.
$image = imagecreatetruecolor(480, 320);
imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
$ink = imagecolorallocate($image, 45, 62, 96);
$paper = imagecolorallocate($image, 255, 255, 255);
imagesetthickness($image, 4);
imagerectangle($image, 30, 45, 450, 275, $ink);
imagefilledrectangle($image, 108, 40, 124, 50, $paper);
imageline($image, 106, 18, 106, 64, $ink);
imageline($image, 124, 30, 124, 58, $ink);
imagefilledrectangle($image, 312, 38, 372, 52, $paper);
imageline($image, 312, 45, 366, 20, $ink);
imagefilledellipse($image, 312, 45, 12, 12, $ink);
imagefilledellipse($image, 374, 45, 12, 12, $ink);
imagefilledrectangle($image, 75, 260, 155, 290, $paper);
imagerectangle($image, 75, 260, 155, 290, $ink);
imagefilledellipse($image, 343, 277, 48, 48, $ink);
imagefilledellipse($image, 343, 277, 40, 40, $paper);
imageline($image, 329, 263, 357, 291, $ink);
imageline($image, 357, 263, 329, 291, $ink);
ob_start();
imagepng($image);
$circuit = base64_encode(ob_get_clean());
$file = make_request_directory() . '/questions.xml';
file_put_contents($file, str_replace('{{IMAGE}}', $circuit, file_get_contents(__DIR__ . '/questions.xml')));
$context = context_module::instance($quiz->coursemodule);
$category = question_get_default_category($context->id, true);
$ids = [];
while (count($ids) < $options['questions']) {
    $format = new qformat_xml();
    $format->setContexts([$context]);
    $format->setCategory($category);
    $format->setCourse($course);
    $format->setFilename($file);
    $format->set_display_progress(false);
    ob_start();
    $done = $format->importpreprocess() && $format->importprocess();
    $output = ob_get_clean();
    if (!$done) {
        cli_error("The questions could not be imported: $output");
    }
    $ids = array_merge($ids, $format->questionids);
}
foreach (array_slice($ids, 0, $options['questions']) as $i => $id) {
    quiz_add_quiz_question($id, $quiz, intdiv($i, 5) + 1, 1);
}
quiz_settings::create($quiz->instance)->get_grade_calculator()->recompute_quiz_sumgrades();

// Answers of each person alone: about two of three right. The last ones are still writing or never came.
$count = count($students) - $options['absent'];
foreach (array_slice($students, 0, $count) as $number => $userid) {
    \core\session\manager::set_user($DB->get_record('user', ['id' => $userid]));
    $attempt = quiz_prepare_and_start_new_attempt(quiz_settings::create($quiz->instance, $userid), 1, null);
    $quba = question_engine::load_questions_usage_by_activity($attempt->uniqueid);
    foreach ($quba->get_slots() as $slot) {
        if (mt_rand(1, 100) <= 65) {
            $right = $quba->get_correct_response($slot);
            if ($right) {
                $quba->process_action($slot, $right);
            } else if ($quba->get_question($slot)->get_type_name() === 'essay') {
                $text = 'The energy grows with the square of the speed.';
                $quba->process_action($slot, ['answer' => $text, 'answerformat' => FORMAT_PLAIN]);
            }
        }
    }
    question_engine::save_questions_usage_by_activity($quba);
    if ($number < $count - $options['writing']) {
        $object = quiz_attempt::create($attempt->id);
        $object->process_submit(time(), false);
        $object->process_grade_submission(time());
    }
}
\core\session\manager::set_user(get_admin());
cli_writeln(json_encode([
    'course' => (int)$course->id, 'quiz' => (int)$quiz->instance, 'quizcm' => (int)$quiz->coursemodule,
    'students' => count($students), 'questions' => $options['questions'],
]));
