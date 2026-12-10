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
import { client, clientWithToken, dispatched, everyCapability, fixture } from './support.ts';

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
    const read = await core.settingsGetV1({ key: 'blogname' });
    assert.equal(read.key, 'blogname');
    assert.equal(typeof read.value, 'string');

    const description = 'Written by the client suite ' + run;
    const written = await core.settingsSetV1({ key: 'blogdescription', value: description });
    assert.equal(written.key, 'blogdescription');
    assert.equal(written.value, description);
    assert.equal(written.changed, true);

    const page = await core.settingsListV1({ pageSize: 2 });
    assert.equal(page.items.length, 2);
    assert.equal(typeof page.items[0]?.key, 'string');

    const deleted = await core.settingsDeleteV1({ key: 'blogdescription' });
    assert.equal(deleted.key, 'blogdescription');
});

test('roles: create, read, update and delete', async () => {
    const created = await core.roleCreateV1({ slug: suiteRole, name: 'Client suite', capabilities: { read: true } });
    assert.equal(created.slug, suiteRole);
    assert.equal(created.capabilities['read'], true);

    const read = await core.roleGetV1({ slug: suiteRole });
    assert.equal(read.name, 'Client suite');

    const updated = await core.roleUpdateV1({ slug: suiteRole, name: 'Client suite renamed' });
    assert.equal(updated.name, 'Client suite renamed');

    const deleted = await core.roleDeleteV1({ slug: suiteRole });
    assert.equal(deleted.deleted, true);
    assert.equal(deleted.reassigned, 0);
});

test('capabilities: grant, revoke and read what a user may do', async () => {
    const granted = await core.capabilityGrantV1({ capability: suiteCapability, role: 'subscriber' });
    assert.equal(granted.capability, suiteCapability);
    assert.equal(granted.changed, true);

    const revoked = await core.capabilityRevokeV1({ capability: suiteCapability, role: 'subscriber' });
    assert.equal(revoked.changed, true);

    const effective = await core.capabilityEffectiveV1({ user: site.userId });
    assert.equal(effective.user, site.userId);
    // Each capability is answered with where it comes from, not with a bare true: an
    // administrator holds manage_options through its role.
    assert.equal(effective.capabilities['manage_options'], 'role');
});

test('meta: write, read, page and delete one post key', async () => {
    const target = { object_type: 'post', object_id: site.postId };

    const note = 'A note of run ' + run;
    const written = await core.metaSetV1({ ...target, key: metaKey, value: note });
    assert.equal(written.key, metaKey);
    assert.equal(written.value, note);
    assert.equal(written.object_id, site.postId);

    const read = await core.metaGetV1({ ...target, key: metaKey });
    assert.equal(read.value, note);

    const page = await core.metaListV1({ ...target, pageSize: 10 });
    assert.ok(page.items.some((item) => item.key === metaKey), 'The key just written is not in the list.');

    const deleted = await core.metaDeleteV1({ ...target, key: metaKey });
    assert.equal(deleted.key, metaKey);
});

test('schedule: create, read, update, list and delete one event', async () => {
    const soon = Math.floor(Date.now() / 1000) + hour;

    const created = await core.scheduleCreateV1({ hook: suiteHook, nextRun: soon, recurrence: null });
    assert.equal(created.hook, suiteHook);
    assert.equal(created.nextRun, soon);

    const read = await core.scheduleGetV1({ hook: suiteHook });
    assert.equal(read.nextRun, soon);
    assert.equal(read.overdue, false);

    const updated = await core.scheduleUpdateV1({ hook: suiteHook, nextRun: soon + hour, recurrence: 'hourly' });
    // A recurrence is answered as the schedule WordPress holds, name and interval both.
    assert.deepEqual(updated.recurrence, { schedule: 'hourly', interval: hour });

    const page = await core.scheduleListV1({ pageSize: 50 });
    assert.ok(page.items.some((item) => item.hook === suiteHook), 'The event just created is not scheduled.');

    const deleted = await core.scheduleDeleteV1({ hook: suiteHook });
    assert.equal(deleted.deleted, true);
});

test('transients: write, read and delete one update cache', async () => {
    const checked = { checked: 'by the client suite', run };
    const written = await core.transientSetV1({ key: 'update_core', value: checked, expiration: 60 });
    assert.equal(written.key, 'update_core');
    assert.equal(written.expiration, 60);

    const read = await core.transientGetV1({ key: 'update_core' });
    assert.deepEqual(read.value, checked);

    const deleted = await core.transientDeleteV1({ key: 'update_core' });
    assert.equal(deleted.key, 'update_core');
});

test('cache: write, read and delete one entry of a group Core owns', async () => {
    const entry = { group: 'joos_module_state', key: 'joos-client-suite' };

    const written = await core.cacheSetV1({ ...entry, value: { from: 'the client suite' } });
    assert.equal(written.key, entry.key);
    assert.deepEqual(written.value, { from: 'the client suite' });

    // The read is its own request, and a site with no persistent object cache keeps an
    // entry only for the request that wrote it: an absent entry is answered as a value
    // of null rather than as an error, which is what a caller has to handle.
    const read = await core.cacheGetV1(entry);
    assert.equal(read.group, entry.group);
    assert.equal(read.value, null);

    const deleted = await core.cacheDeleteV1(entry);
    assert.equal(deleted.key, entry.key);
});

