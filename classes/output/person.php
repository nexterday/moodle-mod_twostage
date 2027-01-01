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
 * How a person is shown.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\output;

use stdClass;

/**
 * Name and initials of people, the same everywhere.
 */
final class person {
    /**
     * Name and initials.
     *
     * @param stdClass $user User with the fields of the name.
     * @param \context $context Context for the right to see full names.
     * @return array With id, name and initials, not escaped.
     */
    public static function export(stdClass $user, \context $context): array {
        return [
            'id' => (int)$user->id,
            'name' => fullname($user, has_capability('moodle/site:viewfullnames', $context)),
            'initials' => \core_text::strtoupper(
                \core_text::substr(self::letters($user->firstname), 0, 1) . \core_text::substr(self::letters($user->lastname), 0, 1)
            ),
        ];
    }

    /**
     * Letters and digits of a name.
     *
     * @param string $name Name.
     * @return string
     */
    private static function letters(string $name): string {
        return (string)preg_replace('/[^\p{L}\p{N}]+/u', '', strip_tags($name));
    }

    /**
     * People of the site by their ids, whether they are still enrolled or not.
     *
     * @param int[] $userids Ids.
     * @return stdClass[] By id. Deleted people are left out.
     */
    public static function load(array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        $fields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
        [$in, $params] = $DB->get_in_or_equal(array_unique($userids));
        return $DB->get_records_select('user', "deleted = 0 AND id $in", $params, '', 'id, ' . $fields);
    }
}
