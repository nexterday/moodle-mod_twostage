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
 * Backup of a two-stage exam.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/twostage/backup/moodle2/backup_twostage_stepslib.php');

/**
 * Steps of the backup.
 */
class backup_twostage_activity_task extends backup_activity_task {
    /**
     * No settings of its own.
     */
    protected function define_my_settings() {
    }

    /**
     * Steps.
     */
    protected function define_my_steps() {
        $this->add_step(new backup_twostage_activity_structure_step('twostage_structure', 'twostage.xml'));
        // Questions on the sheets of the teams have to be in the backup too.
        $this->add_step(new backup_calculate_question_categories('activity_question_categories'));
        $this->add_step(new backup_delete_temp_questions('clean_temp_questions'));
    }

    /**
     * Makes links to the activity independent of the site.
     *
     * @param string $content HTML.
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot . '/mod/twostage/', '/');
        $content = preg_replace('/' . $base . 'index\.php\?id=([0-9]+)/', '$@TWOSTAGEINDEX*$1@$', $content);
        return preg_replace('/' . $base . 'view\.php\?id=([0-9]+)/', '$@TWOSTAGEVIEWBYID*$1@$', $content);
    }
}
