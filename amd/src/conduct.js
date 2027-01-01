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
 * Page for the day of the exam: teams by button or by drag, always up to date.
 *
 * @module     mod_twostage/conduct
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
    const root = document.querySelector('[data-region="twostage-conduct"]');
    const cmid = Number(root.dataset.cmid);
    const groupid = Number(root.dataset.groupid);
    const content = root.querySelector('[data-region="content"]');
    const dialog = (name) => root.querySelector(`[data-dialog="${name}"]`);
    let dragged = null;
    let working = false;
    let preparing = false;
    let opener = null;

    const live = new Live(root, 'get_conduct', {cmid, groupid}, {
        interval: 5000,
        busy: () => dragged !== null || working,
        after: () => {
            tick();
            prepare();
        },
    });
    live.offset = Number(root.dataset.now) - Date.now() / 1000;

    /**
     * Moves all clocks on.
     */
    const tick = () => content.querySelectorAll('[data-end]').forEach((clock) => {
        const left = Math.max(0, Math.ceil(Number(clock.dataset.end) - Date.now() / 1000 - live.offset));
        clock.textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
        clock.classList.toggle('twostage-timelow', left <= 300 && left > 60);
        clock.classList.toggle('twostage-timeend', left <= 60);
    });
    setInterval(tick, 1000);
    tick();

    /**
     * Lets the server prepare answer sheets in small portions, so that the start is quick.
     */
    const prepare = async() => {
        if (preparing) {
            return;
        }
        preparing = true;
        try {
            let left = 1;
            while (left) {
                ({left} = await call('prepare', {cmid}, {timeout: 30000}));
            }
        } catch (error) {
            // Without a prepared sheet a team gets it when it opens its page. Nothing to say here.
        }
        setTimeout(() => {
            preparing = false;
        }, 20000);
    };

    /**
     * Sends a change and shows the result.
     *
     * @param {string} service
     * @param {string} action
     * @param {object} args
     */
    const change = async(service, action, args = {}) => {
        if (working) {
            return;
        }
        working = true;
        root.setAttribute('aria-busy', 'true');
        try {
            const piece = await call(service, {cmid, groupid, action, ...args}, {active: true, timeout: 20000});
            live.key = opener;
            live.show(piece);
            live.alert.clear(true);
            root.querySelector('[data-region="said"]').textContent = root.dataset.changed;
            setTimeout(() => {
                root.querySelector('[data-region="said"]').textContent = '';
            }, 2000);
        } catch (error) {
            live.alert.show(error);
            live.alert.element.scrollIntoView({block: 'nearest'});
        }
        working = false;
        root.removeAttribute('aria-busy');
    };

    const arrange = (action, args) => change('arrange', action, args);
    const clock = (action, args) => change('conduct', action, args);

    /**
     * Fills a list with the teams on the page.
     *
     * @param {HTMLSelectElement} select
     * @param {number} without Team that is left out.
     * @param {boolean} formed Only teams that have not started.
     */
    const listTeams = (select, without, formed) => {
        select.replaceChildren(...[...content.querySelectorAll('[data-teamname]')]
            .filter((team) => Number(team.dataset.drop) !== without && (!formed || team.dataset.formed))
            .map((team) => new Option(team.dataset.teamname, team.dataset.drop)));
    };

    const openers = {
        form: () => null,
        removeall: () => null,
        start: (box, data) => {
            box.dataset.teamid = data.teamid;
            const open = [...content.querySelectorAll('[data-check]')].map((element) => element.textContent);
            box.querySelector('[data-region="open"]').hidden = !open.length;
            box.querySelector('[data-region="openlist"]').replaceChildren(...open.map((text) => {
                const row = document.createElement('li');
                row.textContent = text;
                return row;
            }));
        },
        extend: (box, data) => {
            box.dataset.teamid = data.teamid;
        },
        end: (box, data) => {
            box.dataset.teamid = data.teamid;
        },
        person: (box, data) => {
            box.querySelector('[data-fill="name"]').textContent = data.name;
            box.querySelector('[data-fill="status"]').textContent = data.status;
            box.dataset.userid = data.userid;
            const select = box.querySelector('select');
            listTeams(select, Number(data.teamid), false);
            if (data.teamid !== '0') {
                select.prepend(new Option(select.dataset.none, '0'));
                select.selectedIndex = select.options.length > 1 ? 1 : 0;
            }
            box.querySelector('[value="personmove"]').disabled = !select.options.length;
            box.querySelector('[value="personhere"]').hidden = Boolean(data.here);
            box.querySelector('[value="personadmit"]').hidden = !data.canadmit || Boolean(data.admitted);
            box.querySelector('[value="personrefuse"]').hidden = !data.admitted;
        },
        team: (box, data) => {
            box.querySelector('[data-fill="name"]').textContent = data.name;
            box.dataset.teamid = data.teamid;
            box.querySelector('[name="name"]').value = data.name;
            box.querySelector('[name="place"]').value = data.place;
            const select = box.querySelector('select');
            listTeams(select, Number(data.teamid), true);
            box.querySelector('[value="join"]').disabled = !select.options.length;
            box.querySelector('[value="split"]').hidden = !data.cansplit;
            box.querySelector('[data-region="formedonly"]').hidden = !data.formed;
            box.querySelector('[data-region="clockonly"]').hidden = !data.formed && !data.running && !data.paused;
            box.querySelector('[value="start"]').hidden = !data.formed;
            box.querySelector('[value="pause"]').hidden = !data.running;
            box.querySelector('[value="resume"]').hidden = !data.paused;
            box.querySelector('[value="extend"]').hidden = Boolean(data.formed);
            box.querySelector('[value="end"]').hidden = Boolean(data.formed);
        },
    };

    content.addEventListener('click', (event) => {
        const button = event.target.closest('[data-open]');
        if (button) {
            opener = button.dataset.key;
            openers[button.dataset.open](dialog(button.dataset.open), button.dataset);
            dialog(button.dataset.open).showModal();
        }
        const direct = event.target.closest('[data-clock]');
        if (direct) {
            opener = direct.dataset.key;
            clock(direct.dataset.clock);
        }
    });

    const senders = {
        form: (action, form) => {
            const way = form.elements.way.value;
            const groups = [...form.querySelectorAll('[name="groups"]:checked')].map((box) => Number(box.value));
            arrange(way, way === 'groups' ? {groups} : {
                number: Number(form.elements[way === 'draw' ? 'size' : 'number'].value),
                here: form.elements.here.checked,
                mixed: Boolean(form.elements.mixed?.checked),
            });
        },
        removeall: (action) => arrange(action),
        person: (action, form, box) => arrange(action, {
            userid: Number(box.dataset.userid),
            teamid: action === 'personmove' ? Number(form.elements.teamid.value) : 0,
        }),
        clock: (action, form, box) => clock(action, {
            teamid: Number(box.dataset.teamid),
            minutes: Number(form.elements.minutes?.value ?? 0),
            confirmed: true,
        }),
        team: (action, form, box) => {
            const teamid = Number(box.dataset.teamid);
            if (['start', 'extend', 'end'].includes(action)) {
                // These ask once more.
                openers[action](dialog(action), {teamid});
                setTimeout(() => dialog(action).showModal());
                return;
            }
            if (action === 'pause' || action === 'resume') {
                clock(action, {teamid});
                return;
            }
            arrange(action, {
                teamid,
                number: action === 'join' ? Number(form.elements.into.value) : 0,
                name: form.elements.name.value,
                place: form.elements.place.value,
            });
        },
    };

    root.addEventListener('submit', (event) => {
        const form = event.target;
        const action = event.submitter?.value;
        if (form.dataset.form && action && action !== 'cancel') {
            senders[form.dataset.form](action, form, form.closest('dialog'));
        }
    });

    dialog('form').addEventListener('change', (event) => {
        if (event.target.name === 'way') {
            dialog('form').querySelectorAll('[data-way]').forEach((part) => {
                part.hidden = part.dataset.way !== event.target.value;
            });
        }
    });

    // Dragging is a shortcut. The button of each person does the same.
    const mark = (target) => content.querySelectorAll('[data-drop]').forEach((zone) => {
        zone.classList.toggle('twostage-target', zone === target);
    });
    const zoneOf = (event) => {
        const zone = event.target.closest?.('[data-drop]');
        return dragged && zone && zone.dataset.drop !== dragged.teamid ? zone : null;
    };
    content.addEventListener('dragstart', (event) => {
        const person = event.target.closest?.('[data-userid]');
        if (person) {
            dragged = {userid: Number(person.dataset.userid), teamid: person.dataset.teamid};
            opener = person.dataset.key;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', person.dataset.name);
        }
    });
    content.addEventListener('dragover', (event) => {
        const zone = zoneOf(event);
        mark(zone);
        if (zone) {
            event.preventDefault();
        }
    });
    content.addEventListener('drop', (event) => {
        const zone = zoneOf(event);
        if (zone) {
            event.preventDefault();
            const {userid} = dragged;
            dragged = null;
            arrange('personmove', {userid, teamid: Number(zone.dataset.drop)});
        }
        mark(null);
    });
    content.addEventListener('dragend', () => {
        dragged = null;
        mark(null);
    });
    prepare();
};
