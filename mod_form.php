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
 * Settings of the activity.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_twostage\local\activity;
use mod_twostage\local\finding;
use mod_twostage\local\preset;
use mod_twostage\local\question_choice;
use mod_twostage\local\setup_check;
use mod_twostage\local\source_quiz;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Form with the settings: which quiz, which rules, what counts.
 *
 * Everything has a default, so a teacher only has to choose the quiz.
 */
class mod_twostage_mod_form extends moodleform_mod {
    /** @var int Results are shown when somebody presses the button. */
    private const RELEASE_BUTTON = 0;

    /** @var int Results are shown as soon as all teams have handed in. */
    private const RELEASE_AUTO = 1;

    /** @var int Results are shown at a date. */
    private const RELEASE_DATE = 2;

    /**
     * Builds the form.
     */
    public function definition() {
        global $PAGE;
        $mform = $this->_form;
        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->setDefault('name', get_string('modulename', 'mod_twostage'));
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $this->quiz_section();
        $this->preset_section();
        $this->marks_section();
        $this->round_section();
        $this->results_section();
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
        $PAGE->requires->js_call_amd('mod_twostage/setup', 'init');
    }

    /**
     * Whether the round has begun, so that quiz and rules are fixed.
     *
     * @return bool
     */
    private function is_fixed(): bool {
        return $this->_instance && !question_choice::is_open(activity::from_id((int)$this->_instance));
    }

    /**
     * The quiz, with what has to be changed in it.
     */
    private function quiz_section(): void {
        global $OUTPUT;
        $mform = $this->_form;
        $mform->addElement('header', 'quizhdr', get_string('quiz', 'mod_twostage'));
        $mform->setExpanded('quizhdr');
        $radios = [];
        $first = 0;
        foreach (get_fast_modinfo($this->get_course())->get_instances_of('quiz') as $cm) {
            $quiz = source_quiz::load((int)$cm->instance, (int)$cm->course);
            if (!$quiz || !has_capability('mod/quiz:viewreports', $cm->context)) {
                continue;
            }
            $findings = setup_check::quiz($quiz);
            $level = finding::worst($findings);
            $problems = array_filter($findings, fn($finding) => $finding->level !== finding::GOOD);
            $card = $OUTPUT->render_from_template('mod_twostage/quiz_choice', [
                'name' => $quiz->name(),
                'level' => $level,
                'levelname' => get_string('quizlevel_' . $level, 'mod_twostage'),
                'findings' => array_values(array_map(fn($finding) => $finding->export(), $problems)),
            ]);
            $radios[] = $mform->createElement('radio', 'quizid', '', $card, $cm->instance);
            if (!$first && $level === finding::GOOD) {
                $first = (int)$cm->instance;
            }
        }
        if (!$radios) {
            $mform->addElement('static', 'noquiz', '', $OUTPUT->notification(
                get_string('noquizzes', 'mod_twostage'),
                'info',
                false
            ));
            $mform->addElement('hidden', 'quizid', 0);
            $mform->setType('quizid', PARAM_INT);
            return;
        }
        $mform->addGroup($radios, 'twostagequiz', get_string('choose', 'mod_twostage'), '', false);
        $mform->setType('quizid', PARAM_INT);
        $mform->setDefault('quizid', $first);
        $mform->addHelpButton('twostagequiz', 'quiz', 'mod_twostage');
        if ($this->is_fixed()) {
            $mform->freeze('twostagequiz');
        }
    }

    /**
     * Three ways to run the team round.
     */
    private function preset_section(): void {
        global $OUTPUT;
        $mform = $this->_form;
        $mform->addElement('header', 'presethdr', get_string('preset', 'mod_twostage'));
        $mform->setExpanded('presethdr');
        $radios = [];
        foreach (preset::all() as $name => $settings) {
            $card = $OUTPUT->render_from_template('mod_twostage/preset_choice', [
                'name' => get_string('preset_' . $name, 'mod_twostage'),
                'text' => get_string('preset_' . $name . '_text', 'mod_twostage'),
                'example' => get_string('preset_' . $name . '_example', 'mod_twostage'),
            ]);
            $radios[] = $mform->createElement('radio', 'preset', '', $card, $name, [
                'data-twostage-scoring' => $settings['scoring'],
            ]);
        }
        $mform->addGroup($radios, 'twostagepreset', get_string('choose', 'mod_twostage'), '', false);
        $mform->setType('preset', PARAM_ALPHA);
        $mform->setDefault('preset', preset::TALK);
        if ($this->is_fixed()) {
            $mform->freeze('twostagepreset');
        }
    }

