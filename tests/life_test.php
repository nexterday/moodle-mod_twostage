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
 * Tests of backup, restore, reset, deletion, completion and privacy.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_twostage\completion\custom_completion;
use mod_twostage\local\activity;
use mod_twostage\local\life;
use mod_twostage\local\note_service;
use mod_twostage\local\result_service;
use mod_twostage\local\round_service;
use mod_twostage\local\sheet;
use mod_twostage\local\team_state;
use mod_twostage\privacy\provider;
use mod_twostage\tests\round_testcase;

/**
 * What happens to the data of an activity after the day of the exam.
 *
 * @covers \mod_twostage\local\life
 * @covers \mod_twostage\privacy\provider
 * @covers \mod_twostage\completion\custom_completion
 */
#[\PHPUnit\Framework\Attributes\CoversClass(life::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(custom_completion::class)]
final class life_test extends round_testcase {
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/completionlib.php');
    }

    /**
     * Saves the course and restores it as a new one.
     *
     * @param bool $users With user data.
     * @param callable|null $edit Gets the text of twostage.xml and returns the changed one.
     * @return activity The restored activity.
     */
    private function copy(bool $users = true, ?callable $edit = null): activity {
        global $CFG, $DB;
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $mode = $users ? \backup::MODE_GENERAL : \backup::MODE_IMPORT;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $mode,
            2
        );
        $backup->execute_plan();
        $name = $backup->get_backupid();
        $file = $backup->get_results()['backup_destination'] ?? null;
        $backup->destroy();
        if ($users) {
            $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($name));
        }
        if ($edit) {
            $path = glob(make_backup_temp_directory($name) . '/activities/twostage_*/twostage.xml')[0];
            file_put_contents($path, $edit(file_get_contents($path)));
        }
        $courseid = \restore_dbops::create_new_course('Copy', 'COPY' . random_string(5), $this->course->category);
        $restore = new \restore_controller(
            $name,
            $courseid,
            \backup::INTERACTIVE_NO,
            $mode,
            2,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        return activity::from_id((int)$DB->get_field('twostage', 'id', ['course' => $courseid], MUST_EXIST));
    }

    /**
     * Everything arrives, belongs to the copy, and a new calculation gives the same results.
     *
     * Moodle keeps the restore of question types in a static variable, so each of these tests needs its own process.
     *
     * @runInSeparateProcess
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_restore(): void {
        global $DB;
        [$activity, $team] = $this->ended(['reflection' => note_service::SHARED]);
        $this->setAdminUser();
        result_service::release($activity, 2);
        note_service::save($activity, (int)$this->students[0]->id, 'p<0.05 & <b>units</b>', note_service::SHARED);
        note_service::save($activity, (int)$this->students[1]->id, 'Only for me', note_service::OWN);
        $DB->insert_record('twostage_opinion', (object)[
            'teamid' => $team->id, 'userid' => $this->students[1]->id, 'slot' => 1, 'agrees' => 0, 'differed' => 1,
            'reason' => 'v<c',
        ]);
        $copy = $this->copy();

        $this->assertSame(activity::RELEASED, $copy->record->state);
        $this->assertNotEquals($this->quiz->id, $copy->record->quizid);
        $this->assertTrue($DB->record_exists('quiz', ['id' => $copy->record->quizid, 'course' => $copy->course->id]));
        $new = $DB->get_record('twostage_team', ['twostageid' => $copy->id()], '*', MUST_EXIST);
        $this->assertNotEquals($team->qubaid, $new->qubaid);
        $this->assertSame(team_state::MARKED, $new->state);
        $this->assertEquals(1, $new->mark);
        $quba = sheet::load($new);
        $this->assertEquals($copy->context->id, $quba->get_owning_context()->id);
        foreach ($DB->get_records('twostage_answer', ['teamid' => $new->id]) as $answer) {
            $this->assertEquals($quba->get_question_attempt($answer->usageslot)->get_question_id(), $answer->questionid);
        }
        $this->assertSame(['p<0.05 & <b>units</b>'], $DB->get_fieldset_select('twostage_note', 'note', 'twostageid = ?', [
            $copy->id(),
        ]));
        $this->assertSame('v<c', $DB->get_field('twostage_opinion', 'reason', ['teamid' => $new->id]));

        $fields = 'userid, individual, team, result, rule';
        $read = fn($id) => $DB->get_records('twostage_result', ['twostageid' => $id], 'userid', $fields);
        $this->assertEquals($read($activity->id()), $read($copy->id()));
        result_service::calculate($copy);
        $this->assertEquals($read($activity->id()), $read($copy->id()));
        $this->assertSame(0, $DB->count_records('twostage_result', ['twostageid' => $copy->id(), 'timetold' => 0]));
    }

    /**
     * Without user data the copy is ready for new students.
     */
    public function test_restore_without_users(): void {
        global $DB;
        [$activity] = $this->ended();
        $copy = $this->copy(false);
        $this->assertSame(activity::SETUP, $copy->record->state);
        $this->assertSame(0, $DB->count_records('twostage_team', ['twostageid' => $copy->id()]));
        $this->assertSame(
            $DB->count_records('twostage_question', ['twostageid' => $activity->id()]),
            $DB->count_records('twostage_question', ['twostageid' => $copy->id()])
        );
    }

    /**
     * A backup made in the middle of the round: the copy does not go on, and nothing that was saved is lost.
     *
     * Moodle keeps the restore of question types in a static variable, so each of these tests needs its own process.
     *
     * @runInSeparateProcess
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_restore_running(): void {
        global $DB;
        [$activity] = $this->running();
        $copy = $this->copy();
        $state = $DB->get_field('twostage_team', 'state', ['twostageid' => $copy->id()]);
        $this->assertContains($state, team_state::DONE);
        $this->assertSame(activity::ENDED, $copy->record->state);
        $activity->refresh();
        $this->assertSame(activity::RUNNING, $activity->record->state);
    }

    /**
     * Somebody has changed the file by hand.
     *
     * Moodle keeps the restore of question types in a static variable, so each of these tests needs its own process.
     *
     * @runInSeparateProcess
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_restore_edited(): void {
        global $DB;
        $this->ended();
        $copy = $this->copy(true, function (string $xml): string {
            $changes = [
                'weight' => '900', 'preset' => '../../config', 'behaviour' => 'evil', 'state' => 'hacked', 'rule' => 'nonsense',
                'grade' => '-5', 'timelimit' => '999999999', 'scoring' => '7', 'mark' => '40', 'result' => '5000',
            ];
            foreach ($changes as $name => $value) {
                $xml = preg_replace("~<$name>[^<]*</$name>~", "<$name>$value</$name>", $xml);
            }
            return $xml;
        });
        $record = $copy->record;
        $this->assertEquals([99, 'talk', 1, 8 * HOURSECS, 2], [
            $record->weight, $record->preset, $record->grade, $record->timelimit, $record->scoring,
        ]);
        $this->assertNotSame('evil', $record->behaviour);
        $this->assertNotSame('hacked', $record->state);
        $team = $DB->get_record('twostage_team', ['twostageid' => $copy->id()]);
        $this->assertSame(team_state::FORMED, $team->state);
        $this->assertLessThanOrEqual(1, $team->mark);
        $this->assertSame(0, $DB->count_records_select(
            'twostage_result',
            "twostageid = ? AND (result > 100 OR rule = 'nonsense')",
            [$copy->id()]
        ));
    }

    /**
     * A quiz of another course, named in an edited file, is not used.
     *
     * Moodle keeps the restore of question types in a static variable, so each of these tests needs its own process.
     *
     * @runInSeparateProcess
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_restore_foreign_quiz(): void {
        [$activity] = $this->ended();
        $other = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_module('quiz', ['course' => $other->id]);
        $copy = $this->copy(true, fn($xml) => preg_replace('~<quizid>\d+~', '<quizid>' . $foreign->id, $xml));
        $this->assertEquals(0, $copy->record->quizid);
        $this->assertNotEquals(0, $activity->record->quizid);
    }

    /**
     * Duplicating only this activity keeps the quiz of the same course.
     */
    public function test_duplicate(): void {
        global $DB;
        [$activity] = $this->ended();
        $this->setAdminUser();
        $actions = '\core_courseformat\local\cmactions';
        $cm = method_exists($actions, 'duplicate')
            ? (new $actions($this->course))->duplicate((int)$activity->cm->id)
            : duplicate_module($this->course, $activity->cm);
        $copy = activity::from_cmid((int)$cm->id);
        $this->assertEquals($this->quiz->id, $copy->record->quizid);
        $this->assertSame(activity::SETUP, $copy->record->state);
        $this->assertSame(0, $DB->count_records('twostage_member', ['twostageid' => $copy->id()]));
    }

    /**
     * A reset course has no teams, no results and no grades, but keeps its settings.
     */
    public function test_reset(): void {
        global $DB;
        [$activity, $team] = $this->ended(['releasetime' => 2000000000]);
        $this->setAdminUser();
        result_service::release($activity, 2);
        $grades = fn() => array_filter(array_column(
            grade_get_grades($this->course->id, 'mod', 'twostage', $activity->id(), $this->students[0]->id)->items[0]->grades,
            'grade'
        ), fn($grade) => $grade !== null);
        $this->assertNotEmpty($grades());
        $status = twostage_reset_userdata((object)[
            'courseid' => $this->course->id, 'reset_twostage' => 1, 'timeshift' => DAYSECS,
        ]);
        $this->assertCount(2, $status);
        $this->assertSame([], $grades());
        foreach (['team', 'member', 'result', 'note', 'log'] as $table) {
            $this->assertSame(0, $DB->count_records('twostage_' . $table, ['twostageid' => $activity->id()]), $table);
        }
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $team->qubaid]));
        $activity->refresh();
        $this->assertSame(activity::SETUP, $activity->record->state);
        $this->assertEquals(2000000000 + DAYSECS, $activity->record->releasetime);
        $this->assertTrue($DB->record_exists('twostage_question', ['twostageid' => $activity->id()]));
    }

    /**
     * Completion comes with the end of the round, only for people who were there.
     */
    public function test_completion(): void {
        global $CFG, $DB;
        $CFG->enablecompletion = 1;
        $this->world(4);
        $DB->set_field('course', 'enablecompletion', 1, ['id' => $this->course->id]);
        $this->course = get_course($this->course->id);
        $activity = $this->activity(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completiontookpart' => 1]);
        $team = $this->team($activity, [0, 1]);
        round_service::prepare($activity, $team);
        round_service::start($activity, [$team]);
        $state = fn($number) => (new custom_completion($activity->cm, (int)$this->students[$number]->id))
            ->get_state('completiontookpart');
        $stored = fn($number) => (int)(new \completion_info($this->course))
            ->get_data($activity->cm, false, $this->students[$number]->id)->completionstate;
        $this->assertSame(COMPLETION_INCOMPLETE, $state(0));
        round_service::end($activity, [$this->row($team)]);
        $this->assertSame(COMPLETION_COMPLETE, $state(0));
        $this->assertSame(COMPLETION_COMPLETE, $stored(0));
        $this->assertSame(COMPLETION_INCOMPLETE, $state(3));
        $this->assertSame(COMPLETION_INCOMPLETE, $stored(3));
        \mod_twostage\local\team_service::correct_part($activity, (int)$this->students[0]->id, 'no', '');
        $this->assertSame(COMPLETION_INCOMPLETE, $stored(0));
    }

    /**
     * Each column of the database is described or has a reason not to be, and each description exists.
     */
    public function test_metadata(): void {
        global $CFG;
        // About the activity or the team, not about a person.
        $technical = [
            'twostage' => '*',
            'twostage_question' => '*',
            'twostage_team' => '*',
            'twostage_answer' => ['teamid', 'slot', 'usageslot', 'questionid', 'revision', 'requestid', 'status'],
            'twostage_opinion' => ['teamid', 'answerrevision'],
        ];
        foreach (provider::get_metadata(new collection('mod_twostage'))->get_collection() as $item) {
            foreach ([$item->get_summary(), ...array_values($item->get_privacy_fields())] as $key) {
                $this->assertTrue(get_string_manager()->string_exists($key, 'mod_twostage'), $key);
            }
        }
        $xml = simplexml_load_file($CFG->dirroot . '/mod/twostage/db/install.xml');
        foreach ($xml->TABLES->TABLE as $table) {
            $name = (string)$table['NAME'];
            $known = [...(provider::COLUMNS[$name] ?? []), 'id', 'twostageid'];
            $rest = $technical[$name] ?? [];
            foreach ($table->FIELDS->FIELD as $field) {
                $column = (string)$field['NAME'];
                $ofperson = str_ends_with($column, 'by') || in_array($column, ['userid', 'ownerid', 'writerid'], true);
                $fine = in_array($column, $known, true) || (!$ofperson && ($rest === '*' || in_array($column, $rest, true)));
                $this->assertTrue($fine, "$name.$column");
            }
        }
    }

    /**
     * An export holds the own data, no name of others, and no result before the release.
     */
    public function test_export(): void {
        [$activity, $team] = $this->ended();
        $student = $this->students[0];
        $contexts = provider::get_contexts_for_userid((int)$student->id);
        $this->assertEquals([$activity->context->id], $contexts->get_contextids());
        $export = function () use ($activity, $student) {
            writer::reset();
            provider::export_user_data(new approved_contextlist($student, 'mod_twostage', [$activity->context->id]));
            return writer::with_context($activity->context)->get_data([]);
        };
        $data = $export();
        $this->assertSame($team->name, $data->person['team']);
        $this->assertObjectNotHasProperty('result', $data);

        $this->setAdminUser();
        result_service::release($activity, 2);
        $this->setUser($student);
        $data = $export();
        $this->assertEquals(100, $data->result['team']);
        $this->assertCount(3, $data->answers);
        $this->assertStringNotContainsString($this->students[1]->lastname, json_encode($data));
    }

    /**
     * Deleting a person keeps what the team has answered, without the person in it.
     */
    public function test_forget(): void {
        global $DB;
        [$activity, $team] = $this->ended();
        $gone = (int)$this->students[0]->id;
        $DB->set_field('twostage_answer', 'userid', $gone, ['teamid' => $team->id]);
        $DB->set_field('twostage_team', 'handedinby', $gone, ['id' => $team->id]);
        $DB->execute('UPDATE {question_attempt_steps} SET userid = ? WHERE questionattemptid IN (
            SELECT id FROM {question_attempts} WHERE questionusageid = ?)', [$gone, $team->qubaid]);
        $list = new userlist($activity->context, 'mod_twostage');
        provider::get_users_in_context($list);
        $this->assertContains($gone, $list->get_userids());

        provider::delete_data_for_users(new approved_userlist($activity->context, 'mod_twostage', [$gone]));
        $this->assertNotContains($activity->context->id, provider::get_contexts_for_userid($gone)->get_contextids());
        $this->assertSame(3, $DB->count_records('twostage_answer', ['teamid' => $team->id]));
        $this->assertEquals(1, $this->row($team)->mark);
        $this->assertSame(3, sheet::load($this->row($team))->question_count());
        $this->assertTrue($DB->record_exists('twostage_member', ['userid' => $this->students[1]->id]));

        $context = $activity->context;
        provider::delete_data_for_user(new approved_contextlist($this->students[1], 'mod_twostage', [$context->id]));
        $this->assertFalse($DB->record_exists('twostage_member', ['userid' => $this->students[1]->id]));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records('twostage_team', ['twostageid' => $activity->id()]));
    }
}
