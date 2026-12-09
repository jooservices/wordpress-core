/**
 * A deliberate type error: the client declares settings.get@v1 as taking a key of
 * text, so a number there is a mistake a compiler has to catch.
 *
 * Nothing imports this file. The package build and the type-check exclude it, and the
 * suite compiles it on its own to see the compiler refuse it.
 */

import { CoreClient, CoreTransport } from '../../dist/index.js';

const core = new CoreClient(new CoreTransport({ baseUrl: 'http://127.0.0.1' }));

export const wrong = async (): Promise<unknown> => core.settingsGetV1({ key: 7 });
