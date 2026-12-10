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

/** A fetch that records what it was asked and answers an empty success. */
function recording(): { fetch: typeof fetch; seen: { url: string; init: RequestInit }[] } {
    const seen: { url: string; init: RequestInit }[] = [];
    const answer = async (url: string | URL | Request, init?: RequestInit): Promise<Response> => {
        seen.push({ url: String(url), init: init ?? {} });

        return new Response(JSON.stringify({ data: { key: 'blogname', value: 'x' } }), {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
        });
    };

    return { fetch: answer as typeof fetch, seen };
}

test('a page of wp-admin proves who it is with the nonce and the cookie, never a header secret', async () => {
    const { fetch, seen } = recording();
    const transport = new CoreTransport({
        baseUrl: 'http://127.0.0.1',
        credentials: { kind: 'cookie', nonce: 'the-nonce' },
        fetch,
    });

    await transport.call({ ...call, request: {} });

    const headers = seen[0]?.init.headers as Record<string, string>;
    assert.equal(headers['X-WP-Nonce'], 'the-nonce');
    assert.equal(headers['Authorization'], undefined);
    // The browser attaches the session cookie only when it is told to for this origin.
    assert.equal(seen[0]?.init.credentials, 'same-origin');
});

test('the other credentials never ask the browser to send the session cookie', async () => {
    for (const credentials of [
        { kind: 'none' as const },
        { kind: 'token' as const, token: 'a-token' },
        { kind: 'applicationPassword' as const, user: 'u', password: 'p' },
    ]) {
        const { fetch, seen } = recording();
        const transport = new CoreTransport({ baseUrl: 'http://127.0.0.1', credentials, fetch });

        await transport.call({ ...call, request: {} });

        assert.equal(seen[0]?.init.credentials, undefined, credentials.kind);
        assert.equal((seen[0]?.init.headers as Record<string, string>)['X-WP-Nonce'], undefined);
    }
});

test('a site with pretty permalinks is reached through its REST root', async () => {
    const { fetch, seen } = recording();
    const transport = new CoreTransport({
        baseUrl: 'http://ignored.test',
        restUrl: 'https://example.test/sub/wp-json/',
        fetch,
    });

    await transport.call({ ...call, request: {} });

    assert.equal(
        seen[0]?.url,
        'https://example.test/sub/wp-json/joos/v1/capabilities/settings/get/v1?key=blogname',
    );
});

test('a site with plain permalinks is reached through rest_route and keeps its query', async () => {
    const { fetch, seen } = recording();
    const transport = new CoreTransport({
        baseUrl: 'http://ignored.test',
        restUrl: 'https://example.test/?rest_route=/',
        fetch,
    });

    await transport.call({ ...call, request: {} });

    const url = new URL(seen[0]?.url ?? '');
    assert.equal(url.searchParams.get('rest_route'), '/joos/v1/capabilities/settings/get/v1');
    assert.equal(url.searchParams.get('key'), 'blogname');
    assert.equal(url.origin + url.pathname, 'https://example.test/');
});

test('the global fetch is called as itself, because a browser refuses it on any other object', async () => {
    // A browser throws "Illegal invocation" when fetch is called as a method of another
    // object, which is what storing it on the transport and calling it from there did.
    // Node does not mind, so the receiver is read rather than waited on for a failure.
    const original = globalThis.fetch;
    let receiver: unknown = 'never called';
    globalThis.fetch = function (this: unknown) {
        receiver = this;

        return Promise.resolve(
            new Response(JSON.stringify({ data: {} }), {
                status: 200,
                headers: { 'Content-Type': 'application/json' },
            }),
        );
    } as typeof fetch;

    try {
        await new CoreTransport({ baseUrl: 'http://127.0.0.1' }).call({ ...call, request: {} });
    } finally {
        globalThis.fetch = original;
    }

    assert.ok(receiver === undefined || receiver === globalThis, `fetch was called on ${String(receiver)}`);
});
