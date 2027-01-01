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
 * A full lecture hall against a test site: log in, wait, start, type, hand in at the same moment.
 *
 * Needs Node 20 and the course of seed.php, for example with --students=400 --questions=40, and a two-stage exam in it:
 * node load.mjs --site=http://localhost:8053 --cm=18 --password=... --students=400 --seconds=40
 *
 * It ends with the number of answers the server has confirmed and that are not there afterwards. That has to be 0.
 *
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const options = Object.fromEntries(process.argv.slice(2).map((item) => item.replace(/^--/, '').split('=')));
const {site, password} = options;
const cmid = Number(options.cm);
const students = Number(options.students ?? 400);
const seconds = Number(options.seconds ?? 40);
// Time between two saved answers of a team. In a real round it is a minute or more.
const pace = 1000 * Number(options.pace ?? 20);
const times = {};
const faults = {};
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

/** One browser with its own cookies. */
class Person {
    constructor(name) {
        Object.assign(this, {name, cookies: {}, window: `w-${name}`});
    }

    async request(path, settings = {}, label = 'page', timeout = 30000) {
        const begin = performance.now();
        const stop = new AbortController();
        const timer = setTimeout(() => stop.abort(new Error('timeout')), timeout);
        let response, text;
        try {
            response = await fetch(path.startsWith('http') ? path : site + path, {
                redirect: 'manual', signal: stop.signal, ...settings,
                headers: {...settings.headers, cookie: Object.entries(this.cookies).map((pair) => pair.join('=')).join('; ')},
            });
            text = await response.text();
        } finally {
            clearTimeout(timer);
        }
        response.headers.getSetCookie().forEach((line) => {
            const [name, value] = line.split(';')[0].split(/=(.*)/s);
            this.cookies[name] = value;
        });
        (times[label] ??= []).push(performance.now() - begin);
        if (response.status >= 300 && response.status < 400) {
            return this.request(response.headers.get('location'), {}, `${label} (next)`);
        }
        if (response.status >= 400) {
            throw new Error(`${label}: ${response.status}`);
        }
        this.sesskey = text.match(/"sesskey":"(\w+)"/)?.[1] ?? this.sesskey;
        return text;
    }

    async login() {
        const page = await this.request('/login/index.php', {}, 'login page');
        const logintoken = page.match(/name="logintoken" value="(\w+)"/)?.[1] ?? '';
        await this.request('/login/index.php', {
            method: 'POST', body: new URLSearchParams({username: this.name, password, logintoken}),
        }, 'login');
    }

    async call(service, args, timeout = 8000) {
        const methodname = `mod_twostage_${service}`;
        const text = await this.request(`/lib/ajax/service.php?sesskey=${this.sesskey}&info=${methodname}`, {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify([{index: 0, methodname, args: {cmid, ...args}}]),
        }, service, timeout);
        const replies = JSON.parse(text);
        const [reply] = Array.isArray(replies) ? replies : [{error: true, exception: {message: replies.error}}];
        if (reply.error) {
            throw new Error(`${service}: ${reply.exception.message}`);
        }
        return reply.data;
    }
}

const note = (error) => {
    const text = error.message.slice(0, 120);
    faults[text] = (faults[text] ?? 0) + 1;
};
const crowd = async(people, width, task) => {
    const queue = [...people];
    await Promise.all(Array.from({length: width}, async() => {
        while (queue.length) {
            await task(queue.shift()).catch(note);
        }
    }));
};
const spread = (people, ms, task) => Promise.all(people.map(async(person) => {
    await sleep(Math.random() * ms);
    await task(person).catch(note);
}));
const say = (...text) => console.log(new Date().toISOString().slice(11, 19), ...text);
const field = (html, attribute) => html.match(new RegExp(`data-${attribute}="([^"]*)"`))?.[1];

/** Does something again and again until a moment. */
const repeat = async(until, every, task) => {
    const first = typeof every === 'function' ? 3000 : every;
    await sleep(Math.random() * first);
    let failures = 0;
    while (Date.now() < until) {
        const begin = Date.now();
        await task().then(() => (failures = 0), (error) => {
            failures++;
            note(error);
        });
        // As the page does it: less often when the server is slow or has gone.
        const delay = typeof every === 'function' ? every() : every;
        const pause = failures ? Math.min(20000, 3000 * failures) : Math.max(delay, 4 * (Date.now() - begin));
        await sleep(Math.min(pause, Math.max(0, until - Date.now())));
    }
};

/** One open question of the page, answered with a field that fits. */
const fields = (person, question) => {
    const chosen = question.radios[Math.floor(Math.random() * question.radios.length)];
    const list = [{name: `${question.prefix}:sequencecheck`, value: question.check}];
    list.push({name: `${question.prefix}answer`, value: chosen ?? String(Math.floor(Math.random() * 100))});
    return list;
};

const teacher = new Person('teacher');
const people = Array.from({length: students}, (_, i) => new Person(`s${String(i + 1).padStart(3, '0')}`));
await teacher.login();
await crowd(people, 16, (person) => person.login());
say('logged in', people.filter((person) => person.sesskey).length);

// With --quiz=<course module> the page of the quiz is measured too, first alone and then beside the round.
const beside = (until, label) => options.quiz
    ? repeat(until, 500, () => teacher.request(`/mod/quiz/view.php?id=${options.quiz}`, {}, label))
    : Promise.resolve();
await beside(Date.now() + 10000, 'quiz alone');

