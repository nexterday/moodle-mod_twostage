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
 * Settings form: proposes what counts for a preset and shows an example with the chosen weights.
 *
 * @module     mod_twostage/setup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {calculate} from 'mod_twostage/example';
import Pending from 'core/pending';

/**
 * Shows the example for the present values.
 *
 * @param {HTMLFormElement} form
 */
const showExample = async(form) => {
    const target = form.querySelector('[data-region="twostage-example"]');
    const weight = Number(form.elements.weight?.value);
    if (!target || !(weight >= 1 && weight <= 99)) {
        return;
    }
    const pending = new Pending('mod_twostage/example');
    const neverworse = form.querySelector('input[type="checkbox"][name="neverworse"]')?.checked;
    const lines = await Promise.all([[70, 90], [95, 90]].map(([alone, team]) => getString('example_line', 'mod_twostage', {
        alone,
        team,
        result: calculate(alone, team, weight, neverworse),
    })));
    target.replaceChildren(...lines.map((line) => {
        const row = document.createElement('div');
        row.textContent = line;
        return row;
    }));
    pending.resolve();
};

/**
 * Starts the script.
 */
export const init = () => {
    const form = document.querySelector('[data-region="twostage-example"]')?.closest('form');
    if (!form) {
        return;
    }
    form.addEventListener('change', (event) => {
        // A new preset proposes what counts. Whoever wants something else changes it afterwards.
        if (event.target.name === 'preset' && event.target.dataset.twostageScoring !== undefined) {
            form.elements.scoring.value = event.target.dataset.twostageScoring;
            form.elements.scoring.dispatchEvent(new Event('change', {bubbles: true}));
        }
        showExample(form);
    });
    form.addEventListener('input', (event) => {
        if (event.target.name === 'weight') {
            showExample(form);
        }
    });
    showExample(form);
};
