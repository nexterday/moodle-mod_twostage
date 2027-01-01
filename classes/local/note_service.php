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
 * What changed the mind of a student, in the own words.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use stdClass;

/**
 * Notes of students. A note written for oneself stays private, even if the setting is changed later.
 */
final class note_service {
    /** @var int Students are not asked. */
    public const OFF = 0;

    /** @var int Only the student can read the note. */
    public const OWN = 1;

    /** @var int Staff can read it too. */
    public const SHARED = 2;

    /** @var int Longest note in characters. */
    public const LENGTH = 2000;

    /**
     * Note of a person.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @return stdClass|null Row of twostage_note.
     */
    public static function get(activity $activity, int $userid): ?stdClass {
        global $DB;
        return $DB->get_record('twostage_note', ['twostageid' => $activity->id(), 'userid' => $userid]) ?: null;
    }

    /**
     * Saves the note of a person, or deletes it if the text is empty.
     *
     * @param activity $activity Activity.
     * @param int $userid Person.
     * @param string $text Text.
     * @param int $mode Setting the person has seen when writing.
     */
    public static function save(activity $activity, int $userid, string $text, int $mode): void {
        global $DB;
        $setting = (int)$activity->record->reflection;
        if ($setting === self::OFF || !result_service::may_see($activity, $userid)) {
            throw new refusal('notopen');
        }
        $text = \core_text::substr(trim(fix_utf8($text)), 0, self::LENGTH);
        $conditions = ['twostageid' => $activity->id(), 'userid' => $userid];
        if ($text === '') {
            $DB->delete_records('twostage_note', $conditions);
            return;
        }
        locks::round($activity->id(), function () use ($conditions, $text, $setting, $mode, $DB) {
            $row = (object)($conditions + [
                'note' => $text,
                // Somebody who was told "only for you" is not surprised by a change of the setting in the meantime.
                'shared' => (int)($setting === self::SHARED && $mode === self::SHARED),
                'timemodified' => \core\di::get(\core\clock::class)->time(),
            ]);
            $row->id = $DB->get_field('twostage_note', 'id', $conditions);
            $row->id ? $DB->update_record('twostage_note', $row) : $DB->insert_record('twostage_note', $row);
        });
    }

    /**
     * Notes staff may read, of the people they may see.
     *
     * @param activity $activity Activity.
     * @param int $groupid Group, 0 for all visible ones.
     * @return array[] Each with user and note.
     */
    public static function shared(activity $activity, int $groupid): array {
        global $DB;
        $people = access::people($activity, $groupid);
        $list = [];
        $notes = $DB->get_records('twostage_note', ['twostageid' => $activity->id(), 'shared' => 1], 'timemodified DESC, id DESC');
        foreach ($notes as $note) {
            if (isset($people[$note->userid])) {
                $list[] = ['user' => $people[$note->userid], 'note' => $note->note];
            }
        }
        return $list;
    }
}
