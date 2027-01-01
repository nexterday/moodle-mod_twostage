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
 * Creates two-stage exams, quizzes and teams for tests.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\activity;
use mod_twostage\local\team_state;

/**
 * Data generator.
 */
class mod_twostage_generator extends testing_module_generator {
    /**
     * Creates an activity. All places of the quiz are chosen unless the record names some.
     *
     * @param array|stdClass|null $record Settings; slots can hold a list of places.
     * @param array|null $options Options of the course module.
     * @return stdClass
     */
    public function create_instance($record = null, ?array $options = null) {
        global $DB;
        $record = (object)(array)$record;
        $slots = $record->slots ?? null;
        unset($record->slots);
        $defaults = [
            'preset' => 'exam',
            'behaviour' => 'deferredfeedback',
            'scoring' => activity::SCORING_TEAM,
            'weight' => 85,
            'neverworse' => 1,
            'basis' => 0,
            'grade' => 100,
            'timelimit' => 1800,
            'startmode' => 0,
            'teamsize' => 4,
            'reflection' => 0,
            'showright' => 1,
            'opinionnames' => 1,
        ];
        foreach ($defaults as $name => $value) {
            $record->$name ??= $value;
        }
        $instance = parent::create_instance($record, $options);
        $order = 0;
        foreach ($DB->get_records('quiz_slots', ['quizid' => $instance->quizid], 'slot') as $place) {
            if ($slots === null || in_array((int)$place->slot, $slots, true)) {
                $DB->insert_record('twostage_question', (object)[
                    'twostageid' => $instance->id,
                    'slot' => $place->slot,
                    'sortorder' => ++$order,
                    'maxmark' => $place->maxmark,
                ]);
            }
        }
        return $instance;
    }

    /**
     * Creates a team.
     *
     * @param array $record twostageid, users (ids), and any column of twostage_team.
     * @return stdClass
     */
    public function create_team(array $record): stdClass {
        global $DB;
        $users = $record['users'] ?? [];
        unset($record['users']);
        $now = \core\di::get(\core\clock::class)->time();
        $team = (object)($record + [
            'name' => 'Team ' . (1 + $DB->count_records('twostage_team', ['twostageid' => $record['twostageid']])),
            'place' => '',
            'code' => '',
            'origin' => 'hand',
            'state' => team_state::FORMED,
            'writerwindow' => '',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $team->id = $DB->insert_record('twostage_team', $team);
        foreach ($users as $userid) {
            $DB->insert_record('twostage_member', (object)[
                'twostageid' => $team->twostageid,
                'userid' => $userid,
                'teamid' => $team->id,
                'present' => 1,
                'excusereason' => '',
                'timejoined' => $now,
            ]);
        }
        \mod_twostage\local\round_service::sync(activity::from_id((int)$team->twostageid));
        return $DB->get_record('twostage_team', ['id' => $team->id], '*', MUST_EXIST);
    }
}
