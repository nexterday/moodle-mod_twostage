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
 * Requests to the server that tell a lost connection, an ended session and a refusal apart.
 *
 * @module     mod_twostage/transport
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';

/**
 * Something went wrong with a request. The kind decides what the page does.
 */
export class TransportError extends Error {
    /**
     * Creates the error.
     *
     * @param {string} kind "offline", "server", "session" or "refused"
     * @param {string} message Text of the server for a refusal.
     */
    constructor(kind, message = '') {
        super(message || kind);
        this.kind = kind;
        this.text = message;
    }
}

const SESSION = ['servicerequireslogin', 'requireloginerror', 'invalidsesskey', 'sessiontimeout', 'notloggedin'];

/**
 * Calls a service of this plugin.
 *
 * The usual module of Moodle opens the login page when the session has ended, and a text that was just typed would be
 * gone. It also waits without end for a server that does not answer.
 *
 * @param {string} name Service without "mod_twostage_".
 * @param {object} args Arguments.
 * @param {object} options
 * @param {number} options.timeout Milliseconds to wait.
 * @param {boolean} options.active Whether a person did something, which keeps the session alive.
 * @returns {Promise<object>}
 */
export const call = async(name, args, {timeout = 8000, active = false} = {}) => {
    const method = `mod_twostage_${name}`;
    const quiet = active ? '' : '&nosessionupdate=1';
    const url = `${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${method}${quiet}`;
    const stop = new AbortController();
    const timer = setTimeout(() => stop.abort(), timeout);
    let reply;
    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            credentials: 'same-origin',
            body: JSON.stringify([{index: 0, methodname: method, args}]),
            signal: stop.signal,
        });
        reply = response.ok ? await response.json() : null;
    } catch (error) {
        // A page of a proxy instead of data is a fault of the server. Everything else never got there.
        throw new TransportError(error instanceof SyntaxError ? 'server' : 'offline');
    } finally {
        clearTimeout(timer);
    }
    const result = Array.isArray(reply) ? reply[0] : reply;
    if (!result || (result.error === undefined && !('data' in result))) {
        throw new TransportError('server');
    }
    if (!result.error) {
        return result.data;
    }
    const problem = result.exception ?? result;
    if (SESSION.includes(problem.errorcode)) {
        throw new TransportError('session');
    }
    throw new TransportError('refused', problem.message ?? String(result.error));
};
