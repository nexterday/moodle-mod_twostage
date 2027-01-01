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
 * Tests for the functions Moodle calls.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage;

use mod_twostage\local\activity;
use mod_twostage\tests\round_testcase;

/**
 * Creating, changing and deleting an activity, and its texts.
 *
 * @covers ::twostage_delete_instance
 * @covers ::twostage_update_instance
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('twostage_delete_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('twostage_update_instance')]
final class lib_test extends round_testcase {
    /**
     * Nothing is left after deleting, and the quiz is untouched.
     */
    public function test_delete(): void {
        global $DB;
        [$activity] = $this->running();
        $attempts = $DB->count_records('question_attempts');
        $this->assertSame(3, $DB->count_records('question_usages', ['component' => 'mod_twostage']) * 3);
        $this->delete_module((int)$activity->cm->id);
        foreach ($DB->get_tables() as $table) {
            if (str_starts_with($table, 'twostage')) {
                $this->assertSame(0, $DB->count_records($table), $table);
            }
        }
        $this->assertSame(0, $DB->count_records('question_usages', ['component' => 'mod_twostage']));
        $this->assertSame($attempts - 3, $DB->count_records('question_attempts'));
        $this->assertSame(4, $DB->count_records('quiz_attempts'));
    }

    /**
     * Saving the settings does not touch the state of a running round.
     */
    public function test_update_keeps_the_state(): void {
        [$activity] = $this->running();
        $data = (object)((array)$activity->record + ['instance' => $activity->id()]);
        $data->name = 'New name';
        $data->state = activity::SETUP;
        twostage_update_instance($data);
        $activity->refresh();
        $this->assertSame('New name', $activity->record->name);
        $this->assertSame(activity::RUNNING, $activity->record->state);
    }

    /**
     * Every text that is asked for exists.
     */
    public function test_texts_exist(): void {
        global $CFG;
        $root = \core_component::get_component_directory('mod_twostage');
        $strings = get_string_manager();
        $missing = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if (!preg_match('/\.(php|js|mustache)$/', $path) || preg_match('~^(tests|amd/build|lang)/~', $path)) {
                continue;
            }
            $code = file_get_contents($file->getPathname());
            preg_match_all("/get_strings?\(\s*'([a-z0-9_:]+)',\s*'mod_twostage'/", $code, $php);
            preg_match_all('/\{\{#(?:str|cleanstr)\}\}\s*([a-z0-9_:]+)\s*,\s*mod_twostage/', $code, $mustache);
            preg_match_all("/new refusal\('([a-z]+)'/", $code, $refusals);
            preg_match_all("/(?:addHelpButton\('\w+', ')([a-z_]+)', 'mod_twostage'/", $code, $help);
            $keys = array_merge(
                $php[1],
                $mustache[1],
                array_map(fn($key) => 'refuse_' . $key, $refusals[1]),
                array_map(fn($key) => $key . '_help', $help[1])
            );
            // Texts of Moodle itself can disappear with a new version.
            $pattern = "/get_string\(\s*'([a-z0-9_:]+)'(?:,\s*'((?!mod_twostage')[a-z_]+)')?\s*\)/";
            preg_match_all($pattern, $code, $core, PREG_SET_ORDER);
            foreach ($core as $match) {
                if (!$strings->string_exists($match[1], $match[2] ?? 'moodle')) {
                    $missing[] = "$path: {$match[1]}, " . ($match[2] ?? 'moodle');
                }
            }
            foreach ($keys as $key) {
                if (!$strings->string_exists($key, 'mod_twostage')) {
                    $missing[] = "$path: $key";
                }
            }
        }
        $this->assertSame([], $missing);
    }
}
