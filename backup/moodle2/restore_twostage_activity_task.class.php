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
 * Restore of a two-stage exam.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/twostage/backup/moodle2/restore_twostage_stepslib.php');

/**
 * Steps of the restore.
 */
class restore_twostage_activity_task extends restore_activity_task {
    /**
     * No settings of its own.
     */
    protected function define_my_settings() {
    }

    /**
     * Steps.
     */
    protected function define_my_steps() {
        $this->add_step(new restore_twostage_activity_structure_step('twostage_structure', 'twostage.xml'));
    }

    /**
     * Texts with links.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [new restore_decode_content('twostage', ['intro'], 'twostage')];
    }

    /**
     * Links.
     *
     * @return restore_decode_rule[]
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule('TWOSTAGEVIEWBYID', '/mod/twostage/view.php?id=$1', 'course_module'),
            new restore_decode_rule('TWOSTAGEINDEX', '/mod/twostage/index.php?id=$1', 'course'),
        ];
    }

    /**
     * Entries of the log Moodle had before version 2.7. There are none.
     *
     * @return array
     */
    public static function define_restore_log_rules() {
        return [];
    }
}
