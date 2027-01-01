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
 * Requests while the server is away, slow or broken, and after the login has ended.
 *
 * @module     tool_semesterprep/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, modules, page, refusal, seen, server, settle, texts} from './kit/moodle.mjs';

const SERVICE = 'tool_semesterprep_get_audit';

const start = async() => {
    page();
    const own = await load('request');
    await own.prepare();
    return own;
};

afterEach(() => mock.timers.reset());

test('every module loads', async() => {
    for (const name of modules()) {
        page();
        assert.ok(await load(name), name);
    }
});

for (const [state, code] of [
    ['refused', 'js_offline'], ['down', 'js_offline'], ['garbage', 'js_offline'], ['loggedout', 'js_session'],
]) {
    test(`server ${state}: a sentence for people, and the page stays`, async() => {
        const {request} = await start();
        server.state = state;
        await assert.rejects(request(SERVICE, {}), {errorcode: code, message: texts[code]});
        assert.deepEqual([seen.signin, seen.went], [[], []]);
    });
}

test('a silent server is given up after two minutes, or sooner when asked', async() => {
    const {request} = await start();
    mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    const ended = [];
    const ask = (name, ...limit) => request(SERVICE, {}, ...limit).catch((error) => ended.push([name, error.errorcode]));
    const both = [ask('change'), ask('check', 20000)];
    await settle();
    mock.timers.tick(20000);
    await settle();
    assert.deepEqual(ended, [['check', 'js_offline']]);
    mock.timers.tick(99999);
    await settle();
    assert.equal(ended.length, 1);
    mock.timers.tick(1);
    await Promise.all(both);
    assert.deepEqual(ended[1], ['change', 'js_offline']);
});

test('two requests that fail at the same moment after a new login both go through with the new key', async() => {
    const {request} = await start();
    const config = stubsOfMoodle('core/config');
    const old = config.sesskey;
    server.answers({
        [SERVICE]: ({courseid}) => {
            if (config.sesskey === old) {
                throw refusal('invalidsesskey');
            }
            return {courseid};
        },
        'page.php': 'M.cfg = {"sesskey":"fresh","userId":3}',
    });
    assert.deepEqual(await Promise.all([request(SERVICE, {courseid: 1}), request(SERVICE, {courseid: 2})]), [{courseid: 1}, {courseid: 2}]);
});

test('nothing is sent in the name of the next person at the same computer', async() => {
    const {request} = await start();
    server.answers({[SERVICE]: refusal('invalidsesskey'), 'page.php': 'M.cfg = {"sesskey":"fresh","userId":44}'});
    await assert.rejects(request(SERVICE, {}), {errorcode: 'js_session'});
    assert.equal(server.named(SERVICE).length, 1);
});
