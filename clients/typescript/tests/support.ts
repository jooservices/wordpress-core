/**
 * What every test here needs: a client pointed at the disposable WordPress that
 * tools/client-fixture prepared, and a record of which capabilities were exercised.
 *
 * The client is built from dist, not from src. The deliverable is the package a
 * consumer installs, and a module that compiles but cannot be loaded by Node is a
 * package nobody can import — so the suite loads exactly what is published.
 */

import { CoreClient, CoreTransport } from '../dist/index.js';

/** What the fixture printed: where the site is, who to be, and what to work on. */
export interface Fixture {
    baseUrl: string;
    login: string;
    password: string;
    userId: number;
    postId: number;
}

/** The capability keys the suite has called, so the last test can check none is missing. */
export const exercised = new Set<string>();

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
        new CoreTransport({
            baseUrl: site.baseUrl,
            credentials: { kind: 'applicationPassword', user: site.login, password: site.password },
        }),
    );
};

/** A client that acts as the holder of a token rather than as the account itself. */
export const clientWithToken = (token: string): CoreClient => {
    const site = fixture();

    return new CoreClient(
        new CoreTransport({ baseUrl: site.baseUrl, credentials: { kind: 'token', token } }),
    );
};

/** Notes that a capability was called, and answers what it answered. */
export const called = <T>(capability: string, answer: T): T => {
    exercised.add(capability);

    return answer;
};

/** Every method the generated client offers, as the capability keys they stand for. */
export const everyMethod = (): string[] =>
    Object.getOwnPropertyNames(CoreClient.prototype).filter((name) => name !== 'constructor');
