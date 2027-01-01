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
 * Services for the pages of the plugin.
 *
 * @package    mod_twostage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_twostage_get_room' => [
        'classname' => \mod_twostage\external\get_room::class,
        'description' => 'What a student sees while waiting.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:participate',
    ],
    'mod_twostage_join_team' => [
        'classname' => \mod_twostage\external\join_team::class,
        'description' => 'Joins a team with its code.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:participate',
    ],
    'mod_twostage_get_conduct' => [
        'classname' => \mod_twostage\external\get_conduct::class,
        'description' => 'Who is ready, and the teams, for staff.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:conduct',
    ],
    'mod_twostage_get_screen' => [
        'classname' => \mod_twostage\external\get_screen::class,
        'description' => 'Teams, places and the clock for the projector.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:conduct',
    ],
    'mod_twostage_arrange' => [
        'classname' => \mod_twostage\external\arrange::class,
        'description' => 'Forms and changes teams.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:conduct',
    ],
    'mod_twostage_prepare' => [
        'classname' => \mod_twostage\external\prepare::class,
        'description' => 'Prepares some answer sheets before the start.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:conduct',
    ],
    'mod_twostage_conduct' => [
        'classname' => \mod_twostage\external\conduct::class,
        'description' => 'Starts, pauses, extends and ends the round.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:conduct',
    ],
    'mod_twostage_get_team_state' => [
        'classname' => \mod_twostage\external\get_team_state::class,
        'description' => 'News for the page of a team.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:participate',
    ],
    'mod_twostage_save_answer' => [
        'classname' => \mod_twostage\external\save_answer::class,
        'description' => 'Saves the shared answer to one question.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:participate',
    ],
    'mod_twostage_keyboard' => [
        'classname' => \mod_twostage\external\keyboard::class,
        'description' => 'Passes the right to type.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:participate',
    ],
    'mod_twostage_set_opinion' => [
        'classname' => \mod_twostage\external\set_opinion::class,
        'description' => 'Says whether a member agrees with the shared answer.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:participate',
    ],
    'mod_twostage_hand_in' => [
        'classname' => \mod_twostage\external\hand_in::class,
        'description' => 'Hands in the answers of a team.',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/twostage:participate',
    ],
];
