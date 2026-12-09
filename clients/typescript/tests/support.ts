/**
 * What every test here needs: a client pointed at the disposable WordPress that
 * tools/client-fixture prepared, and a record of which capabilities were exercised.
 *
 * The client is built from dist, not from src. The deliverable is the package a
 * consumer installs, and a module that compiles but cannot be loaded by Node is a
 * package nobody can import — so the suite loads exactly what is published.
 */

import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { CoreClient, CoreTransport, type CoreCall } from '../dist/index.js';

/** What the fixture printed: where the site is, who to be, and what to work on. */
export interface Fixture {
    baseUrl: string;
    login: string;
    password: string;
    userId: number;
    postId: number;
}

/**
 * The capability of every call the client actually dispatched.
 *
 * It is written by the transport rather than by a test, because a name a test wrote by
 * hand says what the test meant to call: this says what ran.
 */
export const dispatched = new Set<string>();

/** A transport that records what went through it, and otherwise sends as it always does. */
class RecordingTransport extends CoreTransport {
    public override async call<TOutput>(call: CoreCall<TOutput>): Promise<TOutput> {
        dispatched.add(call.capability);

        return super.call<TOutput>(call);
    }
}

export const fixture = (): Fixture => {
    const raw = process.env['JOOS_CLIENT_FIXTURE'];

    if (raw === undefined || raw === '') {
        throw new Error('The client suite needs JOOS_CLIENT_FIXTURE. Run tools/client-suite.');
    }

    return JSON.parse(raw) as Fixture;
};

export const client = (): CoreClient => {
    const site = fixture();

    return new CoreClient(
        new RecordingTransport({
            baseUrl: site.baseUrl,
            credentials: { kind: 'applicationPassword', user: site.login, password: site.password },
        }),
    );
};

/** A client that acts as the holder of a token rather than as the account itself. */
export const clientWithToken = (token: string): CoreClient => {
    const site = fixture();

    return new CoreClient(
        new RecordingTransport({ baseUrl: site.baseUrl, credentials: { kind: 'token', token } }),
    );
};

/**
 * Every capability the generated client offers, read from the published module: the
 * capability key each of its methods dispatches.
 */
export const everyCapability = (): string[] => {
    const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
    const generated = readFileSync(resolve(root, 'dist/generated.js'), 'utf8');
    const keys = [...generated.matchAll(/capability: '([^']+)'/g)].map((match) => match[1] ?? '');

    return [...new Set(keys)].sort();
};
