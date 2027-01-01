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
 * Choice of the questions: quick choices and the estimated time.
 *
 * @module     mod_twostage/questions
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

/**
 * Starts the script.
 */
export const init = () => {
    const root = document.querySelector('[data-region="twostage-questions"]');
    const boxes = [...root.querySelectorAll('input[type="checkbox"]')];
    const target = root.querySelector('[data-region="estimate"]');
    const show = async() => {
        const chosen = boxes.filter((box) => box.checked);
        target.textContent = await getString('estimate', 'mod_twostage', {
            count: chosen.length,
            minutes: chosen.reduce((sum, box) => sum + Number(box.dataset.minutes), 0),
            given: root.dataset.given,
        });
    };
    const picks = root.querySelector('[data-region="picks"]');
    if (picks) {
        picks.hidden = false;
        picks.addEventListener('click', (event) => {
            const pick = event.target.closest('[data-pick]')?.dataset.pick;
            if (!pick) {
                return;
            }
            boxes.filter((box) => !box.disabled).forEach((box, index) => {
                box.checked = pick === 'all' || (pick === 'half' && index % 2 === 0);
            });
            show();
        });
    }
    root.addEventListener('change', show);
    show();
};
