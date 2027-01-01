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
 * Tests for what students and staff see after the release.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\output;

use mod_twostage\local\activity;
use mod_twostage\local\display;
use mod_twostage\local\figures;
use mod_twostage\local\note_service;
use mod_twostage\local\refusal;
use mod_twostage\local\result_service;
use mod_twostage\local\round_service;
use mod_twostage\local\sheet;
use mod_twostage\local\team_service;
use mod_twostage\tests\round_testcase;

/**
 * Own results, notes and figures, and above all who does not see them.
 *
 * @covers \mod_twostage\output\own_results
 * @covers \mod_twostage\output\question_figures
 * @covers \mod_twostage\output\waiting_room
 * @covers \mod_twostage\local\figures
 * @covers \mod_twostage\local\note_service
 * @covers \mod_twostage\local\display
 */
#[\PHPUnit\Framework\Attributes\CoversClass(own_results::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(question_figures::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(waiting_room::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(figures::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(note_service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(display::class)]
final class results_test extends round_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->preventResetByRollback();
    }

    /**
     * Results as the template gets them, after drawing them once.
     *
     * @param activity $activity Activity.
     * @param int $number Number of the student.
     * @return array
     */
    private function own(activity $activity, int $number): array {
        global $OUTPUT, $PAGE;
        $PAGE->set_url('/mod/twostage/view.php', ['id' => $activity->cm->id]);
        $data = (new own_results($activity, (int)$this->students[$number]->id))->export_for_template($OUTPUT);
        $html = $OUTPUT->render_from_template('mod_twostage/own_results', $data);
        $this->assertStringNotContainsString('[[', $html);
        return $data;
    }

    /**
     * Both answers side by side, and the right one only if that is set.
     */
    public function test_own_results(): void {
        global $DB;
        [$activity] = $this->ended();
        result_service::release($activity, 2);
        $data = $this->own($activity, 0);
        $this->assertSame('71.7 %', $data['result']);
        $this->assertSame('1', $data['changed']);
        $this->assertSame('right', $data['questions'][0]['ownmark']['look']);
        $this->assertNull($data['questions'][2]['ownmark'], 'No answer needs no second sign.');
        $this->assertSame(['right', 'right', 'right'], array_column(array_column($data['questions'], 'teammark'), 'look'));
        $this->assertSame('', $data['questions'][2]['own']);
        $this->assertSame('frog', $data['questions'][2]['right']);

        $activity->record->showright = 0;
        $this->assertSame(['', '', ''], array_column($this->own($activity, 0)['questions'], 'right'));

        // Somebody outside of every team sees the own result and nothing else.
        $alone = $this->own($activity, 3);
        $this->assertSame([], $alone['questions']);
        $this->assertNull($alone['sheeturl']);
        $this->assertSame('33.3 %', $alone['result']);

        // A member who did not take part does not get the answers of the team.
        $DB->set_field('twostage_member', 'tookpart', 0, ['userid' => $this->students[1]->id]);
        $this->assertSame([], $this->own($activity, 1)['questions']);
    }

    /**
     * Who may open the sheet of a team, and when.
     */
    public function test_access(): void {
        [$activity, $team] = $this->ended();
        $ids = array_map(fn($student) => (int)$student->id, $this->students);
        $this->setUser($this->students[0]);
        $this->assertNull(display::for_person($activity, $team, $ids[0]));
        $this->assertFalse(result_service::may_see($activity, $ids[0]));

        $this->setAdminUser();
        result_service::release($activity, 2);
        $this->setUser($this->students[0]);
        $this->assertNotNull(display::for_person($activity, $team, $ids[0]));
        $this->setUser($this->students[3]);
        $this->assertNull(display::for_person($activity, $team, $ids[3]));

        // The mark of the quiz is hidden again: nothing is left to see, pictures of the feedback included.
        $this->hide_quiz_marks(true);
        $this->setUser($this->students[0]);
        $this->assertNull(display::for_person($activity, $team, $ids[0]));
        global $OUTPUT;
        $room = new waiting_room($activity, $ids[0]);
        $this->assertSame('held', $room->export_for_template($OUTPUT)['state']);
        $this->assertSame('', $room->next_page());
        $this->hide_quiz_marks(false);
        $this->assertStringContainsString('view.php', (new waiting_room($activity, $ids[0]))->next_page());
    }

    /**
     * Somebody who can still answer the quiz does not find the right answers here.
     */
    public function test_late_quiz(): void {
        global $DB;
        [$activity] = $this->ended();
        $late = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        result_service::release($activity, 2);
        $this->assertFalse(result_service::may_see($activity, (int)$late->id));
        $DB->set_field('quiz', 'timeclose', time() - 10, ['id' => $this->quiz->id]);
        $activity = activity::from_id($activity->id());
        $this->assertTrue(result_service::may_see($activity, (int)$late->id));
    }

    /**
     * A note stays with the person unless the person was told that staff can read it.
     */
    public function test_notes(): void {
        [$activity] = $this->ended(['reflection' => note_service::OWN]);
        $ids = array_map(fn($student) => (int)$student->id, $this->students);
        try {
            note_service::save($activity, $ids[0], 'Too early', note_service::OWN);
            $this->fail('A note was saved before the release.');
        } catch (refusal $e) {
            $this->assertNull(note_service::get($activity, $ids[0]));
        }
        result_service::release($activity, 2);
        note_service::save($activity, $ids[0], ' p<0.05 & <b>more</b> ', note_service::OWN);
        $this->assertSame('p<0.05 & <b>more</b>', note_service::get($activity, $ids[0])->note);
        $activity->record->reflection = note_service::SHARED;
        // Written in a window that still said "only you".
        note_service::save($activity, $ids[1], 'Private', note_service::OWN);
        $this->assertSame([], note_service::shared($activity, 0));
        note_service::save($activity, $ids[1], str_repeat('x', 3000), note_service::SHARED);
        $shared = note_service::shared($activity, 0);
        $this->assertCount(1, $shared);
        $this->assertSame(note_service::LENGTH, strlen($shared[0]['note']));
        note_service::save($activity, $ids[1], '  ', note_service::SHARED);
        $this->assertNull(note_service::get($activity, $ids[1]));
    }

    /**
     * Figures count people who took part, and only if there are enough of them.
     */
    public function test_figures(): void {
        global $DB, $OUTPUT;
        [$few] = $this->ended();
        $this->assertTrue((new question_figures($few, 0))->export_for_template($OUTPUT)['few']);

        $this->world(6);
        foreach ($this->students as $i => $student) {
            $this->answer_alone($student, $i < 2 ? [1, 2] : [1]);
        }
        $activity = $this->activity();
        $teams = [$this->team($activity, [0, 2, 3]), $this->team($activity, [1, 4, 5])];
        foreach ($teams as $i => $team) {
            round_service::prepare($activity, $team);
            round_service::start($activity, [$team]);
            $quba = sheet::load($this->row($team));
            // Both teams have the first place wrong, one of them has the second right.
            $quba->process_action(1, ['answer' => $i ? 0 : 1]);
            if ($i) {
                $quba->process_action(2, $quba->get_correct_response(2));
            }
            \question_engine::save_questions_usage_by_activity($quba);
            $DB->insert_record('twostage_opinion', (object)[
                'teamid' => $team->id, 'userid' => $this->students[$i]->id, 'slot' => 2, 'agrees' => 0, 'differed' => 1,
                'reason' => 'Because <b>p<0.05</b>',
            ]);
            round_service::end($activity, [$team]);
        }
        $rows = array_column((new figures($activity, 0))->questions(), null, 'slot');
        $this->assertSame([2, 1, 6, 2], [$rows[2]->teams, $rows[2]->teamsright, $rows[2]->alone, $rows[2]->aloneright]);
        $this->assertSame([2, 1, 2], [$rows[2]->better, $rows[2]->worse, $rows[2]->differed]);
        $this->assertSame(3, (new figures($activity, 0))->questions()[0]->slot, 'Nobody had the third one right.');

        $data = (new question_figures($activity, 0))->export_for_template($OUTPUT);
        $second = array_column($data['questions'], null, 'number')[2];
        $this->assertSame([33, 50], [$second['alone'], $second['teams']]);
        $this->assertSame(fullname($this->students[0]), $second['reasons'][0]['name']);
        $html = $OUTPUT->render_from_template('mod_twostage/question_figures', $data);
        $this->assertStringContainsString('Because &lt;b&gt;p&lt;0.05&lt;/b&gt;', $html);

        $activity->record->opinionnames = 0;
        $data = (new question_figures($activity, 0))->export_for_template($OUTPUT);
        $second = array_column($data['questions'], null, 'number')[2];
        $this->assertSame(['', ''], array_column($second['reasons'], 'name'));
    }

    /**
     * Names and texts that look like code stay text on every page, and are not escaped twice.
     */
    public function test_names_that_look_like_code(): void {
        global $DB, $PAGE;
        $PAGE->set_url('/');
        [$activity, $team] = $this->running(['scoring' => activity::SCORING_TEAM, 'reflection' => note_service::SHARED]);
        $me = (int)$this->students[0]->id;
        $DB->update_record('user', (object)['id' => $me, 'firstname' => '<b>Ann</b>', 'lastname' => 'A & B']);
        $DB->update_record('twostage_team', (object)['id' => $team->id, 'name' => '<i>Ohm</i> & Co', 'place' => '<u>Row</u>']);
        $team = $this->row($team);
        $pages = [
            'waiting_state' => new waiting_room($activity, $me),
            'conduct_board' => new conduct_board($activity, 0),
            'screen_board' => new screen_board($activity, 0, true),
            'team_page' => new team_page($activity, $team, $me),
        ];
        $this->look_for_code($pages);
        team_service::seen($activity, $me, true);
        $this->hide_quiz_marks(false);
        round_service::end($activity, [$team]);
        $activity->refresh();
        result_service::release($activity, (int)$this->teacher->id);
        note_service::save($activity, $me, 'p<0.05 & <script>alert(1)</script>', note_service::SHARED);
        $activity->refresh();
        $this->look_for_code([
            'result_list' => new result_list($activity, 0),
            'own_results' => new own_results($activity, $me),
            'mark_page' => new mark_page($activity, 0, true),
        ]);
    }

    /**
     * Draws pages and looks for code from names.
     *
     * @param \core\output\templatable[] $pages Template => page.
     */
    private function look_for_code(array $pages): void {
        global $OUTPUT;
        foreach ($pages as $template => $page) {
            $html = $OUTPUT->render_from_template('mod_twostage/' . $template, $page->export_for_template($OUTPUT));
            foreach (['<b>Ann', '<i>Ohm', '<u>Row', '<script>alert', '&amp;amp;', '&amp;lt;'] as $code) {
                $this->assertStringNotContainsString($code, $html, $template);
            }
        }
    }
}
