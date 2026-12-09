/**
 * The quality layer, exercised through the client rather than through raw REST.
 *
 * Paging, a conditional write and a retried write are the three behaviours a caller
 * cannot use unless the client carries them: the cursor of the next page, the validator
 * of the state it read, and the key that makes a retry recognisable.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { CoreError, type CoreResponseMeta } from '../dist/index.js';
import { client } from './support.ts';

const core = client();
// Values of this run and no other: the suite may be pointed at a site it has already
// run against, where a write of a fixed value would report no change.
const run = Date.now().toString(36);

test('a caller walks every page with the cursor the page before it answered', async () => {
    const first = await core.settingsListV1({ pageSize: 2 });

    assert.equal(first.items.length, 2);
    assert.equal(typeof first.next, 'string');

    const seen = first.items.map((item) => item.key);
    let cursor = first.next;

    while (cursor !== null) {
        const page = await core.settingsListV1({ cursor, pageSize: 2 });

        assert.ok(page.items.length > 0, 'A page a cursor pointed at holds nothing.');
        seen.push(...page.items.map((item) => item.key));
        cursor = page.next;
    }

    // Six settings are exposed, each read once: the walk neither repeats nor skips.
    assert.equal(seen.length, new Set(seen).size, 'A key was answered on two pages.');
    assert.ok(seen.includes('blogname'), 'The walk did not reach blogname.');
    assert.equal(seen.length, 6);
});

test('a write for the state a read reported is accepted, and one for an older state is refused', async () => {
    // The state this test is about is its own: another test of this suite writes the
    // same setting, and a conditional write is a claim about a state one has read.
    await core.settingsSetV1({ key: 'blogdescription', value: 'The state this test read, run ' + run });

    const meta: CoreResponseMeta = {};
    const read = await core.settingsGetV1({ key: 'blogdescription' }, { meta });

    assert.equal(read.key, 'blogdescription');
    assert.equal(typeof meta.etag, 'string');

    const validator = meta.etag;

    assert.ok(validator !== undefined);

    const against = 'Written against a validator, run ' + run;
    const written = await core.settingsSetV1({ key: 'blogdescription', value: against }, { ifMatch: validator });

    assert.equal(written.value, against);

    // The state has moved on, so the same validator is now somebody else's view of it.
    await assert.rejects(
        () =>
            core.settingsSetV1(
                { key: 'blogdescription', value: 'Written against a stale validator' },
                { ifMatch: validator },
            ),
        (error: unknown) => {
            assert.ok(error instanceof CoreError);
            assert.equal(error.status, 409);
            assert.equal(error.problem.code, 'joos.conflict');

            return true;
        },
    );

    const after = await core.settingsGetV1({ key: 'blogdescription' });

    assert.equal(after.value, against, 'The refused write changed the setting.');
});

test('a retried write under one key runs once and answers the same thing twice', async () => {
    const key = 'joos-client-suite-' + run;
    const input = { key: 'blogdescription', value: 'Written once under a key, run ' + run };

    const first = await core.settingsSetV1(input, { idempotencyKey: key });
    const second = await core.settingsSetV1(input, { idempotencyKey: key });

    assert.deepEqual(second, first, 'A retry under the same key answered something else.');

    // The first attempt reported the change; a replay of it reports the same, because it
    // is the recorded answer of that attempt rather than a second write.
    assert.equal(first.changed, true);
    assert.equal(second.changed, true);
});
