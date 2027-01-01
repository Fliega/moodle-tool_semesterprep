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
 * Moving dates, undoing, deleting, and waiting for the check in the background.
 *
 * @module     tool_semesterprep/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, page, refusal, seen, send, server, settle, template, text, texts, type} from './kit/moodle.mjs';

const SHIFT = 'tool_semesterprep_apply_date_shift';
const UNDO = 'tool_semesterprep_restore_snapshot';
const AUDIT = 'tool_semesterprep_get_audit';
const message = () => document.querySelector('[data-region="semprep-message"]').textContent;

const open = async(name, context, module = name) => {
    page(template(`course_${name}`, {courseid: 5, ...context}));
    const {init} = await load(module);
    init();
    await settle();
};
const row = (key) => ({key, label: 'Due date', old: 'before', new: 'after', break: '', moved: false, afterterm: false});
const dates = (preview = null) => open('dates', {
    action: '#', startday: '2026-09-07', startdate: '7 September 2026', newstart: '', days: '', hascalendars: true,
    calendars: [{id: 1, name: 'Spring 2027', start: '2027-01-11'}], modes: [{value: 'sameweekday', name: 'Same', selected: true}], preview,
});
const preview = {
    groups: [{name: 'Essay', rows: [row('assign.3.duedate'), row('assign.3.cutoffdate')]}], hash: 'a1', newstart: '2027-01-11', shift: 126,
    calendarid: 1, mode: 'sameweekday', summary: '', movedtext: '', warnings: [], empty: false,
};
const history = () => open('history', {empty: false, entries: [{id: 7, action: 'Dates moved', details: ['Essay']}, {id: 8, action: 'Undone', details: []}]});
const click = async(selector) => {
    document.querySelector(selector).click();
    await settle();
};

afterEach(() => mock.timers.reset());

test('a calendar suggests its first day, but never replaces a typed one', async() => {
    await dates();
    const form = document.querySelector('form');
    const choose = () => {
        form.elements.calendarid.value = '1';
        send(form.elements.calendarid, 'change');
    };
    choose();
    assert.equal(form.elements.newstart.value, '2027-01-11');
    type(form.elements.newstart, '2027-02-01');
    choose();
    assert.equal(form.elements.newstart.value, '2027-02-01');
    type(form.elements.days, '14');
    assert.equal(form.querySelector('[name="by"]:checked').value, 'offset');
});

test('the dates that are left out are named, with the fingerprint of the preview', async() => {
    await dates(preview);
    server.answers({[SHIFT]: {snapshotid: 1, changed: 1, conflicts: 0}});
    document.querySelector('[data-key="assign.3.cutoffdate"]').click();
    await click('[data-action="semprep-apply"]');
    assert.equal(seen.questions[0].question, text('js_datesconfirm', undefined, 1));
    assert.equal(server.requests.length, 0);
    seen.questions[0].answer(true);
    await settle();
    assert.deepEqual(server.named(SHIFT)[0].args, {
        courseid: 5, newstart: '2027-01-11', days: 126, calendarid: 1, mode: 'sameweekday', hash: 'a1', skip: ['assign.3.cutoffdate'],
    });
});

test('a double click asks once, also for an undo', async() => {
    await dates(preview);
    let button = document.querySelector('[data-action="semprep-apply"]');
    button.click();
    button.click();
    await settle();
    assert.equal(seen.questions.length, 1);
    seen.questions[0].answer(false);
    await settle();
    button.click();
    await settle();
    assert.equal(seen.questions.length, 2, 'it can be asked again after a no');
    assert.equal(server.requests.length, 0);

    await history();
    button = document.querySelector('[data-action="semprep-undo"]');
    button.click();
    button.click();
    await settle();
    assert.equal(seen.questions.length, 1);
});

test('the texts of the question are there before the connection is lost', async() => {
    await history();
    for (const key of ['undo', 'js_undoconfirm', 'js_undone', 'js_undoneconflicts']) {
        assert.ok(seen.prefetched.includes(`tool_semesterprep/${key}`), key);
    }
});

test('a refused change is explained, and the button works again', async() => {
    await history();
    const button = document.querySelector('[data-action="semprep-undo"]');
    for (const [answer, state, expected] of [
        [refusal('error_restored', texts.error_restored), 'ok', texts.error_restored], [{}, 'refused', texts.js_offline],
        [{}, 'loggedout', texts.js_session],
    ]) {
        server.state = state;
        server.answers({[UNDO]: answer});
        button.click();
        await settle();
        seen.questions.at(-1).answer(true);
        await settle();
        assert.equal(message(), expected);
        assert.equal(button.disabled, false);
    }
    assert.equal(server.named(UNDO)[0].args.snapshotid, 7);
});

test('the page asks for the result every five seconds, slower after a failure, and not for ever', async() => {
    mock.timers.enable({apis: ['setTimeout']});
    await open('overview', {hasprofiles: true, profiles: [{id: 1, name: 'Standard'}], running: true, hasaudit: false, areas: []}, 'audit');
    const wait = async(ms) => {
        mock.timers.tick(ms);
        await settle();
        return server.named(AUDIT).length;
    };
    server.answers({[AUDIT]: {running: true, finished: false}});
    assert.equal(await wait(4999), 0);
    assert.equal(await wait(1), 1);
    assert.equal(await wait(5000), 2);
    server.state = 'refused';
    for (const [ms, number] of [[5000, 3], [10000, 4], [15000, 5], [20000, 6], [25000, 7], [600000, 7]]) {
        assert.equal(await wait(ms), number);
    }
    assert.equal(message(), texts.js_offline);
});

test('a page in the background does not ask, and an ended login stops the questions', async() => {
    mock.timers.enable({apis: ['setTimeout']});
    await open('overview', {hasprofiles: true, profiles: [{id: 1, name: 'Standard'}], running: true, hasaudit: false, areas: []}, 'audit');
    Object.defineProperty(document, 'hidden', {value: true, configurable: true});
    mock.timers.tick(5000);
    await settle();
    assert.equal(server.requests.length, 0);
    Object.defineProperty(document, 'hidden', {value: false, configurable: true});
    server.state = 'loggedout';
    send(document, 'visibilitychange');
    await settle();
    assert.equal(message(), texts.js_session);
    const asked = server.requests.length;
    mock.timers.tick(600000);
    await settle();
    assert.equal(server.requests.length, asked);
});

test('a name with signs is shown as text in the question before deleting', async() => {
    page(`<div data-region="semprep-manage"><div data-region="semprep-message"></div>
        <form data-confirm="Delete &quot;<b>Fall</b> & p<0.05&quot;?"><button>x</button></form></div>`);
    const {init} = await load('manage');
    init();
    const form = document.querySelector('form');
    let sent = 0;
    form.submit = () => sent++;
    send(form, 'submit');
    send(form, 'submit');
    await settle();
    assert.deepEqual(seen.questions.map(({question}) => question), ['Delete "&lt;b&gt;Fall&lt;/b&gt; &amp; p&lt;0.05"?']);
    seen.questions[0].answer(true);
    await settle();
    assert.equal(sent, 1);
});
