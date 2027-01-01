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
 * The formula for the combined result, only for the example in the settings. Marks are worked out on the server.
 *
 * @module     mod_twostage/example
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Combines two results.
 *
 * @param {number} alone Result alone in percent.
 * @param {number} team Result of the team in percent.
 * @param {number} weight Share of the individual part in percent.
 * @param {boolean} neverworse Whether the team can only help.
 * @returns {number} Result with at most two decimals.
 */
export const calculate = (alone, team, weight, neverworse) => {
    const combined = (weight * alone + (100 - weight) * team) / 100;
    return Math.round(100 * (neverworse ? Math.max(alone, combined) : combined)) / 100;
};
