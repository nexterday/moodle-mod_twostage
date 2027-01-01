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
 * Texts in English.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['basis'] = 'Result alone is taken from';
$string['basis_same'] = 'Only the questions the teams get';
$string['basis_whole'] = 'The whole quiz';
$string['change'] = 'Change';
$string['check_alltypes'] = '{$a->all} questions';
$string['check_alltypes_text'] = 'All of them can be answered by a team.';
$string['check_chosen'] = '{$a->chosen} of {$a->all} questions for the teams';
$string['check_chosen_text'] = 'All of them can be answered by a team.';
$string['check_empty'] = 'The quiz has no questions';
$string['check_empty_text'] = 'Add questions to the quiz first.';
$string['check_moreattempts'] = 'More than one attempt allowed';
$string['check_moreattempts_text'] = 'Attempts allowed: {$a}. Somebody could answer the quiz again after the team round. Set it to 1, or close the quiz before the teams start.';
$string['check_nochoice'] = 'No question chosen';
$string['check_nochoice_text'] = 'Choose at least one question for the teams.';
$string['check_noquiz'] = 'The quiz is gone';
$string['check_noquiz_text'] = 'The quiz of the individual part was deleted. Choose another one.';
$string['check_notypes'] = 'No question fits';
$string['check_notypes_text'] = 'Teams cannot answer any question of this quiz. File uploads and some question types are not supported.';
$string['check_oneattempt'] = 'One attempt per person';
$string['check_oneattempt_text'] = 'Nobody can answer the quiz again after the team round.';
$string['check_random'] = '{$a} random questions';
$string['check_random_text'] = 'People had different questions there. Each team gets one that somebody of the team had.';
$string['check_regulations'] = 'A team mark has to be allowed';
$string['check_regulations_text'] = 'Check that your exam regulations allow part of the mark to come from a team.';
$string['check_review'] = 'The quiz gives nothing away';
$string['check_review_text'] = 'Nobody sees right answers, marks or feedback before the team round.';
$string['check_reviewopen'] = 'The quiz gives answers away too early';
$string['check_reviewopen_text'] = 'Under "Review options", take the ticks away for right answers, marks and feedback: {$a}.';
$string['check_shorttime'] = 'The time may be short';
$string['check_shorttime_text'] = 'The team round lasts {$a->given} min. Teams often need about {$a->estimate} min for these questions.';
$string['check_sometypes'] = '{$a->chosen} of {$a->all} questions for the teams';
$string['check_sometypes_text'] = '{$a->usable} of {$a->all} questions can be answered by a team. The list says why the others cannot.';
$string['check_twice'] = 'The individual part may count twice';
$string['check_twice_text'] = '"{$a}" has its own mark in the gradebook, and its result is part of the mark here. Give the quiz the weight 0 if it should count once.';
$string['choose'] = 'Choose one';
$string['choosequestion'] = 'Nothing was changed. Choose at least one question.';
$string['choosequiz'] = 'Please choose the quiz of the individual part.';
$string['estimate'] = '{$a->count} questions, about {$a->minutes} min. The team round lasts {$a->given} min.';
$string['eventanswermarked'] = 'Open answer of a team marked';
$string['eventkeyboardpassed'] = 'Keyboard passed on';
$string['eventresultsreleased'] = 'Results released';
$string['eventroundended'] = 'Team round ended';
$string['eventroundpaused'] = 'Team round paused';
$string['eventroundstarted'] = 'Team round started';
$string['eventteamchanged'] = 'Team changed';
$string['eventteamhandedin'] = 'Team handed in';
$string['example'] = 'Example';
$string['example_line'] = '{$a->alone} % alone and {$a->team} % as a team give {$a->result} %.';
$string['example_start'] = 'With 85 to 15: 70 % alone and 90 % as a team give 73 %.';
$string['grade_range'] = 'Enter a whole number from 1 to 10000.';
$string['journal_ended'] = 'Ended by staff';
$string['journal_extended'] = 'More time: {$a} min';
$string['journal_handedin'] = 'Handed in';
$string['journal_keyboard'] = 'Keyboard passed on';
$string['journal_paused'] = 'Paused';
$string['journal_resumed'] = 'Continued';
$string['journal_started'] = 'Team round started';
$string['journal_timeover'] = 'Time over, handed in automatically';
$string['level_good'] = 'Fine';
$string['level_look'] = 'Have a look';
$string['level_stop'] = 'Must be changed';
$string['marks'] = 'Marks';
$string['minutes'] = '{$a} min';
$string['modulename'] = 'Two-stage exam';
$string['modulename_help'] = 'Students answer a quiz alone. Then they answer the same questions again in a small team, with one shared answer sheet.

