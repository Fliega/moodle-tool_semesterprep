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
 * The course matrix: which cells are sent, what stays when it fails, and filling many rows.
 *
 * @module     tool_semesterprep/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, load, page, refusal, seen, server, settle, template, text, texts, type} from './kit/moodle.mjs';

const SAVE = 'tool_semesterprep_apply_bulk_update';
const saved = {snapshotid: 7, changed: 2, conflicts: 0, problems: []};
const names = {show: 'Shown', hide: 'Hidden', stealth: 'Available'};

const cell = (field, value, options = []) => ({
    field, value, label: field, text: value, isnumber: field === 'maxgrade', locked: !options.length && field !== 'maxgrade', reason: 'Not possible',
    blank: !value, options: options.map((option) => ({value: option, name: names[option] ?? option, selected: option === value})),
});

const open = async() => {
    page(template('course_matrix', {
        courseid: 5, empty: false, hasweights: true, weights: [{id: 9, name: 'Homework', weight: '40', natural: true, locked: false}],
        fills: [{name: 'Visibility', options: [{value: 'visible:hide', name: 'Hidden'}]}, {name: 'Late', options: [{value: 'late:7', name: '7'}]}],
        rows: [
            {id: 3, name: 'Essay & p<0.05', type: 'Assignment', url: '#', cells: [
                cell('visible', 'show', ['show', 'hide']), cell('late', 'always', ['always', 'never', '7']), cell('maxgrade', '100')]},
            {id: 4, name: 'Notes', type: 'Page', url: '#', cells: [cell('visible', 'stealth', ['stealth', 'show', 'hide']), cell('late', '')]},
        ],
    }));
    const {init} = await load('matrix');
    init();
    await settle();
    return document.querySelector('[data-region="semprep-matrix"]');
};
const at = (id) => document.getElementById(`semprep-${id}`);
const press = async(action) => {
    document.querySelector(`[data-action="semprep-${action}"]`).click();
    await settle();
};
const message = () => document.querySelector('[data-region="semprep-message"]').textContent;
const tick = (...ids) => ids.forEach((id) => at(`row-${id}`).click());

test('only changed cells are sent, each with the value of before', async() => {
    await open();
    server.answers({[SAVE]: saved});
    choose(at('visible-4'), 'hide');
    type(at('weight-9'), '35.5');
    await settle();
    assert.equal(document.querySelector('[data-region="semprep-count"]').textContent, text('js_edits', undefined, 2));
    await press('save');
    assert.deepEqual(server.named(SAVE).map(({args}) => args), [{courseid: 5, edits: [
        {target: 'cm', id: 4, field: 'visible', value: 'hide', old: 'stealth'},
        {target: 'weight', id: 9, field: 'weight', value: '35.5', old: '40'},
    ]}]);
});

test('while the changes are being saved nobody can type into the table, and two clicks send once', async() => {
    const root = await open();
    let answer;
    server.answers({[SAVE]: () => new Promise((resolve) => {
        answer = resolve;
    })});
    choose(at('visible-3'), 'hide');
    await press('save');
    await press('save');
    assert.deepEqual([...root.querySelectorAll('table')].map((table) => table.inert), [true, true]);
    assert.equal(server.named(SAVE).length, 1);
    answer({...saved, problems: [{id: 3, field: 'visible', reason: 'sectionhidden', message: 'The section is hidden.'}]});
    await settle();
    assert.deepEqual([...root.querySelectorAll('table')].map((table) => table.inert), [false, false]);
    assert.equal(message(), text('js_refused', undefined, 1));
    assert.equal(at('visible-3-problem').textContent, 'The section is hidden.');
    assert.ok(document.activeElement === at('visible-3'));
    assert.equal(at('visible-3').value, 'hide');
});

for (const [state, code] of [['refused', 'js_offline'], ['down', 'js_offline'], ['garbage', 'js_offline'], ['loggedout', 'js_session']]) {
    test(`server ${state}: the edits stay and can be sent again`, async() => {
        const root = await open();
        choose(at('visible-3'), 'hide');
        server.state = state;
        await press('save');
        assert.equal(message(), texts[code]);
        assert.equal(at('visible-3').value, 'hide');
        assert.equal(root.querySelector('table').inert, false);
        assert.deepEqual(seen.signin, []);
        server.state = 'ok';
        server.answers({[SAVE]: saved});
        await press('save');
        assert.equal(server.named(SAVE).at(-1).args.edits.length, 1);
    });
}

test('after a new login in another tab the edits are saved with the new key', async() => {
    await open();
    const config = stubsOfMoodle('core/config');
    server.answers({
        [SAVE]: () => {
            if (config.sesskey !== 'fresh') {
                throw refusal('invalidsesskey');
            }
            return saved;
        },
        'page.php': 'M.cfg = {"sesskey":"fresh","userId":3}',
    });
    choose(at('visible-3'), 'hide');
    await press('save');
    assert.equal(server.named(SAVE).length, 2);
    assert.notEqual(message(), texts.js_session);
});

test('a value for many rows reaches only the cells that can have it', async() => {
    await open();
    tick(3, 4);
    choose(at('fill'), 'late:7');
    await press('fill');
    assert.equal(at('late-3').value, '7');
    assert.equal(message(), text('js_filled', undefined, {done: 1, left: 1}));
    assert.equal(server.requests.length, 0);
    choose(at('fill'), 'maxgrade');
    type(at('fill-value'), '40');
    await press('fill');
    assert.equal(at('maxgrade-3').value, '40');
    await press('discard');
    assert.deepEqual([at('late-3').value, at('maxgrade-3').value], ['always', '100']);
});

test('a row that the search hides is not changed by accident', async() => {
    await open();
    tick(3, 4);
    type(at('search'), 'P<0');
    choose(at('fill'), 'visible:hide');
    await press('fill');
    assert.deepEqual([at('visible-3').value, at('visible-4').value], ['hide', 'stealth']);
});

test('filling without rows or without a value explains itself', async() => {
    await open();
    await press('fill');
    assert.equal(message(), texts.js_norows);
    tick(3);
    await press('fill');
    assert.equal(message(), texts.js_novalue);
});