await teacher.request(`/mod/twostage/conduct.php?id=${cmid}`, {}, 'exam day page');
await teacher.call('arrange', {groupid: 0, action: 'draw', number: 4}, 60000).catch(note);
await spread(people, 10000, (person) => person.request(`/mod/twostage/view.php?id=${cmid}`, {}, 'waiting page'));
const quiet = Date.now() + 15000;
await Promise.all([
    ...people.map((person) => repeat(quiet, 8000, () => person.call('get_room', {}))),
    repeat(quiet, 5000, () => teacher.call('get_conduct', {groupid: 0})),
]);
say('waited');
let left = 1;
while (left) {
    ({left} = await teacher.call('prepare', {}, 60000));
}
const start = performance.now();
await teacher.call('conduct', {groupid: 0, action: 'start', confirmed: true}, 60000);
say('all teams started in ms', Math.round(performance.now() - start));

await spread(people, 10000, async(person) => {
    const html = await person.request(`/mod/twostage/team.php?id=${cmid}`, {}, 'team page');
    person.teamid = Number(field(html, 'teamid'));
    person.userid = Number(field(html, 'userid'));
    person.questions = [...html.matchAll(/<section class="twostage-card twostage-question"([^>]*)>(.*?)<\/section>/gs)]
        .map(([, head, body]) => {
            const prefix = field(head, 'prefix');
            return {
                slot: Number(field(head, 'slot')), prefix, revision: 0,
                check: body.match(/sequencecheck" value="(\d+)"/)?.[1] ?? '1',
                radios: [...body.matchAll(/<input type="radio"[^>]*value="(\d+)"/g)].map((item) => item[1]),
                usable: body.includes(`name="${prefix}answer"`),
            };
        });
});
const inside = people.filter((person) => person.teamid);
const teams = Map.groupBy(inside, (person) => person.teamid);
say('on the team page', inside.length, 'teams', teams.size);

// One person of each team types, the others look.
const confirmed = new Map();
const end = Date.now() + seconds * 1000;
await Promise.all([beside(end, 'quiz beside'), ...[...teams].flatMap(([teamid, members]) => {
    const [writer] = members;
    const usable = writer.questions.filter((question) => question.usable);
    const base = {teamid, window: writer.window};
    let count = 0;
    const save = async() => {
        const question = usable[count % usable.length];
        const values = {...base, requestid: `r${teamid}-${count++}`, slot: question.slot, fields: fields(writer, question)};
        // The same request is sent again until the server has answered, as the page does it.
        for (let attempt = 0; attempt < 90; attempt++) {
            try {
                const reply = await writer.call('save_answer', {...values, base: question.revision});
                if (['saved', 'same'].includes(reply.status)) {
                    question.revision = reply.revision;
                    question.check = String(Number(question.check) + (reply.status === 'saved' ? 1 : 0));
                    confirmed.set(`${teamid}/${question.slot}`, reply.summary);
                } else {
                    note(new Error(`save: ${reply.status}`));
                }
                return;
            } catch (error) {
                note(error);
                await sleep(1000 + Math.random() * 1000);
            }
        }
        note(new Error('save given up'));
    };
    const look = (person) => async() => {
        const news = await person.call('get_team_state', {
            teamid, window: person.window, known: person.known ?? -1, since: person.since ?? 0,
        });
        if (news.revision !== person.known) {
            person.changedat = Date.now();
        }
        Object.assign(person, {known: news.revision, since: news.now});
    };
    return [
        (async() => {
            await sleep(Math.random() * 10000);
            for (let attempt = 0; attempt < 10; attempt++) {
                try {
                    await writer.call('keyboard', {...base, action: 'take'});
                    break;
                } catch (error) {
                    note(error);
                }
            }
            // The page keeps the keyboard with its requests for news.
            await Promise.all([repeat(end, pace, save), repeat(end, 10000, look(writer))]);
        })(),
        ...members.slice(1).map((person) => repeat(end, () => Date.now() - (person.changedat ?? 0) < 20000 ? 4000 : 10000, look(person))),
    ];
})]);
say('round over, confirmed answers', confirmed.size);

// Read everything back, then hand in within ten seconds.
let lost = 0;
await spread([...teams.values()].map((members) => members[0]), 10000, async(writer) => {
    const news = await writer.call('get_team_state', {teamid: writer.teamid, window: writer.window});
    news.answers.forEach((answer) => {
        const known = confirmed.get(`${writer.teamid}/${answer.slot}`);
        if (known !== undefined && known !== answer.summary) {
            lost++;
            say('differs', writer.teamid, answer.slot, known, answer.summary);
        }
    });
    const mine = {teamid: writer.teamid, window: writer.window};
    const reply = await writer.call('hand_in', {...mine, revision: news.revision}, 30000);
    writer.done = reply.news.state;
});
say('handed in', [...teams.values()].filter(([writer]) => ['handedin', 'marked'].includes(writer.done)).length, 'of', teams.size);

for (const [name, list] of Object.entries(times)) {
    list.sort((a, b) => a - b);
    const at = (share) => String(Math.round(list[Math.min(list.length - 1, Math.floor(list.length * share))])).padStart(6);
    console.log(name.padEnd(24), String(list.length).padStart(6), 'median', at(0.5), '95 %', at(0.95), 'longest', at(1));
}
console.log('faults', JSON.stringify(faults));
console.log('confirmed but lost:', lost);
process.exit(lost ? 1 : 0);