The quiz stays as it is. This activity forms the teams, starts the team round when nobody is writing alone any more, and works out the result.';
$string['modulename_summary'] = 'Answer a quiz alone, then the same questions again in a small team.';
$string['modulenameplural'] = 'Two-stage exams';
$string['neverworse'] = 'Nobody gets less than alone';
$string['newwindow'] = '(opens a new window)';
$string['noactivities'] = 'There is no two-stage exam in this course.';
$string['noquizzes'] = 'There is no quiz in this course yet. Create the quiz for the individual part first, then come back.';
$string['notready'] = 'This two-stage exam is not ready yet.';
$string['obstacle_files'] = 'Files cannot be handed in by a team.';
$string['obstacle_pool'] = 'No question in this random choice can be answered by a team.';
$string['obstacle_qtype'] = 'This question type has not been tried with teams.';
$string['opinionnames'] = 'Teachers see who saw an answer differently';
$string['opinionnames_help'] = 'Each member can mark an answer with "I see it differently" and give a short reason. The team always sees who said it. Without this tick, teachers see only how many people and the reasons, not the names.';
$string['opinions'] = 'Different opinions';
$string['pick_all'] = 'All';
$string['pick_half'] = 'Every second one';
$string['pick_none'] = 'None';
$string['pluginadministration'] = 'Two-stage exam administration';
$string['pluginname'] = 'Two-stage exam';
$string['points'] = 'Points: {$a}';
$string['preset'] = 'How the team round works';
$string['preset_exam'] = 'Exam';
$string['preset_exam_example'] = 'Example with 85 to 15: 70 % alone and 90 % as a team give 73 %.';
$string['preset_exam_text'] = 'One answer for each question. Results are shown later, when you release them.';
$string['preset_scratch'] = 'Scratch card';
$string['preset_scratch_example'] = 'Example: right at the second try gives about two thirds of the points.';
$string['preset_scratch_text'] = 'Wrong? Discuss and try again. Each wrong try costs part of the mark.';
$string['preset_talk'] = 'Talk it through';
$string['preset_talk_example'] = 'For practice. No marks unless you turn them on.';
$string['preset_talk_text'] = 'The team agrees on an answer and sees at once whether it is right, and why.';
$string['privacy:metadata'] = 'Not described yet.';
$string['questions'] = 'Questions';
$string['questions_intro'] = 'Often half of the questions are enough: take those worth talking about.';
$string['questionssaved'] = 'The teams get {$a} questions.';
$string['quiz'] = 'Quiz for the individual part';
$string['quiz_help'] = 'The quiz is the individual part. Students answer it alone first. It is only read: no attempt, mark or setting of it is changed.

