# @jooservices/core-client

A typed client for the capabilities a [JOOservices WordPress Core](https://github.com/jooservices/wordpress-core)
registers. Every method and every type in it is generated from the OpenAPI document Core
generates from its own contracts, so the client is wrong only when the document is.

```ts
import { CoreClient, CoreTransport, CoreError } from '@jooservices/core-client';

const client = new CoreClient(
    new CoreTransport({
        baseUrl: 'https://example.test',
        credentials: { kind: 'token', token: process.env.CORE_TOKEN! },
    }),
);

const setting = await client.settingsGetV1({ key: 'blogname' });
//    ^? { key: string; value: unknown }
```

A refusal is thrown as a `CoreError` carrying the problem document Core answered, so a
caller reads the code rather than guessing from a status:

```ts
try {
    await client.cacheFlushV1({ group: 'joos_module_state', dry_run: false });
} catch (failure) {
    if (failure instanceof CoreError && failure.problem.code === 'joos.rate_limited') {
        await new Promise((wake) => setTimeout(wake, (failure.problem.retry_after ?? 1) * 1000));
    }
}
```

The quality layer travels in the second argument, because none of it is part of what a
capability takes: `ifMatch` for a conditional write, `idempotencyKey` for a write that may
be retried, and `signal` to give up on a slow site.

## What this package is not

It does not generate itself. `tools/generate-client` in the Core repository writes
`src/generated.ts`, and only the built `dist` is published: the generator is a development
tool of Core and is in no published artifact.
