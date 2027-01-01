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
 * Keeps a part of a page up to date, and says so when that is not possible.
 *
 * @module     mod_twostage/live
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call} from 'mod_twostage/transport';

/**
 * Shows problems with the connection and refusals in the line at the top.
 */
export class Alert {
    /**
     * Creates it.
     *
     * @param {HTMLElement} element Line from the template mod_twostage/alert.
     */
    constructor(element) {
        this.element = element;
        this.kind = '';
    }

    /**
     * Shows an error.
     *
     * @param {TransportError|Error} error
     */
    show(error) {
        const kind = error.kind ?? 'server';
        if (kind === this.kind && kind !== 'refused') {
            return;
        }
        this.kind = kind;
        this.element.textContent = kind === 'refused' ? error.text : this.element.dataset[kind];
        if (kind === 'session') {
            const link = document.createElement('a');
            link.href = window.location.href;
            link.textContent = this.element.dataset.reload;
            this.element.append(' ', link);
        }
        this.element.classList.remove('twostage-alertgood');
        this.element.hidden = false;
    }

    /**
     * A request has worked.
     *
     * @param {boolean} all Also hides a refusal, because the person has gone on.
     */
    clear(all = false) {
        if (!this.kind || (this.kind === 'refused' && !all)) {
            return;
        }
        const lost = this.kind !== 'refused';
        this.kind = '';
        if (!lost) {
            this.element.hidden = true;
            return;
        }
        this.element.textContent = this.element.dataset.back;
        this.element.classList.add('twostage-alertgood');
        setTimeout(() => {
            if (!this.kind) {
                this.element.hidden = true;
            }
        }, 4000);
    }
}

/**
 * Asks the server for a part of the page again and again.
 */
export class Live {
    /**
     * Creates it.
     *
     * @param {HTMLElement} root Element with data-version and the regions "content" and "alert".
     * @param {string} service Name of the service.
     * @param {object} args Arguments without the version.
     * @param {object} options
     * @param {number} options.interval Milliseconds between two requests.
     * @param {Function} options.busy Tells whether the content must not be replaced at the moment.
     * @param {Function} options.after Called with each reply.
     */
    constructor(root, service, args, {interval = 10000, busy = () => false, after = () => null} = {}) {
        Object.assign(this, {root, service, args, interval, busy, after});
        this.content = root.querySelector('[data-region="content"]');
        this.alert = new Alert(root.querySelector('[data-region="alert"]'));
        this.version = root.dataset.version;
        this.number = 0;
        this.failures = 0;
        document.addEventListener('visibilitychange', () => !document.hidden && this.plan(0));
        window.addEventListener('online', () => this.plan(0));
        this.plan(interval);
    }

    /**
     * Plans the next request.
     *
     * @param {number} delay Milliseconds.
     */
    plan(delay) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.ask(), delay);
    }

    /**
     * Asks for news.
     */
    async ask() {
        if (document.hidden) {
            // Seen again through "visibilitychange".
            return;
        }
        const number = ++this.number;
        const began = Date.now();
        try {
            const piece = await call(this.service, {...this.args, version: this.version});
            this.failures = 0;
            this.alert.clear();
            // Something newer may have been shown in the meantime.
            if (number === this.number && !this.busy()) {
                this.show(piece);
            }
        } catch (error) {
            this.failures++;
            this.alert.show(error);
            if (error.kind === 'session') {
                return;
            }
        }
        // All pages together must not overrun a server that is just coming back.
        const spread = 0.85 + Math.random() * 0.3;
        // The same holds for one that is slow: then less often.
        const interval = Math.max(this.interval * (1 + this.failures), 4 * (Date.now() - began));
        this.plan(Math.min(60000, interval) * spread);
    }

    /**
     * Shows a reply.
     *
     * @param {object} piece
     */
    show(piece) {
        this.number++;
        if (piece.html) {
            const active = this.content.contains(document.activeElement) ? document.activeElement.closest('[data-key]') : null;
            const key = this.key ?? active?.dataset.key;
            const open = [...this.content.querySelectorAll('details[open][data-key]')].map((element) => element.dataset.key);
            this.content.innerHTML = piece.html;
            open.forEach((name) => this.content.querySelector(`details[data-key="${name}"]`)?.setAttribute('open', ''));
            if (key) {
                this.content.querySelector(`[data-key="${key}"]`)?.focus({preventScroll: true});
            }
        }
        this.key = null;
        this.version = piece.version;
        this.offset = piece.now - Date.now() / 1000;
        this.after(piece);
    }
}
