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
 * Tests for the page on which a team answers together.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\external;

use core_external\external_api;
use mod_twostage\local\round_service;
use mod_twostage\local\team_state;
use mod_twostage\output\team_page;
use mod_twostage\tests\round_testcase;

/**
 * Services of the page, the page itself, the clock for staff and the task.
 *
 * @covers \mod_twostage\external\team_base
 * @covers \mod_twostage\external\get_team_state
 * @covers \mod_twostage\external\save_answer
 * @covers \mod_twostage\external\keyboard
 * @covers \mod_twostage\external\set_opinion
 * @covers \mod_twostage\external\hand_in
 * @covers \mod_twostage\external\conduct
 * @covers \mod_twostage\local\team_news
 * @covers \mod_twostage\output\team_page
 * @covers \mod_twostage\task\tidy
 */
#[\PHPUnit\Framework\Attributes\CoversClass(team_base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_team_state::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(save_answer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(keyboard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(set_opinion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(hand_in::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(conduct::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_twostage\local\team_news::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(team_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_twostage\task\tidy::class)]
final class team_page_test extends round_testcase {
    /**
     * Calls a service the way a browser does.
     *
     * @param string $name Service.
     * @param array $args Arguments.
     * @return array Reply with error, data and exception.
     */
    private function call(string $name, array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function('mod_twostage_' . $name, $args, true);
    }

    /**
     * Calls a service and expects an answer.
     *
     * @param string $name Service.
     * @param array $args Arguments.
     * @return array Data.
     */
    private function data(string $name, array $args): array {
        $reply = $this->call($name, $args);
        $this->assertFalse($reply['error'], $name . ': ' . json_encode($reply['exception'] ?? ''));
        return $reply['data'];
    }

    /**
     * Fields as the browser sends them.
     *
     * @param array $fields Values by name.
     * @return array[]
     */
    private function pairs(array $fields): array {
        return array_map(fn($name, $value) => ['name' => $name, 'value' => (string)$value], array_keys($fields), $fields);
    }

    /**
     * A whole round: take the keyboard, save, see it, disagree, pass on, hand in.
     */
    public function test_round(): void {
        [$activity, $team] = $this->running();
        $ids = ['cmid' => $activity->cm->id, 'teamid' => $team->id];
        $one = $ids + ['window' => 'one'];
        $two = $ids + ['window' => 'two'];
        $this->setUser($this->students[0]);
        $this->assertSame('done', $this->data('keyboard', $one + ['action' => 'take'])['status']);
        $news = $this->data('get_team_state', $one);
        $this->assertTrue($news['mine']);
        $this->assertCount(3, $news['members']);
        $save = $one + [
            'requestid' => 'r1', 'slot' => 1, 'base' => 0, 'fields' => $this->pairs($this->fields($this->row($team), 1)),
        ];
        $saved = $this->data('save_answer', $save);
        $this->assertSame('saved', $saved['status']);
        $this->assertSame($saved['revision'], $this->data('save_answer', $save)['revision']);

        $this->setUser($this->students[1]);
        $seen = $this->data('get_team_state', $two);
        $this->assertFalse($seen['mine']);
        $answer = array_column($seen['answers'], null, 'slot')[1];
        $this->assertSame($saved['revision'], $answer['revision']);
        $this->assertNotSame('', $answer['summary']);
        $same = $this->data('get_team_state', $two + ['known' => $seen['revision'], 'since' => $seen['now']]);
        $this->assertSame([false, [], []], [$same['changed'], $same['answers'], $same['members']]);
        $this->assertSame('lease', $this->data('save_answer', ['window' => 'two', 'requestid' => 'r2'] + $save)['status']);
        $opinion = $two + ['slot' => 1, 'revision' => $answer['revision'], 'agrees' => 0, 'reason' => '<b>p<0.05</b>'];
        $reply = $this->data('set_opinion', $opinion);
        $this->assertSame('<b>p<0.05</b>', $reply['news']['opinions'][0]['reason']);

        $this->setUser($this->students[0]);
        $pass = $one + ['action' => 'pass', 'touserid' => $this->students[1]->id];
        $this->assertSame('done', $this->data('keyboard', $pass)['status']);
        $revision = (int)$this->row($team)->revision;
        $this->assertSame('lease', $this->data('hand_in', $one + ['revision' => $revision])['status']);
        $this->setUser($this->students[1]);
        $this->assertTrue($this->data('get_team_state', $two)['mine']);
        $revision = (int)$this->row($team)->revision;
        $this->assertSame('done', $this->data('hand_in', $two + ['revision' => $revision])['status']);
        $this->assertSame(team_state::MARKED, $this->row($team)->state);
    }

