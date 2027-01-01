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
 * The page for the projector.
 *
 * @module     mod_twostage/screen
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Live} from 'mod_twostage/live';
import {startClocks} from 'mod_twostage/clocks';

/**
 * Starts the script.
 */
export const init = () => {
    const root = document.querySelector('[data-region="twostage-screen"]');
    const args = {
        cmid: Number(root.dataset.cmid),
        groupid: Number(root.dataset.groupid),
        names: root.dataset.names === '1',
    };
    let tick = () => null;
    const live = new Live(root, 'get_screen', args, {interval: 5000, after: () => tick()});
    live.offset = Number(root.dataset.now) - Date.now() / 1000;
    tick = startClocks(root.querySelector('[data-region="content"]'), () => live.offset);

    const full = root.querySelector('[data-region="full"]');
    full.hidden = !document.fullscreenEnabled;
    full.addEventListener('click', async() => {
        try {
            await (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen());
        } catch (error) {
            // The browser does not allow it. The page works without.
            full.hidden = true;
        }
    });
};
