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
 * Sends answers one after the other and never says "saved" too early.
 *
 * @module     mod_twostage/saver
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Keeps what has to be saved, and repeats a request until the server has answered.
 *
 * A request keeps its name when it is repeated. So a save whose reply was lost is not stored twice.
 */
export class Saver {
    /**
     * Creates it.
     *
     * @param {object} options
     * @param {Function} options.send Sends {slot, base, fields, check, requestid} and resolves with the reply.
     * @param {Function} options.settled Called with (slot, reply, job) after each reply.
     * @param {Function} options.failed Called with the error when a request did not get through.
     * @param {Function} options.wait Milliseconds to wait before try number n.
     * @param {Function} options.later setTimeout, can be replaced in tests.
     */
    constructor({send, settled, failed, wait = (n) => Math.min(10000, 1000 * 2 ** n), later = (f, ms) => setTimeout(f, ms)}) {
        Object.assign(this, {send, settled, failed, wait, later});
        this.queue = new Map();
        this.current = null;
        this.revisions = new Map();
        this.waiters = [];
        this.stopped = false;
        this.session = Math.random().toString(36).slice(2, 10);
        this.counter = 0;
    }

    /**
     * Plans a save. A newer one for the same question replaces one that has not been sent yet.
     *
     * @param {number} slot
     * @param {object} fields
     * @param {boolean} check
     */
    add(slot, fields, check = false) {
        if (!this.stopped) {
            this.queue.set(slot, {slot, fields, check: check || Boolean(this.queue.get(slot)?.check)});
            this.work();
        }
    }

    /**
     * Whether everything is stored.
     *
     * @returns {boolean}
     */
    isIdle() {
        return !this.current && !this.queue.size;
    }

    /**
     * Resolves when everything is stored, or with false when saving was stopped.
     *
     * @returns {Promise<boolean>}
     */
    idle() {
        return this.isIdle() ? Promise.resolve(!this.stopped) : new Promise((resolve) => this.waiters.push(resolve));
    }

    /**
     * Stops for good, for example because somebody else types now.
     *
     * @returns {object[]} What was not stored.
     */
    stop() {
        this.stopped = true;
        const left = this.open();
        this.queue.clear();
        this.current = null;
        this.waiters.splice(0).forEach((resolve) => resolve(false));
        return left;
    }

    /**
     * What is not stored yet. Saving goes on.
     *
     * @returns {object[]}
     */
    open() {
        const jobs = [...this.queue.values()];
        return this.current && !this.queue.has(this.current.slot) ? [this.current, ...jobs] : jobs;
    }

    /**
     * Tries again at once, for example because the network is back.
     */
    hurry() {
        if (this.current && !this.current.flying) {
            this.fly(this.current);
        }
    }

    /**
     * Takes the next one.
     */
    work() {
        if (this.current || this.stopped) {
            return;
        }
        const [next] = this.queue.values();
        if (!next) {
            this.waiters.splice(0).forEach((resolve) => resolve(true));
            return;
        }
        this.queue.delete(next.slot);
        this.current = {
            ...next,
            base: this.revisions.get(next.slot) ?? 0,
            requestid: `${this.session}-${++this.counter}`,
            tries: 0,
        };
        this.fly(this.current);
    }

    /**
     * Sends a job.
     *
     * @param {object} job
     */
    async fly(job) {
        job.flying = true;
        try {
            const reply = await this.send(job);
            if (this.current !== job) {
                return;
            }
            if (reply.status === 'paused') {
                // Kept until the round goes on.
                throw Object.assign(new Error('paused'), {kind: 'paused'});
            }
            this.revisions.set(job.slot, reply.revision);
            this.current = null;
            this.settled(job.slot, reply, job);
            this.work();
        } catch (error) {
            job.flying = false;
            if (this.current !== job) {
                return;
            }
            job.tries++;
            this.failed(error, job);
            if (this.current === job) {
                this.later(() => this.current === job && !job.flying && this.fly(job), this.wait(job.tries));
            }
        }
    }
}