    /**
     * Only members with a finished individual part reach a team, and nobody reaches another one.
     */
    public function test_strangers(): void {
        [$activity, $team] = $this->running();
        $ids = ['cmid' => $activity->cm->id, 'teamid' => $team->id, 'window' => 'w'];
        $calls = [
            'get_team_state' => $ids,
            'save_answer' => $ids + ['requestid' => 'x', 'slot' => 1, 'base' => 0, 'fields' => []],
            'keyboard' => $ids + ['action' => 'take'],
            'set_opinion' => $ids + ['slot' => 1, 'revision' => 1, 'agrees' => 1],
            'hand_in' => $ids + ['revision' => 1],
        ];
        $guest = $this->getDataGenerator()->create_user();
        foreach ([$this->students[3], $this->teacher, $guest] as $user) {
            $this->setUser($user);
            foreach ($calls as $name => $args) {
                $this->assertTrue($this->call($name, $args)['error'], $name);
            }
        }
        $this->assertSame((int)$team->revision, (int)$this->row($team)->revision);
    }

    /**
     * Too many fields and too long names are refused before anything is read.
     */
    public function test_limits(): void {
        [$activity, $team] = $this->running();
        $this->setUser($this->students[0]);
        $ids = ['cmid' => $activity->cm->id, 'teamid' => $team->id, 'slot' => 1, 'base' => 0];
        $many = $this->pairs(array_fill_keys(array_map(fn($i) => "f$i", range(1, 501)), 'x'));
        foreach ([['r', $many], [str_repeat('r', 41), []]] as [$requestid, $fields]) {
            $args = $ids + ['window' => 'w', 'requestid' => $requestid, 'fields' => $fields];
            $this->assertSame('refuse_toolong', $this->call('save_answer', $args)['exception']->errorcode);
        }
    }

    /**
     * The page holds every question once, and never says what is right.
     */
    public function test_page(): void {
        global $PAGE;
        [$activity, $team] = $this->running();
        $this->setUser($this->students[1]);
        $PAGE = new \moodle_page();
        $PAGE->set_url('/mod/twostage/team.php');
        $PAGE->set_cm($activity->cm);
        $output = $PAGE->get_renderer('core');
        $page = new team_page($activity, $this->row($team), (int)$this->students[1]->id);
        $page->prepare_head();
        $data = $page->export_for_template($output);
        $this->assertCount(count($this->questions), $data['questions']);
        $this->assertFalse($data['writes']);
        $texts = json_decode($data['texts'], true);
        $this->assertStringContainsString('{a}', $texts['saved']);
        $this->assertStringNotContainsString('$a', implode(' ', $texts));
        $html = $output->render_from_template('mod_twostage/team_page', $data);
        $this->assertStringContainsString('disabled', $data['questions'][0]['html']);
        foreach (['rightanswer', 'fa-check', 'correct"', 'specificfeedback', 'generalfeedback'] as $hint) {
            $this->assertStringNotContainsString($hint, $html, $hint);
        }
    }

    /**
     * Staff start, pause, go on, extend and end. What is open has to be confirmed.
     */
    public function test_conduct(): void {
        $this->world(3);
        $activity = $this->activity();
        $team = $this->team($activity, [0, 1]);
        $this->answer_alone($this->students[0]);
        $this->setUser($this->teacher);
        $args = ['cmid' => $activity->cm->id, 'groupid' => 0];
        $error = fn($more) => $this->call('conduct', $args + $more)['exception']->errorcode;
        $this->assertSame('refuse_open', $error(['action' => 'start']));
        $this->assertSame('refuse_nothing', $error(['action' => 'pause']));
        $this->assertSame('refuse_action', $error(['action' => 'dance']));
        $html = $this->data('conduct', $args + ['action' => 'start', 'confirmed' => 1])['html'];
        $this->assertStringContainsString('data-end="', $html);
        $this->assertSame(team_state::RUNNING, $this->row($team)->state);
        $this->data('conduct', $args + ['action' => 'pause', 'teamid' => $team->id]);
        $this->assertSame(team_state::PAUSED, $this->row($team)->state);
        $this->data('conduct', $args + ['action' => 'resume']);
        $end = (int)$this->row($team)->timeend;
        $this->data('conduct', $args + ['action' => 'extend', 'minutes' => 5]);
        $this->assertSame($end + 300, (int)$this->row($team)->timeend);
        $this->data('conduct', $args + ['action' => 'end']);
        $this->assertSame(team_state::MARKED, $this->row($team)->state);
        $this->setUser($this->students[0]);
        $this->assertSame('nopermissions', $error(['action' => 'end']));
    }

    /**
     * The task hands in for teams nobody looks at any more.
     */
    public function test_tidy(): void {
        [$activity, $team] = $this->running();
        $task = new \mod_twostage\task\tidy();
        $this->assertNotEmpty($task->get_name());
        $task->execute();
        $this->assertSame(team_state::RUNNING, $this->row($team)->state);
        $this->mock_clock_with_frozen((int)$this->row($team)->timeend + 60);
        $task->execute();
        $this->assertSame(team_state::MARKED, $this->row($team)->state);
    }
}
