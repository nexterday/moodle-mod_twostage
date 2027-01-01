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
 * Waiting room: follows what happens and takes the code of a team.
 *
 * @module     mod_twostage/waiting
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call} from 'mod_twostage/transport';
import {Live} from 'mod_twostage/live';

/**
 * Starts the script.
 */
export const init = () => {
    const root = document.querySelector('[data-region="twostage-waiting"]');
    const cmid = Number(root.dataset.cmid);
    const form = root.querySelector('[data-region="codeform"]');
    const live = new Live(root, 'get_room', {cmid}, {
        interval: 8000,
        after: (piece) => {
            if (piece.url) {
                window.location.assign(piece.url);
            }
        },
    });
    form.addEventListener('submit', async(event) => {
        event.preventDefault();
        const button = form.querySelector('button');
        if (button.disabled) {
            return;
        }
        button.disabled = true;
        try {
            live.show(await call('join_team', {cmid, code: form.elements.code.value}, {active: true}));
            live.alert.clear(true);
            form.hidden = true;
        } catch (error) {
            live.alert.show(error);
            form.elements.code.select();
        }
        button.disabled = false;
    });
};
