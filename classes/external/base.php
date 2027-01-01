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
 * What all services of the plugin have in common.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_twostage\local\access;
use mod_twostage\local\activity;
use mod_twostage\local\refusal;

/**
 * Opens an activity for a service, for students and for staff.
 */
abstract class base extends external_api {
    /**
     * Opens an activity for somebody who takes part.
     *
     * @param int $cmid Course module.
     * @return activity
     */
    protected static function participant(int $cmid): activity {
        global $USER;
        $activity = activity::from_cmid($cmid);
        self::validate_context($activity->context);
        require_capability('mod/twostage:participate', $activity->context);
        if (!access::is_participant($activity, (int)$USER->id)) {
            throw new refusal('notenrolled');
        }
        return $activity;
    }

    /**
     * Opens an activity for staff.
     *
     * @param int $cmid Course module.
     * @param string $capability End of the capability.
     * @return activity
     */
    protected static function staff(int $cmid, string $capability = 'conduct'): activity {
        $activity = activity::from_cmid($cmid);
        self::validate_context($activity->context);
        access::require_staff($activity, $capability);
        return $activity;
    }

    /**
     * Parameters of a page that asks for news.
     *
     * @return external_function_parameters
     */
    protected static function page_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'version' => new external_value(PARAM_ALPHANUM, 'Version the page shows already', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * A piece of a page, sent only when it has changed.
     *
     * @param string $template Name of the template.
     * @param array $data Data for the template.
     * @param string $version Version the page shows already.
     * @param string $url Page to go to, empty to stay.
     * @return array
     */
    protected static function piece(string $template, array $data, string $version, string $url = ''): array {
        global $OUTPUT;
        $new = sha1(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
        return [
            'version' => $new,
            'html' => $new === $version ? '' : $OUTPUT->render_from_template($template, $data),
            'url' => $url,
            'now' => \core\di::get(\core\clock::class)->time(),
        ];
    }

    /**
     * Description of a piece.
     *
     * @return external_single_structure
     */
    protected static function piece_returns(): external_single_structure {
        return new external_single_structure([
            'version' => new external_value(PARAM_ALPHANUM, 'Version of the content'),
            'html' => new external_value(PARAM_RAW, 'Content, empty if nothing has changed'),
            'url' => new external_value(PARAM_URL, 'Page to go to, empty to stay'),
            'now' => new external_value(PARAM_INT, 'Time of the server'),
        ]);
    }
}