    /**
     * What counts.
     */
    private function marks_section(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'markshdr', get_string('marks', 'mod_twostage'));
        $mform->setExpanded('markshdr');
        $mform->addElement('select', 'scoring', get_string('scoring', 'mod_twostage'), [
            activity::SCORING_NONE => get_string('scoring_none', 'mod_twostage'),
            activity::SCORING_TEAM => get_string('scoring_team', 'mod_twostage'),
            activity::SCORING_COMBINED => get_string('scoring_combined', 'mod_twostage'),
        ]);
        $mform->addHelpButton('scoring', 'scoring', 'mod_twostage');
        $mform->setDefault('scoring', activity::SCORING_NONE);

        $mform->addElement('text', 'weight', get_string('weight', 'mod_twostage'), ['size' => 4, 'inputmode' => 'numeric']);
        $mform->setType('weight', PARAM_INT);
        $mform->setDefault('weight', 85);
        $mform->addHelpButton('weight', 'weight', 'mod_twostage');
        $mform->addElement('advcheckbox', 'neverworse', '', get_string('neverworse', 'mod_twostage'));
        $mform->setDefault('neverworse', 1);
        $mform->addElement('select', 'basis', get_string('basis', 'mod_twostage'), [
            0 => get_string('basis_whole', 'mod_twostage'),
            1 => get_string('basis_same', 'mod_twostage'),
        ]);
        $mform->addElement('static', 'example', get_string('example', 'mod_twostage'), html_writer::div(
            get_string('example_start', 'mod_twostage'),
            'twostage twostage-example',
            ['data-region' => 'twostage-example', 'aria-live' => 'polite']
        ));
        foreach (['weight', 'neverworse', 'basis', 'example'] as $name) {
            $mform->hideIf($name, 'scoring', 'neq', activity::SCORING_COMBINED);
        }
        $mform->addElement('text', 'grade', get_string('grademax', 'grades'), ['size' => 4, 'inputmode' => 'numeric']);
        $mform->setType('grade', PARAM_INT);
        $mform->setDefault('grade', 100);
        $mform->hideIf('grade', 'scoring', 'eq', activity::SCORING_NONE);
        $mform->addElement('float', 'gradepass', get_string('gradepass', 'grades'), ['size' => 4]);
        $mform->addHelpButton('gradepass', 'gradepass', 'grades');
        $mform->setDefault('gradepass', 0);
        $mform->hideIf('gradepass', 'scoring', 'eq', activity::SCORING_NONE);
    }

    /**
     * Time and teams.
     */
    private function round_section(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'roundhdr', get_string('teamround', 'mod_twostage'));
        $mform->setExpanded('roundhdr');
        $mform->addElement('duration', 'timelimit', get_string('timelimit', 'mod_twostage'), [
            'units' => [MINSECS, HOURSECS], 'defaultunit' => MINSECS,
        ]);
        $mform->setDefault('timelimit', 30 * MINSECS);
        $mform->addHelpButton('timelimit', 'timelimit', 'mod_twostage');
        $mform->addElement('select', 'teamsize', get_string('teamsize', 'mod_twostage'), array_combine(range(2, 8), range(2, 8)));
        $mform->setDefault('teamsize', 4);
        $mform->addElement('select', 'startmode', get_string('startmode', 'mod_twostage'), [
            0 => get_string('startmode_together', 'mod_twostage'),
            1 => get_string('startmode_single', 'mod_twostage'),
        ]);
        $mform->addHelpButton('startmode', 'startmode', 'mod_twostage');
        $mform->addElement('advcheckbox', 'opinionnames', get_string('opinions', 'mod_twostage'), get_string(
            'opinionnames',
            'mod_twostage'
        ));
        $mform->addHelpButton('opinionnames', 'opinionnames', 'mod_twostage');
    }

    /**
     * When and how students see their results.
     */
    private function results_section(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'resultshdr', get_string('results', 'mod_twostage'));
        $mform->addElement('select', 'releasemode', get_string('releasemode', 'mod_twostage'), [
            self::RELEASE_BUTTON => get_string('releasemode_button', 'mod_twostage'),
            self::RELEASE_AUTO => get_string('releasemode_auto', 'mod_twostage'),
            self::RELEASE_DATE => get_string('releasemode_date', 'mod_twostage'),
        ]);
        $mform->addHelpButton('releasemode', 'releasemode', 'mod_twostage');
        $mform->addElement('date_time_selector', 'releasedate', get_string('releasedate', 'mod_twostage'));
        $mform->setDefault('releasedate', strtotime('tomorrow 08:00', time()));
        $mform->hideIf('releasedate', 'releasemode', 'neq', self::RELEASE_DATE);
        $mform->addElement('advcheckbox', 'showright', get_string('showright', 'mod_twostage'));
        $mform->setDefault('showright', 1);
        $mform->addElement('select', 'reflection', get_string('reflection', 'mod_twostage'), [
            0 => get_string('no'),
            1 => get_string('reflection_private', 'mod_twostage'),
            2 => get_string('reflection_shared', 'mod_twostage'),
        ]);
        $mform->addHelpButton('reflection', 'reflection', 'mod_twostage');
    }

    /**
     * Adds the condition for completion.
     *
     * @return string[] Names of the elements.
     */
    public function add_completion_rules() {
        $name = 'completiontookpart' . $this->get_suffix();
        $this->_form->addElement('checkbox', $name, '', get_string('completiontookpart', 'mod_twostage'));
        return [$name];
    }

    /**
     * Whether a condition of this activity is chosen.
     *
     * @param array $data Values of the form.
     * @return bool
     */
    public function completion_rule_enabled($data) {
        return !empty($data['completiontookpart' . $this->get_suffix()]);
    }

    /**
     * Fills the two fields for the release from the one in the database.
     *
     * @param array $defaultvalues Values of the form.
     */
    public function data_preprocessing(&$defaultvalues) {
        $planned = (int)($defaultvalues['releasetime'] ?? 0);
        $defaultvalues['releasemode'] = match (true) {
            $planned === 0 => self::RELEASE_BUTTON,
            $planned === 1 => self::RELEASE_AUTO,
            default => self::RELEASE_DATE,
        };
        if ($planned > 1) {
            $defaultvalues['releasedate'] = $planned;
        }
    }

    /**
     * Turns the fields of the form into those of the database.
     *
     * @param stdClass $data Values of the form.
     */
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        $data->releasetime = match ((int)($data->releasemode ?? 0)) {
            self::RELEASE_AUTO => 1,
            self::RELEASE_DATE => (int)$data->releasedate,
            default => 0,
        };
        $name = 'completiontookpart' . $this->get_suffix();
        $completion = (int)($data->{'completion' . $this->get_suffix()} ?? COMPLETION_TRACKING_NONE);
        if (!empty($data->completionunlocked)) {
            $data->$name = (int)(!empty($data->$name) && $completion === COMPLETION_TRACKING_AUTOMATIC);
        }
    }

    /**
     * Checks the values.
     *
     * @param array $data Values.
     * @param array $files Files.
     * @return string[] Messages by field.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!$this->is_fixed()) {
            $quiz = source_quiz::load((int)($data['quizid'] ?? 0), (int)$this->get_course()->id);
            if (!$quiz || !has_capability('mod/quiz:viewreports', $quiz->context)) {
                $errors[$this->_form->elementExists('twostagequiz') ? 'twostagequiz' : 'noquiz'] =
                    get_string('choosequiz', 'mod_twostage');
            }
            if (!isset(preset::all()[$data['preset'] ?? ''])) {
                $errors['twostagepreset'] = get_string('required');
            }
        }
        if ((int)$data['scoring'] === activity::SCORING_COMBINED && ($data['weight'] < 1 || $data['weight'] > 99)) {
            $errors['weight'] = get_string('weight_range', 'mod_twostage');
        }
        if ((int)$data['scoring'] !== activity::SCORING_NONE && ($data['grade'] < 1 || $data['grade'] > 10000)) {
            $errors['grade'] = get_string('grade_range', 'mod_twostage');
        }
        if ($data['timelimit'] < MINSECS || $data['timelimit'] > 8 * HOURSECS) {
            $errors['timelimit'] = get_string('timelimit_range', 'mod_twostage');
        }
        return $errors;
    }
}
