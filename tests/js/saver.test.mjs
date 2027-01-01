import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {test} from 'node:test';

const source = readFileSync(new URL('../../amd/src/saver.js', import.meta.url), 'utf8');
const {Saver} = await import('data:text/javascript,' + encodeURIComponent(source));
const settle = () => new Promise((resolve) => setImmediate(resolve));

/**
 * A saver whose server answers only when the test says so.
 *
 * @returns {object}
 */
const make = () => {
    const world = {sent: [], settled: [], failed: [], timers: []};
    world.saver = new Saver({
        send: (job) => new Promise((resolve, reject) => world.sent.push({job: {...job}, resolve, reject})),
        settled: (slot, reply) => world.settled.push([slot, reply.status]),
        failed: (error) => world.failed.push(error.kind),
        later: (work) => world.timers.push(work),
    });
    return world;
};

test('sends one after the other, and only the newest of each question', async() => {
    const {saver, sent, settled} = make();
    saver.add(1, {a: '1'});
    saver.add(1, {a: '2'});
    saver.add(1, {a: '3'});
    saver.add(2, {b: '1'});
    assert.equal(sent.length, 1);
    sent[0].resolve({status: 'saved', revision: 1});
    await settle();
    assert.deepEqual(sent[1].job.fields, {a: '3'});
    assert.equal(sent[1].job.base, 1);
    sent[1].resolve({status: 'saved', revision: 2});
    await settle();
    sent[2].resolve({status: 'saved', revision: 1});
    await settle();
    assert.equal(settled.length, 3);
    assert.ok(saver.isIdle());
});

test('repeats a lost request under the same name', async() => {
    const {saver, sent, failed, timers} = make();
    saver.add(1, {a: '1'});
    sent[0].reject({kind: 'offline'});
    await settle();
    assert.deepEqual(failed, ['offline']);
    assert.ok(!saver.isIdle());
    timers[0]();
    assert.equal(sent[1].job.requestid, sent[0].job.requestid);
    saver.hurry();
    assert.equal(sent.length, 2);
});

test('keeps an answer during a pause', async() => {
    const {saver, sent, failed} = make();
    saver.add(1, {a: '1'});
    sent[0].resolve({status: 'paused', revision: 0});
    await settle();
    assert.deepEqual(failed, ['paused']);
    saver.hurry();
    sent[1].resolve({status: 'saved', revision: 1});
    await settle();
    assert.ok(saver.isIdle());
});

test('gives back what was not stored, the newest of each question', async() => {
    const {saver, sent, settled} = make();
    saver.add(1, {a: '1'});
    saver.add(2, {b: '1'});
    saver.add(1, {a: '2'});
    const waiting = saver.idle();
    const left = saver.stop();
    assert.deepEqual(left.map((job) => job.fields), [{b: '1'}, {a: '2'}]);
    assert.equal(await waiting, false);
    sent[0].resolve({status: 'saved', revision: 1});
    await settle();
    assert.deepEqual(settled, []);
});

test('does not forget that an answer has to be checked', async() => {
    const {saver, sent} = make();
    saver.add(1, {a: '1'});
    saver.add(1, {a: '2'}, true);
    saver.add(1, {a: '3'});
    sent[0].resolve({status: 'saved', revision: 1});
    await settle();
    assert.equal(sent[1].job.check, true);
});

test('names what is not stored without stopping', async() => {
    const {saver, sent, settled} = make();
    saver.add(1, {a: 'first'});
    saver.add(2, {b: 'second'});
    assert.deepEqual(saver.open().map(({slot}) => slot), [1, 2]);
    sent[0].resolve({status: 'saved', revision: 1});
    await settle();
    assert.deepEqual(settled, [[1, 'saved']]);
    assert.deepEqual(saver.open().map(({slot}) => slot), [2]);
});
