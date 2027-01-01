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
 * Page on which a team answers together.
 *
 * @module     mod_twostage/teampage
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call} from 'mod_twostage/transport';
import {Alert} from 'mod_twostage/live';
import {Saver} from 'mod_twostage/saver';
import {collect, counter, describe, fingerprint, show} from 'mod_twostage/fields';

/** @var {number} Seconds after the end in which a last save still arrives. The same as on the server. */
const GRACE = 10;

/**
 * Everything the page knows and does.
 */
class TeamPage {
    /**
     * Reads the page.
     *
     * @param {HTMLElement} root
     */
    constructor(root) {
        this.root = root;
        this.data = root.dataset;
        this.me = Number(root.dataset.userid);
        this.writes = root.dataset.writes === '1';
        this.texts = JSON.parse(root.dataset.texts);
        this.key = `twostage-${root.dataset.teamid}-${root.dataset.userid}`;
        this.form = this.region('form');
        this.alert = new Alert(this.region('alert'));
        this.answers = new Map();
        this.questions = new Map([...this.form.querySelectorAll('[data-slot]')].map((element) => [
            Number(element.dataset.slot),
            {element, prefix: element.dataset.prefix, info: element.dataset.info === '1', stored: null, stale: false},
        ]));
        this.mine = false;
        this.leaving = false;
        this.said = {};
        this.changedat = Date.now();

        // A copied tab would copy the name of the window too. So the name lies in the storage only while the page is changing.
        this.window = sessionStorage.getItem(`${this.key}-window`) || `w${Math.random().toString(36).slice(2, 14)}`;
        sessionStorage.removeItem(`${this.key}-window`);

        this.saver = new Saver({
            send: ({slot, base, fields, check, requestid}) => call('save_answer', {
                ...this.who(), requestid, slot, base, check,
                fields: Object.entries(fields).map(([name, value]) => ({name, value})),
            }, {active: true, timeout: 12000}),
            settled: (slot, reply, job) => this.stored(slot, reply, job),
            failed: (error) => this.notStored(error),
        });
    }

    /**
     * A part of the page.
     *
     * @param {string} name
     * @returns {HTMLElement}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * A text with its value filled in.
     *
     * @param {string} key
     * @param {string|number} a
     * @returns {string}
     */
    text(key, a = '') {
        return this.texts[key].replace(/\{a\}/g, () => a);
    }

    /**
     * Arguments every request has.
     *
     * @returns {object}
     */
    who() {
        return {cmid: Number(this.data.cmid), teamid: Number(this.data.teamid), window: this.window};
    }

    /**
     * Starts.
     */
    start() {
        this.take(JSON.parse(this.data.news), true);
        this.go(Number(sessionStorage.getItem(`${this.key}-slot`)) || [...this.questions.keys()][0], false);
        this.listen();
        this.lock();
        this.tick();
        setInterval(() => this.tick(), 1000);
        this.ask();
        // Something typed before this moment would have been taken for the saved answer.
        this.form.inert = false;
        if (this.writes) {
            // Editors and drawings change their fields without an event that could be heard.
            setInterval(() => this.look(), 2000);
        }
    }

