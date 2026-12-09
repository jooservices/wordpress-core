/**
 * The transport on its own, with a fetch the test hands it.
 *
 * Everything else in this suite runs against a real site, which is where the value is;
 * these two cases cannot be produced by a working Core at all. A gateway in front of a
 * site answers HTML, and then the status and the request id of that answer are the only
 * things a caller has to go on.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { CoreError, CoreTransport, type CoreResponseMeta } from '../dist/index.js';

const call = {
    capability: 'settings.get@v1',
    path: '/joos/v1/capabilities/settings/get/v1',
    method: 'GET' as const,
    query: true,
    input: { key: 'blogname' },
};

test('an answer that is not a document still reports its status and request id', async () => {
    const meta: CoreResponseMeta = {};
    const transport = new CoreTransport({
        baseUrl: 'http://127.0.0.1',
        fetch: async () =>
            new Response('<html>502 Bad Gateway</html>', {
                status: 502,
                headers: { 'Content-Type': 'text/html', 'X-Request-ID': 'the-gateway-answer' },
            }),
    });

    await assert.rejects(() => transport.call({ ...call, request: { meta } }));

    assert.equal(meta.status, 502);
    assert.equal(meta.requestId, 'the-gateway-answer');
    assert.equal(meta.etag, undefined);
});

test('a refusal reports what the answer carried as well as the problem document', async () => {
    const meta: CoreResponseMeta = {};
    const problem = {
        type: 'urn:joos:problem:forbidden',
        title: 'Forbidden',
        status: 403,
        detail: 'The caller may not run this capability.',
        instance: '/joos/v1/capabilities/settings/get/v1',
        code: 'joos.forbidden',
    };
    const transport = new CoreTransport({
        baseUrl: 'http://127.0.0.1',
        fetch: async () =>
            new Response(JSON.stringify(problem), {
                status: 403,
                headers: {
                    'Content-Type': 'application/problem+json',
                    ETag: '"the-state"',
                    'X-Request-ID': 'the-refusal',
                },
            }),
    });

    await assert.rejects(
        () => transport.call({ ...call, request: { meta } }),
        (error: unknown) => {
            assert.ok(error instanceof CoreError);
            assert.equal(error.problem.code, 'joos.forbidden');
            assert.equal(error.status, 403);
            assert.equal(error.requestId, 'the-refusal');

            return true;
        },
    );

    assert.equal(meta.status, 403);
    assert.equal(meta.etag, '"the-state"');
});
