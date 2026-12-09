/**
 * Every capability this Core registers, called through the generated client against a
 * running site, with its answer read as the type the client declares.
 *
 * The point is not that Core works — the PHP suites hold that — but that the generated
 * method, its types and the transport carry a real call and a real answer. A method
 * nobody calls here is a method nobody has ever run.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { CoreError } from '../dist/index.js';
import { called, client, clientWithToken, everyMethod, exercised, fixture } from './support.ts';

const core = client();
const site = fixture();
const suiteRole = 'joos-client-suite';
const suiteHook = 'joos_client_suite_event';
// A capability the administrator itself holds: Core refuses to hand on one the caller
// does not hold, so an invented name could never be granted by anybody.
const suiteCapability = 'edit_posts';
const metaKey = 'joos_note';
const hour = 3600;
// A value of this run and no other: the suite may be pointed at a site it has already
// run against, where a fixed value could already be stored and a write of it would
// report no change.
const run = Date.now().toString(36);

test('settings: read, write, page and delete', async () => {
    const read = called('settingsGetV1', await core.settingsGetV1({ key: 'blogname' }));
    assert.equal(read.key, 'blogname');
    assert.equal(typeof read.value, 'string');

    const description = 'Written by the client suite ' + run;
    const written = called(
        'settingsSetV1',
        await core.settingsSetV1({ key: 'blogdescription', value: description }),
    );
    assert.equal(written.key, 'blogdescription');
    assert.equal(written.value, description);
    assert.equal(written.changed, true);

    const page = called('settingsListV1', await core.settingsListV1({ pageSize: 2 }));
    assert.equal(page.items.length, 2);
    assert.equal(typeof page.items[0]?.key, 'string');

    const deleted = called('settingsDeleteV1', await core.settingsDeleteV1({ key: 'blogdescription' }));
    assert.equal(deleted.key, 'blogdescription');
});

test('roles: create, read, update and delete', async () => {
    const created = called(
        'roleCreateV1',
        await core.roleCreateV1({ slug: suiteRole, name: 'Client suite', capabilities: { read: true } }),
    );
    assert.equal(created.slug, suiteRole);
    assert.equal(created.capabilities['read'], true);

    const read = called('roleGetV1', await core.roleGetV1({ slug: suiteRole }));
    assert.equal(read.name, 'Client suite');

    const updated = called(
        'roleUpdateV1',
        await core.roleUpdateV1({ slug: suiteRole, name: 'Client suite renamed' }),
    );
    assert.equal(updated.name, 'Client suite renamed');

    const deleted = called('roleDeleteV1', await core.roleDeleteV1({ slug: suiteRole }));
    assert.equal(deleted.deleted, true);
    assert.equal(deleted.reassigned, 0);
});

test('capabilities: grant, revoke and read what a user may do', async () => {
    const granted = called(
        'capabilityGrantV1',
        await core.capabilityGrantV1({ capability: suiteCapability, role: 'subscriber' }),
    );
    assert.equal(granted.capability, suiteCapability);
    assert.equal(granted.changed, true);

    const revoked = called(
        'capabilityRevokeV1',
        await core.capabilityRevokeV1({ capability: suiteCapability, role: 'subscriber' }),
    );
    assert.equal(revoked.changed, true);

    const effective = called('capabilityEffectiveV1', await core.capabilityEffectiveV1({ user: site.userId }));
    assert.equal(effective.user, site.userId);
    // Each capability is answered with where it comes from, not with a bare true: an
    // administrator holds manage_options through its role.
    assert.equal(effective.capabilities['manage_options'], 'role');
});

test('meta: write, read, page and delete one post key', async () => {
    const target = { object_type: 'post', object_id: site.postId };

    const note = 'A note of run ' + run;
    const written = called('metaSetV1', await core.metaSetV1({ ...target, key: metaKey, value: note }));
    assert.equal(written.key, metaKey);
    assert.equal(written.value, note);
    assert.equal(written.object_id, site.postId);

    const read = called('metaGetV1', await core.metaGetV1({ ...target, key: metaKey }));
    assert.equal(read.value, note);

    const page = called('metaListV1', await core.metaListV1({ ...target, pageSize: 10 }));
    assert.ok(page.items.some((item) => item.key === metaKey), 'The key just written is not in the list.');

    const deleted = called('metaDeleteV1', await core.metaDeleteV1({ ...target, key: metaKey }));
    assert.equal(deleted.key, metaKey);
});

test('schedule: create, read, update, list and delete one event', async () => {
    const soon = Math.floor(Date.now() / 1000) + hour;

    const created = called(
        'scheduleCreateV1',
        await core.scheduleCreateV1({ hook: suiteHook, nextRun: soon, recurrence: null }),
    );
    assert.equal(created.hook, suiteHook);
    assert.equal(created.nextRun, soon);

    const read = called('scheduleGetV1', await core.scheduleGetV1({ hook: suiteHook }));
    assert.equal(read.nextRun, soon);
    assert.equal(read.overdue, false);

    const updated = called(
        'scheduleUpdateV1',
        await core.scheduleUpdateV1({ hook: suiteHook, nextRun: soon + hour, recurrence: 'hourly' }),
    );
    // A recurrence is answered as the schedule WordPress holds, name and interval both.
    assert.deepEqual(updated.recurrence, { schedule: 'hourly', interval: hour });

    const page = called('scheduleListV1', await core.scheduleListV1({ pageSize: 50 }));
    assert.ok(page.items.some((item) => item.hook === suiteHook), 'The event just created is not scheduled.');

    const deleted = called('scheduleDeleteV1', await core.scheduleDeleteV1({ hook: suiteHook }));
    assert.equal(deleted.deleted, true);
});

test('transients: write, read and delete one update cache', async () => {
    const checked = { checked: 'by the client suite', run };
    const written = called(
        'transientSetV1',
        await core.transientSetV1({ key: 'update_core', value: checked, expiration: 60 }),
    );
    assert.equal(written.key, 'update_core');
    assert.equal(written.expiration, 60);

    const read = called('transientGetV1', await core.transientGetV1({ key: 'update_core' }));
    assert.deepEqual(read.value, checked);

    const deleted = called('transientDeleteV1', await core.transientDeleteV1({ key: 'update_core' }));
    assert.equal(deleted.key, 'update_core');
});

test('cache: write, read and delete one entry of a group Core owns', async () => {
    const entry = { group: 'joos_module_state', key: 'joos-client-suite' };

    const written = called('cacheSetV1', await core.cacheSetV1({ ...entry, value: { from: 'the client suite' } }));
    assert.equal(written.key, entry.key);
    assert.deepEqual(written.value, { from: 'the client suite' });

    // The read is its own request, and a site with no persistent object cache keeps an
    // entry only for the request that wrote it: an absent entry is answered as a value
    // of null rather than as an error, which is what a caller has to handle.
    const read = called('cacheGetV1', await core.cacheGetV1(entry));
    assert.equal(read.group, entry.group);
    assert.equal(read.value, null);

    const deleted = called('cacheDeleteV1', await core.cacheDeleteV1(entry));
    assert.equal(deleted.key, entry.key);
});

test('a refusal arrives as a CoreError carrying the problem document', async () => {
    // The flush switch is off on a shipped site, so this is the refusal a caller meets
    // and the client has to report it as the document Core answered.
    await assert.rejects(
        async () => {
            called('cacheFlushV1', await core.cacheFlushV1({ group: 'joos_module_state', dry_run: true }));
        },
        (error: unknown) => {
            assert.ok(error instanceof CoreError, 'A refusal did not arrive as a CoreError.');
            assert.equal(error.problem.code, 'joos.cache.flush_disabled');
            assert.equal(error.status, 403);
            exercised.add('cacheFlushV1');

            return true;
        },
    );
});

test('tokens: issue one, use it inside its scope, and revoke it', async () => {
    const issued = called(
        'tokenIssueV1',
        await core.tokenIssueV1({ label: 'The client suite', capabilities: ['settings.get@v1'] }),
    );
    assert.match(issued.token, /^[0-9a-f]{64}$/);
    assert.deepEqual(issued.capabilities, ['settings.get@v1']);
    assert.equal(issued.expires_at, null);

    // The token acts as the account that issued it, narrowed to what it names.
    const asToken = clientWithToken(issued.token);
    const read = await asToken.settingsGetV1({ key: 'blogname' });
    assert.equal(read.key, 'blogname');

    // A capability the token does not name is refused although the account holds it.
    await assert.rejects(
        () => asToken.settingsListV1({ pageSize: 2 }),
        (error: unknown) => {
            assert.ok(error instanceof CoreError);
            assert.equal(error.problem.code, 'joos.token.out_of_scope');
            assert.equal(error.status, 403);

            return true;
        },
    );

    const revoked = called('tokenRevokeV1', await core.tokenRevokeV1({ id: issued.id }));
    assert.equal(revoked.id, issued.id);
    assert.equal(revoked.revoked, true);

    // The revocation holds for the very next request the token makes.
    await assert.rejects(
        () => asToken.settingsGetV1({ key: 'blogname' }),
        (error: unknown) => {
            assert.ok(error instanceof CoreError);
            assert.equal(error.problem.code, 'joos.unauthenticated');
            assert.equal(error.status, 401);

            return true;
        },
    );
});

test('every method the client offers was called by this suite', () => {
    const missing = everyMethod().filter((name) => !exercised.has(name));

    assert.deepEqual(missing, [], 'Methods nobody called: ' + missing.join(', '));
});