test('modules: the state the lifecycle recorded is readable', async () => {
    // A site with no module installed answers an empty page rather than a refusal:
    // nothing is wrong with an installation that has no module yet. The suite may be
    // pointed at a site that already holds some, so the cursor is read as a cursor
    // rather than assumed to be null.
    const page = await core.moduleListV1({ pageSize: 10 });

    assert.ok(Array.isArray(page.items));
    assert.ok(page.next === null || typeof page.next === 'string');

    for (const module of page.items) {
        assert.equal(typeof module.module, 'string');
        assert.equal(typeof module.state, 'string');
    }
});

test('status: what Core would tell an operator about itself', async () => {
    const status = await core.statusGetV1({});

    assert.match(status.core.version, /^\d+\.\d+\.\d+$/);
    assert.equal(status.php.minimum, '8.3.0');
    assert.equal(status.php.supported, true);
    assert.equal(status.wordpress.supported, true);
    // The disposable site is migrated by the activation, so nothing is outstanding.
    assert.equal(status.schema.up_to_date, true);
    assert.deepEqual(status.schema.pending, []);
    assert.equal(typeof status.container.compiled, 'boolean');
    assert.equal(typeof status.modules.total, 'number');
});

test('the registry can be read through the client it generated', async () => {
    // The client was generated from the contract; this read answers the contract from
    // the running site. A method that exists here and a capability that is registered
    // there are the same set, which is what the generated client is for.
    const page = await core.capabilityListV1({ pageSize: 50 });

    assert.ok(Array.isArray(page.items));
    assert.ok(page.next === null || typeof page.next === 'string');

    const self = page.items.find((entry) => entry.key === 'capability.list@v1');
    assert.ok(self !== undefined, 'The registry read did not list itself.');
    assert.equal(self.version, 1);
    assert.equal(self.policy, 'manage_options');
    assert.equal(self.side_effect, 'pure');
    assert.equal(self.paginated, true);
    assert.equal(self.exposure.rest, true);
    // The schemas arrive as the documents they are on disk, not as a description of them.
    // A schema may also be the boolean true or false, so the member is narrowed first.
    assert.equal(typeof self.input_schema, 'object');
    const output = self.output_schema;
    assert.ok(typeof output === 'object' && output !== null && 'title' in output);
    assert.equal(output.title, 'capability.list output');
});

test('audit: the trail the previous calls left is readable and filterable', async () => {
    // The calls above each wrote a row, so the trail is never empty here. The newest row
    // is read first, and a filter on its request id must find exactly that row.
    const page = await core.auditListV1({ pageSize: 5 });

    assert.ok(page.items.length > 0, 'The trail holds nothing although calls were made.');
    assert.ok(page.items.length <= 5);
    const ids = page.items.map((row) => row.id);
    assert.deepEqual(ids, [...ids].sort((a, b) => b - a), 'The page is not newest first.');

    const newest = page.items[0];
    assert.ok(newest !== undefined);
    assert.equal(typeof newest.capability, 'string');
    assert.equal(typeof newest.duration_ms, 'number');

    const one = await core.auditListV1({ request_id: newest.request_id });
    assert.ok(one.items.every((row) => row.request_id === newest.request_id));
    assert.ok(one.items.some((row) => row.id === newest.id));
});

test('a refusal arrives as a CoreError carrying the problem document', async () => {
    // The flush switch is off on a shipped site, so this is the refusal a caller meets
    // and the client has to report it as the document Core answered.
    await assert.rejects(
        async () => {
            await core.cacheFlushV1({ group: 'joos_module_state', dry_run: true });
        },
        (error: unknown) => {
            assert.ok(error instanceof CoreError, 'A refusal did not arrive as a CoreError.');
            assert.equal(error.problem.code, 'joos.cache.flush_disabled');
            assert.equal(error.status, 403);

            return true;
        });
});

test('tokens: a listed token carries its scope and revocation and never the token', async () => {
    const issued = await core.tokenIssueV1({ label: 'The listed one', capabilities: ['settings.get@v1'] });
    const before = await core.tokenListV1({ pageSize: 100 });
    const listed = before.items.find((row) => row.id === issued.id);

    assert.ok(listed !== undefined, 'The token just issued is not listed.');
    assert.equal(listed.label, 'The listed one');
    assert.deepEqual(listed.capabilities, ['settings.get@v1']);
    assert.equal(listed.revoked, false);
    assert.equal(listed.revoked_at, null);
    // The wire carries neither the token nor anything that could stand in for it.
    assert.ok(!JSON.stringify(before).includes(issued.token), 'The list carried a token.');
    assert.ok(!JSON.stringify(before).includes('token_hash'), 'The list carried a hash.');

    await core.tokenRevokeV1({ id: issued.id });
    const after = await core.tokenListV1({ pageSize: 100 });
    const revoked = after.items.find((row) => row.id === issued.id);

    // A revoked token stays on the screen, with the time it was taken back.
    assert.ok(revoked !== undefined, 'A revoked token vanished from the list.');
    assert.equal(revoked.revoked, true);
    assert.equal(typeof revoked.revoked_at, 'string');
});

test('tokens: issue one, use it inside its scope, and revoke it', async () => {
    const issued = await core.tokenIssueV1({ label: 'The client suite', capabilities: ['settings.get@v1'] });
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
        });

    const revoked = await core.tokenRevokeV1({ id: issued.id });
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
        });
});

test('every capability the client offers was dispatched by this suite', () => {
    // The set comes from the transport, so a test that names a capability and calls
    // another one cannot satisfy this: what is checked is what went over the wire.
    const missing = everyCapability().filter((capability) => !dispatched.has(capability));

    assert.deepEqual(missing, [], 'Capabilities nobody dispatched: ' + missing.join(', '));
    assert.deepEqual([...dispatched].sort(), everyCapability());
});