The label of each quiz says whether it can be used as it is. The note below names what should be changed, with a link to the place.';
$string['quizlevel_good'] = 'Ready to use';
$string['quizlevel_look'] = 'Works, please have a look';
$string['quizlevel_stop'] = 'Needs a change first';
$string['reflection'] = 'Ask what changed their mind';
$string['reflection_help'] = 'After the results, students can write a few lines for themselves: what changed my mind? It is never marked.';
$string['reflection_private'] = 'Yes, only for themselves';
$string['reflection_shared'] = 'Yes, teachers can read it';
$string['refuse_action'] = 'This is not possible here.';
$string['refuse_alone'] = 'You have not handed in the individual part yet.';
$string['refuse_busy'] = 'Somebody else in your team is saving at this moment. Please try again.';
$string['refuse_noquestions'] = 'No question of the quiz can be used in the team round.';
$string['refuse_noquiz'] = 'The quiz of the individual part no longer exists.';
$string['refuse_notenrolled'] = 'Your enrolment in this course is not active.';
$string['refuse_question'] = 'This question is not part of the team round.';
$string['refuse_started'] = 'The team round has begun. Quiz, questions and rules stay as they are.';
$string['refuse_team'] = 'You are not in this team.';
$string['refuse_toolong'] = 'This answer is too long to be saved.';
$string['releasedate'] = 'Date';
$string['releasemode'] = 'Show results to students';
$string['releasemode_auto'] = 'As soon as all teams have handed in';
$string['releasemode_button'] = 'When I press the button';
$string['releasemode_date'] = 'At a date';
$string['releasemode_help'] = 'Students see their own answer, the answer of the team and the result side by side. Before that, they see only that the team has handed in.';
$string['results'] = 'Results';
$string['reviewphase_closed'] = 'after the quiz is closed';
$string['reviewphase_during'] = 'during the attempt';
$string['reviewphase_immediately'] = 'immediately after the attempt';
$string['reviewphase_open'] = 'later, while the quiz is still open';
$string['scoring'] = 'What counts';
$string['scoring_combined'] = 'Both parts together';
$string['scoring_help'] = '**Nothing**: no mark in the gradebook.

**The team round alone**: everybody in the team gets the result of the team. The quiz keeps its own mark.

**Both parts together**: the result alone and the result of the team are weighted. If the quiz counts in the course as well, the individual part counts twice. The start page tells you how to change that.';
$string['scoring_none'] = 'Nothing';
$string['scoring_team'] = 'The team round alone';
$string['scoringshort_0'] = 'No marks';
$string['scoringshort_1'] = 'Team round alone';
$string['scoringshort_2'] = '{$a->alone} % alone, {$a->team} % team';
$string['setup_good'] = 'Everything is ready.';
$string['setup_look'] = 'Ready. Please look at the points marked with an i.';
$string['setup_stop'] = 'Not ready yet. Change the points marked with an exclamation mark.';
$string['showright'] = 'Show the right answers too';
$string['startmode'] = 'Start';
$string['startmode_help'] = '**All together**: the start button waits until nobody in the room is writing alone any more. You can start earlier, but the page names who would be left behind.

**Team by team**: a team can be started as soon as its own members have finished.';
$string['startmode_single'] = 'Team by team';
$string['startmode_together'] = 'All together';
$string['teamround'] = 'Team round';
$string['teamsize'] = 'People in a team';
$string['timelimit'] = 'Time for the team round';
$string['timelimit_help'] = 'The clock starts for all teams when you press the button. You can pause it or give more time at any moment, for all teams or for one.';
$string['timelimit_range'] = 'Choose a time from 1 minute to 8 hours.';
$string['twostage:addinstance'] = 'Add a two-stage exam';
$string['twostage:conduct'] = 'Form teams, and start, pause and end the team round';
$string['twostage:grade'] = 'Mark open answers of teams';
$string['twostage:participate'] = 'Take part in a team round';
$string['twostage:release'] = 'Show the results to students';
$string['twostage:view'] = 'See a two-stage exam';
$string['twostage:viewreports'] = 'See answers, results and figures of all teams';
$string['weight'] = 'Share of the individual part (%)';
$string['weight_help'] = 'The rest is the share of the team. 85 leaves 15 % for the team.';
$string['weight_range'] = 'Enter a whole number from 1 to 99.';
