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
 * The page on which a team answers together.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use mod_twostage\local\activity;
use mod_twostage\local\display;
use mod_twostage\local\sheet;
use mod_twostage\local\team_news;
use question_usage_by_activity;
use stdClass;

/**
 * All questions in one page. The browser shows one of them at a time, so that changing it needs no network.
 */
final class team_page implements renderable, templatable {
    /** @var string[] Texts the script needs while there may be no network. {$a} becomes {a}. */
    private const TEXTS = [
        'types', 'typesyou', 'typesnobody', 'typesother', 'typing', 'agrees', 'differs', 'notyet', 'wrotethis', 'saved',
        'saving', 'unsaved', 'asks', 'asked', 'closesoon', 'closeverysoon', 'timeover', 'qstatus_empty', 'qstatus_partial',
        'qstatus_complete', 'qstatus_closed', 'qstatus_info', 'qdiffer', 'allanswered', 'openquestions', 'teamanswer',
        'noanswer', 'passedtoyou', 'handinlease', 'keyboardtaken', 'answerchanged', 'you',
    ];

    /** @var question_usage_by_activity Answer sheet. */
    private question_usage_by_activity $quba;

    /** @var stdClass[] Rows of twostage_answer in the order of the sheet. */
    private array $answers;

    /**
     * Loads the sheet.
     *
     * @param activity $activity Activity.
     * @param stdClass $team Fresh row of twostage_team with a sheet.
     * @param int $userid Person who opens the page.
     */
    public function __construct(
        /** @var activity Activity. */
        private readonly activity $activity,
        /** @var stdClass Team. */
        private readonly stdClass $team,
        /** @var int Person. */
        private readonly int $userid,
    ) {
        global $DB;
        $this->quba = sheet::load($team);
        $this->answers = $DB->get_records('twostage_answer', ['teamid' => $team->id], 'usageslot');
    }

    /**
     * Loads scripts and styles of the questions. Call it before the header is printed.
     */
    public function prepare_head(): void {
        foreach ($this->answers as $answer) {
            $this->quba->render_question_head_html($answer->usageslot);
        }
        \question_engine::initialise_js();
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $writes = (int)$this->team->writerid === $this->userid;
        $options = display::working($this->activity, $writes);
        $questions = [];
        $number = 0;
        $total = count(array_filter($this->answers, fn($answer) => $answer->status !== 'info'));
        foreach ($this->answers as $answer) {
            $info = $answer->status === 'info';
            $number += $info ? 0 : 1;
            $type = $this->quba->get_question($answer->usageslot)->get_type_name();
            $questions[] = [
                'slot' => (int)$answer->slot,
                'number' => $info ? 'i' : $number,
                'info' => $info,
                'title' => $info
                    ? get_string('qstatus_info', 'mod_twostage')
                    : get_string('questionof', 'mod_twostage', (object)['number' => $number, 'total' => $total]),
                'points' => $info ? '' : format_float($this->quba->get_question_max_mark($answer->usageslot), 2, true, true),
                'prefix' => $this->quba->get_field_prefix($answer->usageslot),
                'mirrored' => sheet::is_mirrored($type),
                // Without "info" of the question engine: number and mark stand above the question already.
                'html' => $this->quba->render_question($answer->usageslot, clone $options, $info ? 'i' : (string)$number),
            ];
        }
        return [
            'cmid' => (int)$this->activity->cm->id,
            'teamid' => (int)$this->team->id,
            'userid' => $this->userid,
            'name' => $this->team->name,
            'place' => $this->team->place,
            'rehearsal' => (bool)$this->team->rehearsal,
            'writes' => $writes,
            'questions' => $questions,
            'leave' => (new \moodle_url(
                $this->team->rehearsal ? '/mod/twostage/rehearse.php' : '/mod/twostage/view.php',
                ['id' => $this->activity->cm->id]
            ))->out(false),
            'news' => json_encode(
                team_news::get($this->activity, $this->team, $this->userid, ''),
                JSON_INVALID_UTF8_SUBSTITUTE
            ),
            'texts' => json_encode($this->texts()),
        ];
    }

    /**
     * Texts for the script, loaded with the page.
     *
     * @return string[]
     */
    private function texts(): array {
        $texts = [];
        foreach (self::TEXTS as $key) {
            $raw = get_string_manager()->load_component_strings('mod_twostage', current_language())[$key];
            $texts[$key] = preg_replace('/\{\$a\}/', '{a}', $raw);
        }
        return $texts;
    }
}
