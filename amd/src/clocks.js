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
 * Clocks that count down to a moment of the server.
 *
 * @module     mod_twostage/clocks
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Moves the clocks inside of an element on, now and every second.
 *
 * @param {HTMLElement} content Element with clocks that have data-end.
 * @param {Function} offset Difference between server and browser in seconds.
 * @returns {Function} Moves them on at once, for example after the content was replaced.
 */
export const startClocks = (content, offset) => {
    const tick = () => content.querySelectorAll('[data-end]').forEach((clock) => {
        const left = Math.max(0, Math.ceil(Number(clock.dataset.end) - Date.now() / 1000 - offset()));
        clock.textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
        clock.classList.toggle('twostage-timelow', left <= 300 && left > 60);
        clock.classList.toggle('twostage-timeend', left <= 60);
    });
    setInterval(tick, 1000);
    tick();
    return tick;
};
