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
 * One two-stage exam together with its course module, course and context.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_twostage\local;

use cm_info;
use context_module;
use stdClass;

/**
 * What nearly every function of the plugin needs about the activity, loaded once per request.
 */
final class activity {
    /** @var int No marks at all. */
    public const SCORING_NONE = 0;

    /** @var int The team round alone gives the grade. */
    public const SCORING_TEAM = 1;

    /** @var int Individual and team part are weighted. */
    public const SCORING_COMBINED = 2;

    /** @var string The round is being prepared, no team exists. */
    public const SETUP = 'setup';

    /** @var string Teams exist, nobody has started. */
    public const WAITING = 'waiting';

    /** @var string At least one team is answering. */
    public const RUNNING = 'running';

    /** @var string All teams that have started are paused or done. */
    public const PAUSED = 'paused';

    /** @var string All teams have handed in. */
    public const ENDED = 'ended';

    /** @var string Students may see the results. */
    public const RELEASED = 'released';

    /**
     * Keeps the parts together.
     *
     * @param stdClass $record Row of the table twostage.
     * @param cm_info $cm Course module.
     * @param stdClass $course Course.
     * @param context_module $context Context of the activity.
     */
    private function __construct(
        /** @var stdClass Row of the table twostage. */
        public stdClass $record,
        /** @var cm_info Course module. */
        public readonly cm_info $cm,
        /** @var stdClass Course. */
        public readonly stdClass $course,
        /** @var context_module Context of the activity. */
        public readonly context_module $context,
    ) {
    }

    /**
     * Loads an activity by its course module.
     *
     * @param int $cmid Course module id.
     * @return self
     */
    public static function from_cmid(int $cmid): self {
        global $DB;
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'twostage');
        $record = $DB->get_record('twostage', ['id' => $cm->instance], '*', MUST_EXIST);
        return new self($record, $cm, $course, context_module::instance($cm->id));
    }

    /**
     * Loads an activity by its instance id.
     *
     * @param int $id Id in the table twostage.
     * @return self
     */
    public static function from_id(int $id): self {
        global $DB;
        $record = $DB->get_record('twostage', ['id' => $id], '*', MUST_EXIST);
        [$course, $cm] = get_course_and_cm_from_instance($id, 'twostage', $record->course);
        return new self($record, $cm, $course, context_module::instance($cm->id));
    }

    /**
     * Id in the table twostage.
     *
     * @return int
     */
    public function id(): int {
        return (int)$this->record->id;
    }

    /**
     * Reads the row again, after somebody may have changed it.
     */
    public function refresh(): void {
        global $DB;
        $this->record = $DB->get_record('twostage', ['id' => $this->record->id], '*', MUST_EXIST);
    }

    /**
     * Name for plain text. Templates and JavaScript escape it once.
     *
     * @return string
     */
    public function name(): string {
        return format_string($this->record->name, true, ['context' => $this->context, 'escape' => false]);
    }

    /**
     * Whether the students may see results now, by button or by date.
     *
     * @return bool
     */
    public function is_released(): bool {
        $planned = (int)$this->record->releasetime;
        return (int)$this->record->timereleased > 0
            || ($planned > 0 && $planned <= \core\di::get(\core\clock::class)->time() && $this->record->state === self::ENDED);
    }
}