    /**
     * Listens to people.
     */
    listen() {
        this.form.addEventListener('submit', (event) => event.preventDefault());
        // The buttons of Moodle's questions would send the whole page.
        this.form.addEventListener('click', (event) => {
            const button = event.target.closest('input[type="submit"], button[type="submit"]');
            if (button) {
                event.preventDefault();
                event.stopImmediatePropagation();
                if (button.name.endsWith('-submit')) {
                    this.check(Number(button.closest('[data-slot]').dataset.slot));
                }
            }
        }, true);
        const touched = (event) => {
            const question = event.target.closest?.('[data-slot]');
            if (question) {
                this.remember(Number(question.dataset.slot));
            }
        };
        ['pointerdown', 'keydown', 'focusin'].forEach((name) => this.form.addEventListener(name, touched, true));
        this.form.addEventListener('input', () => this.soon(700));
        this.form.addEventListener('change', () => this.soon(100));
        ['pointerup', 'keyup'].forEach((name) => document.addEventListener(name, () => this.soon(900)));
        this.root.addEventListener('click', (event) => {
            const go = event.target.closest('[data-go]');
            const button = event.target.closest('[data-do]');
            if (go) {
                this.go(Number(go.dataset.go));
            } else if (button) {
                this[`do${button.dataset.do}`](button);
            }
        });
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                this.look();
            } else {
                this.ask();
            }
        });
        window.addEventListener('online', () => {
            this.saver.hurry();
            this.ask();
        });
        window.addEventListener('beforeunload', (event) => {
            if (!this.leaving && !this.saver.isIdle()) {
                event.preventDefault();
            }
        });
        window.addEventListener('pagehide', () => {
            sessionStorage.setItem(`${this.key}-window`, this.window);
            if (!this.leaving) {
                // For example after the session has ended: what is not saved is offered again when the page is back.
                this.look();
                this.keep(this.saver.open());
            }
        });
        window.addEventListener('pageshow', (event) => event.persisted && this.reload());
    }

    // ----- Saving -----

    /**
     * Notes how a question looked before somebody touched it. Scripts of questions fill some fields when they start.
     *
     * @param {number} slot
     */
    remember(slot) {
        const question = this.questions.get(slot);
        if (question && question.stored === null) {
            question.stored = fingerprint(collect(this.form, question.prefix));
        }
    }

    /**
     * Looks for changes in a moment.
     *
     * @param {number} delay
     */
    soon(delay) {
        if (this.writes) {
            clearTimeout(this.looktimer);
            this.looktimer = setTimeout(() => this.look(), delay);
        }
    }

    /**
     * Saves the present question if it has changed.
     */
    look() {
        const question = this.questions.get(this.slot);
        if (!this.writes || !this.mine || this.saver.stopped || !question || question.info) {
            return;
        }
        const editor = question.element.querySelector('textarea[name]') && window.tinyMCE;
        if (editor) {
            // Only when all editors of the question have started. Before that, their text would look empty.
            const areas = [...question.element.querySelectorAll('textarea[name]')].map((area) => editor.get(area.id));
            if (areas.some((area) => area && !area.initialized)) {
                return;
            }
            areas.forEach((area) => area?.save());
        }
        if (question.stored === null) {
            if (editor) {
                this.remember(this.slot);
            }
            return;
        }
        const fields = collect(this.form, question.prefix);
        const print = fingerprint(fields);
        if (print !== question.stored) {
            question.stored = print;
            this.saver.add(this.slot, fields);
            this.showSaved('saving');
        }
    }

    /**
     * An answer has reached the server.
     *
     * @param {number} slot
     * @param {object} reply
     * @param {object} job
     */
    stored(slot, reply, job) {
        this.alert.clear();
        if (reply.status === 'saved' || reply.status === 'same') {
            const answer = this.answers.get(slot);
            Object.assign(answer, {
                revision: reply.revision,
                status: reply.answerstatus,
                summary: reply.summary,
                userid: reply.userid,
                time: reply.time,
            });
            this.changedat = Date.now();
            if (this.saver.isIdle()) {
                this.showSaved('saved', reply.time);
            }
            this.paint();
            if (job.check) {
                this.reload();
            }
            return;
        }
        if (reply.status === 'over') {
            this.leave();
            return;
        }
        // Somebody else types now, or the question was changed or closed meanwhile. What was typed here is kept for choosing.
        this.lose([job, ...this.saver.stop()]);
    }

    /**
     * Keeps answers that could not be saved, and loads the page with the state of the server.
     *
     * @param {object[]} jobs
     */
    lose(jobs) {
        this.keep(jobs);
        this.reload();
    }

    /**
     * Keeps answers in this tab, until the person has chosen what happens with them.
     *
     * @param {object[]} jobs
     */
    keep(jobs) {
        const kept = jobs.map(({slot, fields}) => ({
            slot, fields, text: describe(this.questions.get(slot).element, fields),
        }));
        if (kept.length) {
            sessionStorage.setItem(`${this.key}-kept`, JSON.stringify(kept));
        }
    }

    /**
     * A request did not get through. It is repeated by itself.
     *
     * @param {Error} error
     */
    notStored(error) {
        this.showSaved('unsaved');
        if (error.kind === 'refused') {
            // Too long, or not in this team any more. Repeating does not help.
            this.saver.stop();
            this.questions.forEach((question) => {
                question.stored = null;
            });
            this.saver.stopped = false;
        }
        if (error.kind !== 'paused') {
            this.alert.show(error);
        }
    }

    /**
     * Checks an answer, where the rules allow it.
     *
     * @param {number} slot
     */
    check(slot) {
        if (this.mine && !this.checking) {
            this.checking = true;
            const question = this.questions.get(slot);
            const fields = collect(this.form, question.prefix);
            question.stored = fingerprint(fields);
            this.saver.add(slot, fields, true);
            this.showSaved('saving');
        }
    }

    /**
     * Shows whether everything is saved.
     *
     * @param {string} state
     * @param {number} time
     */
    showSaved(state, time = 0) {
        const element = this.region('saved');
        element.hidden = false;
        element.className = `twostage-saved twostage-saved-${state}`;
        element.textContent = this.text(state, time
            ? new Date(time * 1000).toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'})
            : '');
    }

    // ----- News -----

    /**
     * Asks for news, more often while something is going on.
     */
    async ask() {
        clearTimeout(this.asktimer);
        if (document.hidden || this.leaving) {
            return;
        }
        const began = Date.now();
        // Somebody who only follows would be logged out after a while on some sites.
        const active = began - (this.activeat ?? 0) > 240000;
        let delay = 10000;
        try {
            const news = await call('get_team_state', {...this.who(), known: this.revision, since: this.since}, {active});
            if (active) {
                this.activeat = began;
            }
            if (this.saver.isIdle() || this.alert.kind !== 'offline') {
                this.alert.clear();
            }
            this.take(news);
            delay = Date.now() - this.changedat < 20000 ? 4000 : 10000;
            delay = Math.max(delay, 4 * (Date.now() - began));
            this.failures = 0;
        } catch (error) {
            this.failures = (this.failures ?? 0) + 1;
            this.alert.show(error);
            if (error.kind === 'refused') {
                // Moved to another team, or taken out of the course. The waiting room says what is going on.
                setTimeout(() => this.leave(), 3000);
                return;
            }
            delay = Math.min(20000, 3000 * this.failures);
        }
        clearTimeout(this.asktimer);
        this.asktimer = setTimeout(() => this.ask(), delay * (0.9 + Math.random() * 0.2));
    }

    /**
     * Takes news over.
     *
     * @param {object} news
     * @param {boolean} first
     */
    take(news, first = false) {
        if (!first && news.revision < this.revision) {
            // A slow reply that was overtaken by a newer one.
            return;
        }
        this.offset = news.now - Date.now() / 1000;
        if (news.changed) {
            this.changedat = first ? this.changedat : Date.now();
            this.members = new Map(news.members.map((member) => [member.id, member]));
            this.opinions = news.opinions;
            news.answers.forEach((answer) => this.takeAnswer(answer, first));
            this.since = news.now;
        }
        const before = this.news;
        this.news = news;
        this.revision = news.revision;
        if (news.state !== 'running' && news.state !== 'paused') {
            this.leave();
            return;
        }
        if (!first) {
            this.takeKeyboard(news, before);
        }
        if (this.leaving) {
            return;
        }
        if (before && before.state !== news.state) {
            this.say(news.state === 'paused' ? this.region('paused').textContent : '');
            this.saver.hurry();
        }
        this.paint();
    }

    /**
     * Takes one answer over.
     *
     * @param {object} answer
     * @param {boolean} first
     */
    takeAnswer(answer, first) {
        const question = this.questions.get(answer.slot);
        if (!question) {
            return;
        }
        const old = this.answers.get(answer.slot);
        if (old && old.revision > answer.revision) {
            return;
        }
        this.answers.set(answer.slot, answer);
        if (!this.saver.current || this.saver.current.slot !== answer.slot) {
            this.saver.revisions.set(answer.slot, answer.revision);
        }
        if (first || this.writes || !answer.fields || old?.revision === answer.revision) {
            return;
        }
        const fields = JSON.parse(answer.fields);
        const own = question.element.querySelector('input[name$=":sequencecheck"]')?.value;
        question.stale = question.element.dataset.mirrored !== '1' || (own !== undefined && own !== counter(fields));
        if (!question.stale) {
            show(question.element, fields);
        } else if (own !== undefined && own !== counter(fields)) {
            question.feedback = true;
            // The whole team should see at once whether a try was right. Only somebody who is writing a reason is left alone.
            if (this.slot === answer.slot && this.region('reason').hidden && !this.root.querySelector('dialog[open]')) {
                this.reload();
            }
        }
    }

    /**
     * Who types has changed.
     *
     * @param {object} news
     * @param {object} before
     */
    takeKeyboard(news, before) {
        const mine = news.mine && news.writerid === this.me;
        if (mine && !this.writes) {
            // The questions have to be loaded once more, now for typing.
            this.say(this.text('passedtoyou'));
            this.reload();
            return;
        }
        if (this.writes && news.writerid !== this.me) {
            this.look();
            this.lose(this.saver.stop());
            return;
        }
        this.mine = mine;
        if (before && before.writerid !== news.writerid) {
            this.say(this.whoText());
        }
        this.lock();
        this.offerKept();
    }

    // ----- What is shown -----

    /**
     * Shows a question.
     *
     * @param {number} slot Place, or 0 for the overview.
     * @param {boolean} focus
     */
    go(slot, focus = true) {
        this.look();
        if (!this.questions.has(slot) && slot !== 0) {
            slot = [...this.questions.keys()][0];
        }
        this.slot = slot;
        sessionStorage.setItem(`${this.key}-slot`, slot);
        const question = this.questions.get(slot);
        if (question?.feedback) {
            this.reload();
            return;
        }
        this.questions.forEach(({element}, key) => {
            element.classList.toggle('twostage-away', key !== slot);
            element.toggleAttribute('inert', key !== slot);
        });
        this.region('overview').hidden = slot !== 0;
        this.region('reason').hidden = true;
        // Pictures with places to drop something measure themselves when the size changes.
        window.dispatchEvent(new Event('resize'));
        this.paint();
        if (focus) {
            const heading = (question?.element ?? this.region('overview')).querySelector('h3');
            heading.focus({preventScroll: true});
            window.scrollTo({top: 0, behavior: 'instant'});
        }
    }

    /**
     * Brings everything around the questions up to date.
     */
    paint() {
        if (!this.news) {
            return;
        }
        const {writerid, free, askedby} = this.news;
        const writer = this.members.get(writerid);
        this.region('whoinitials').textContent = writer?.initials ?? '?';
        this.region('who').classList.toggle('twostage-typing', Boolean(writer) && !free);
        this.region('whotext').textContent = this.whoText();
        const elsewhere = writerid === this.me && !this.mine && this.heardonce;
        this.button('take').hidden = writerid === this.me || !free;
        this.button('here').hidden = !elsewhere;
        this.button('ask').hidden = writerid === this.me || free;
        this.button('ask').disabled = askedby === this.me;
        this.asktext ??= this.button('ask').textContent;
        this.button('ask').textContent = askedby === this.me ? this.text('asked') : this.asktext;
        this.button('handover').hidden = !this.mine || this.members.size < 2;
        const asks = this.mine && askedby && askedby !== this.me ? this.members.get(askedby) : null;
        this.region('asked').hidden = !asks;
        if (asks) {
            this.region('askedtext').textContent = this.text('asks', asks.name);
            if (this.said.asks !== askedby) {
                this.say(this.text('asks', asks.name));
            }
        }
        this.said.asks = asks ? askedby : 0;
        this.region('paused').hidden = this.news.state !== 'paused';
        this.paintDots();
        this.paintQuestion();
        if (this.slot === 0) {
            this.paintOverview();
        }
        const slots = [...this.questions.keys()];
        this.button('back').disabled = this.slot === slots[0];
        this.button('next').hidden = this.slot === 0 || this.slot === slots[slots.length - 1];
        this.button('overview').hidden = this.slot === 0;
        this.button('overview').classList.toggle('twostage-main', this.button('next').hidden);
    }

    /**
     * A button of the page.
     *
     * @param {string} name
     * @returns {HTMLButtonElement}
     */
    button(name) {
        return this.root.querySelector(`[data-do="${name}"]`);
    }

    /**
     * Sentence about who types.
     *
     * @returns {string}
     */
    whoText() {
        const {writerid, free} = this.news;
        if (writerid === this.me) {
            return this.text(this.mine || !this.heardonce ? 'typesyou' : 'typesother');
        }
        const writer = this.members.get(writerid);
        return !writer || free ? this.text('typesnobody') : this.text('types', writer.name);
    }

    /**
     * Whether somebody sees the present answer differently.
     *
     * @param {number} slot
     * @returns {boolean}
     */
    differs(slot) {
        return this.opinions.some((opinion) => opinion.slot === slot && !opinion.agrees);
    }

    /**
     * Number of each question, with what has been done.
     */
    paintDots() {
        this.region('dots').querySelectorAll('[data-go]').forEach((dot) => {
            const slot = Number(dot.dataset.go);
            const status = this.answers.get(slot)?.status ?? 'empty';
            const differs = this.differs(slot);
            dot.classList.toggle('twostage-dotdone', ['complete', 'closed'].includes(status));
            dot.classList.toggle('twostage-dotpart', status === 'partial');
            dot.classList.toggle('twostage-dotdiffers', differs);
            dot.setAttribute('aria-current', slot === this.slot ? 'true' : 'false');
            const words = [this.questions.get(slot).element.querySelector('h3').textContent, this.text(`qstatus_${status}`)];
            dot.setAttribute('aria-label', words.concat(differs ? this.text('qdiffer') : []).join(', '));
        });
    }

    /**
     * What the members think about the present question.
     */
    paintQuestion() {
        const question = this.questions.get(this.slot);
        const answer = this.answers.get(this.slot);
        this.region('opinions').hidden = !question || question.info;
        if (!question || question.info || !answer) {
            return;
        }
        const line = question.element.querySelector('[data-region="answer"]');
        line.hidden = this.writes || !question.stale;
        const words = answer.summary || this.text('noanswer');
        line.querySelector('[data-region="answertext"]').textContent = this.text('teamanswer', words);
        const given = answer.revision > 0 && answer.status !== 'empty';
        const opinions = new Map(this.opinions.filter((opinion) => opinion.slot === this.slot).map((o) => [o.userid, o]));
        this.region('mates').replaceChildren(...[...this.members.values()].map((member) => {
            const opinion = opinions.get(member.id);
            const state = member.id === this.news.writerid && !this.news.free
                ? 'typing'
                : this.stateOf(member, answer, opinion, given);
            return this.mate(member, state);
        }));
        this.region('reasons').replaceChildren(...[...opinions.values()].filter((o) => !o.agrees && o.reason).map((opinion) => {
            const row = document.createElement('p');
            const name = document.createElement('strong');
            name.textContent = `${this.members.get(opinion.userid)?.name ?? ''}: `;
            row.append(name, opinion.reason);
            return row;
        }));
        const own = opinions.get(this.me);
        const may = given && !this.writes && answer.userid !== this.me && this.news.open;
        this.region('vote').hidden = !may;
        this.button('agree').setAttribute('aria-pressed', own?.agrees === true ? 'true' : 'false');
        this.button('differ').setAttribute('aria-pressed', own?.agrees === false ? 'true' : 'false');
        if (!may || own?.agrees !== false) {
            this.region('reason').hidden = true;
        } else if (this.region('reason').hidden) {
            this.region('reason').hidden = false;
            this.root.querySelector('#twostage-reason').value = own.reason;
        }
    }

    /**
     * What a member has to do with the present answer.
     *
     * @param {object} member
     * @param {object} answer
     * @param {object|undefined} opinion
     * @param {boolean} given
     * @returns {string}
     */
    stateOf(member, answer, opinion, given) {
        if (opinion) {
            return opinion.agrees ? 'agrees' : 'differs';
        }
        if (given && answer.userid === member.id) {
            return 'wrotethis';
        }
        return given ? 'notyet' : '';
    }

    /**
     * One member with initials, name and state.
     *
     * @param {object} member
     * @param {string} state
     * @returns {HTMLLIElement}
     */
    mate(member, state) {
        const row = document.createElement('li');
        row.className = `twostage-mate twostage-mate-${state || 'none'}`;
        const avatar = document.createElement('span');
        avatar.className = 'twostage-avatar';
        avatar.setAttribute('aria-hidden', 'true');
        avatar.textContent = member.initials;
        const words = document.createElement('span');
        const name = document.createElement('span');
        name.className = 'twostage-matename';
        name.textContent = member.id === this.me ? `${member.name} (${this.text('you')})` : member.name;
        const small = document.createElement('small');
        small.textContent = state && this.text(state);
        words.append(name, small);
        row.append(avatar, words);
        return row;
    }

    /**
     * List of all questions before handing in.
     */
    paintOverview() {
        const open = [];
        const rows = [];
        this.questions.forEach((question, slot) => {
            if (question.info) {
                return;
            }
            const status = this.answers.get(slot)?.status ?? 'empty';
            if (status === 'empty' || status === 'partial') {
                open.push(slot);
            }
            const row = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.go = slot;
            button.className = `twostage-overviewitem twostage-item-${status}`;
            const title = document.createElement('span');
            title.textContent = question.element.querySelector('h3').textContent;
            const state = document.createElement('span');
            state.textContent = this.text(`qstatus_${status}`);
            button.append(title, state);
            if (this.differs(slot)) {
                const differs = document.createElement('span');
                differs.className = 'twostage-level twostage-look';
                differs.textContent = this.text('qdiffer');
                button.append(differs);
            }
            row.append(button);
            rows.push(row);
        });
        // The list is made again only when it differs, so that the focus stays where it is.
        const list = this.region('overviewlist');
        const html = rows.map((row) => row.outerHTML).join('');
        if (list.dataset.print !== html) {
            const focused = list.contains(document.activeElement) ? document.activeElement.dataset.go : null;
            list.replaceChildren(...rows);
            list.dataset.print = html;
            list.querySelector(`[data-go="${focused}"]`)?.focus();
        }
        this.openText = open.length ? this.text('openquestions', open.length) : this.text('allanswered');
        this.region('overviewtext').textContent = this.openText;
        this.region('onlywriter').hidden = this.mine;
        this.button('handin').hidden = !this.mine;
    }

    /**
     * Lets nobody type while the round stands still or is over, or while another window types.
     */
    lock() {
        const open = this.writes && this.mine && this.news.state === 'running' && this.left() > 0;
        this.form.classList.toggle('twostage-locked', this.writes && !open);
        this.questions.forEach(({element}) => {
            element.querySelector('.twostage-qbody').toggleAttribute('inert', this.writes && !open);
        });
    }

    /**
     * Seconds until the end.
     *
     * @returns {number}
     */
    left() {
        const now = this.news.state === 'paused' ? this.news.timepaused : Date.now() / 1000 + this.offset;
        return this.news.timeend - now;
    }

    /**
     * Moves the clock on.
     */
    tick() {
        if (this.leaving) {
            return;
        }
        const left = Math.max(0, Math.ceil(this.left()));
        const clock = this.region('time');
        const two = (number) => String(number).padStart(2, '0');
        clock.textContent = left >= 3600
            ? `${Math.floor(left / 3600)}:${two(Math.floor(left / 60) % 60)}:${two(left % 60)}`
            : `${Math.floor(left / 60)}:${two(left % 60)}`;
        clock.classList.toggle('twostage-timelow', left <= 300 && left > 60);
        clock.classList.toggle('twostage-timeend', left <= 60);
        [[300, 'closesoon'], [60, 'closeverysoon']].forEach(([limit, key]) => {
            if (left > limit) {
                this.said[key] = false;
            } else if (!this.said[key] && left > limit - 15) {
                this.said[key] = true;
                this.say(this.text(key));
            }
        });
        if (this.news.state === 'running' && this.left() <= 0) {
            if (!this.ending) {
                this.ending = true;
                this.look();
                this.lock();
                this.say(this.text('timeover'));
                this.region('whotext').textContent = this.text('timeover');
            }
            // The server hands in once the time for late saves is over.
            if (this.left() < -GRACE - 1 && Math.round(-this.left()) % 3 === 0) {
                this.ask();
            }
        } else if (this.ending) {
            // More time was given.
            this.ending = false;
            this.lock();
            this.paint();
        }
    }

    /**
     * Says something to screen readers.
     *
     * @param {string} text
     */
    say(text) {
        this.region('said').textContent = text;
    }

    // ----- What people do -----

    /**
     * Sends something and takes the news in the reply over.
     *
     * @param {string} service
     * @param {object} args
     * @returns {Promise<string>} Status, empty when it did not work.
     */
    async send(service, args) {
        if (this.sending) {
            return '';
        }
        this.sending = true;
        try {
            const reply = await call(service, {...this.who(), ...args}, {active: true});
            this.alert.clear(true);
            if (service === 'keyboard' && args.action === 'take' && reply.status === 'done') {
                this.reload();
                return reply.status;
            }
            this.take(reply.news);
            return reply.status;
        } catch (error) {
            this.alert.show(error);
            return '';
        } finally {
            this.sending = false;
        }
    }

    /**
     * Takes the keyboard.
     */
    async dotake() {
        const status = await this.send('keyboard', {action: 'take'});
        if (status === 'busy') {
            this.alert.show({kind: 'refused', text: this.text('keyboardtaken')});
        }
    }

    /**
     * Goes on typing in this window instead of another one.
     */
    dohere() {
        this.dotake();
    }

    /**
     * Asks for the keyboard.
     */
    doask() {
        this.send('keyboard', {action: 'ask'});
    }

    /**
     * Does not pass the keyboard on now.
     */
    dokeep() {
        this.send('keyboard', {action: 'keep'});
    }

    /**
     * Passes the keyboard to the person who has asked.
     */
    dogive() {
        this.pass({action: 'pass', touserid: this.news.askedby});
    }

    /**
     * Gives the keyboard up.
     */
    dofree() {
        this.doclose();
        this.pass({action: 'free'});
    }

    /**
     * Passes the keyboard on after everything is saved.
     *
     * @param {object} args
     */
    async pass(args) {
        this.look();
        if (!this.saver.isIdle() && this.alert.kind === 'offline') {
            this.alert.element.scrollIntoView({block: 'nearest'});
            return;
        }
        if (await this.saver.idle()) {
            await this.send('keyboard', args);
        }
    }

    /**
     * Opens the list of people who could type.
     */
    dohandover() {
        this.region('handlist').replaceChildren(...[...this.members.values()].filter((m) => m.id !== this.me).map((member) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'twostage-btn twostage-handitem';
            button.dataset.do = 'passto';
            button.dataset.userid = member.id;
            button.textContent = member.name;
            return button;
        }));
        this.dialog('handover').showModal();
    }

    /**
     * Passes the keyboard to a person of the list.
     *
     * @param {HTMLButtonElement} button
     */
    dopassto(button) {
        this.doclose();
        this.pass({action: 'pass', touserid: Number(button.dataset.userid)});
    }

    /**
     * A dialogue of the page.
     *
     * @param {string} name
     * @returns {HTMLDialogElement}
     */
    dialog(name) {
        return this.root.querySelector(`[data-dialog="${name}"]`);
    }

    /**
     * Closes the open dialogue.
     */
    doclose() {
        this.root.querySelector('dialog[open]')?.close();
    }

    /**
     * Question before.
     */
    doback() {
        const slots = [...this.questions.keys()];
        this.go(this.slot === 0 ? slots[slots.length - 1] : slots[slots.indexOf(this.slot) - 1]);
    }

    /**
     * Next question.
     */
    donext() {
        const slots = [...this.questions.keys()];
        this.go(slots[slots.indexOf(this.slot) + 1]);
    }

    /**
     * List of all questions.
     */
    dooverview() {
        this.go(0);
    }

    /**
     * Loads the question again with the answer of the team in it.
     */
    doreload() {
        this.reload();
    }

    /**
     * Stores an opinion.
     *
     * @param {boolean} agrees
     * @param {string} reason
     */
    async opine(agrees, reason = '') {
        const revision = this.answers.get(this.slot).revision;
        const status = await this.send('set_opinion', {slot: this.slot, revision, agrees, reason});
        if (status === 'conflict') {
            this.alert.show({kind: 'refused', text: this.text('answerchanged')});
        }
    }

    /**
     * Agrees.
     */
    doagree() {
        this.opine(true);
    }

    /**
     * Sees it differently. The field for a reason appears with the reply.
     */
    async dodiffer() {
        await this.opine(false);
        this.root.querySelector('#twostage-reason').focus();
    }

    /**
     * Gives a reason.
     */
    dosay() {
        this.opine(false, this.root.querySelector('#twostage-reason').value.trim());
    }

    /**
     * Asks once before handing in.
     */
    dohandin() {
        this.look();
        this.region('handintext').textContent = this.openText;
        this.dialog('handin').showModal();
    }

    /**
     * Hands in.
     */
    async dohandinnow() {
        this.doclose();
        if (!await this.saver.idle()) {
            return;
        }
        let status = await this.send('hand_in', {revision: this.revision});
        if (status === 'conflict') {
            // Only an opinion or a question for the keyboard came in between: the own answers are all saved.
            status = await this.send('hand_in', {revision: this.revision});
        }
        if (status === 'lease') {
            this.alert.show({kind: 'refused', text: this.text('handinlease')});
        }
    }

    /**
     * Shows an answer that could not be saved beside the saved one.
     */
    offerKept() {
        this.heardonce = true;
        this.kept ??= JSON.parse(sessionStorage.getItem(`${this.key}-kept`) || '[]');
        const [next] = this.kept;
        if (!next || this.dialog('versions').open) {
            return;
        }
        const question = this.questions.get(next.slot);
        const same = question && (next.text === this.answers.get(next.slot)?.summary
            || fingerprint(collect(this.form, question.prefix)) === fingerprint(next.fields));
        if (!question || same) {
            // It had reached the server after all, only the reply was lost.
            this.dokeepsaved();
            return;
        }
        this.go(next.slot, false);
        const answer = this.answers.get(next.slot);
        this.region('versionsaved').textContent = answer?.summary || this.text('noanswer');
        this.region('versionmine').textContent = next.text || this.text('noanswer');
        // Only the person who types can put the own version in. Everybody else can read it out.
        this.button('usemine').hidden = !this.mine;
        this.dialog('versions').showModal();
    }

    /**
     * The saved version stays.
     */
    dokeepsaved() {
        this.kept.shift();
        sessionStorage.setItem(`${this.key}-kept`, JSON.stringify(this.kept));
        this.doclose();
        this.offerKept();
    }

    /**
     * The own version is saved after all.
     */
    dousemine() {
        const {slot, fields} = this.kept[0];
        this.dokeepsaved();
        this.saver.add(slot, fields);
        // Widgets such as drag and drop read their fields only when they start.
        this.reloadWhenSaved();
    }

    /**
     * Loads the page again after everything is saved.
     */
    async reloadWhenSaved() {
        if (await this.saver.idle()) {
            this.reload();
        }
    }

    /**
     * Loads the page again, at the same question.
     */
    reload() {
        if (!this.leaving) {
            this.leaving = true;
            this.root.inert = true;
            window.location.reload();
        }
    }

    /**
     * The round is over for this team.
     */
    leave() {
        if (!this.leaving) {
            this.leaving = true;
            sessionStorage.removeItem(`${this.key}-kept`);
            window.location.assign(this.data.leave);
        }
    }
}

/**
 * Starts the script.
 */
export const init = () => {
    const root = document.querySelector('[data-region="twostage-team"]');
    new TeamPage(root).start();
};
