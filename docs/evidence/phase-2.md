# Phase 2: the first API set, the TypeScript client and the contract

What Phase 2 delivered, and the run that proves it. Every command below is one `tools/demo-phase2` runs,
and every number is one that run printed. The run recorded here is of 2026-12-09 on the Dev Workspace VM
(PHP 8.5.13, Node v26.13.0, Docker, WordPress 7.1.5 in the disposable site, Core 0.1.0), and it exited 0.

Reproduce it with one command:

```
$ tools/demo-phase2          # or: make phase2
```

It installs the Composer and the client's npm dependencies, starts a disposable WordPress of its own on a
free loopback port, installs and activates Core, creates an administrator with an application password and
a post, runs every capability over REST and over WP-CLI, shows the two CLI gaps, runs the TypeScript
client against the same site, prints the contract and its gates, then removes the site and verifies the
teardown.

## What the run reported

| Measurement | Value |
|---|---|
| Operations in the contract | 29 |
| Methods in the generated client | 29 |
| Live calls over REST | 31 (the 27 table entries, `token.issue@v1`, `token.revoke@v1`, and two calls made as the issued token) |
| Live calls over WP-CLI | 32 (the 27 table entries, `token.issue@v1`, `token.revoke@v1`, and the three commands that show the two CLI gaps) |
| TypeScript client suite | PASS — 20 tests, 0 failures, 4989 ms |
| Clean consumer | `client-consumer-smoke: PASS (jooservices-core-client-0.1.0.tgz)` |
| Contract gates | `openapi-drift: PASS`, `openapi-parity: PASS`, `openapi-validate: PASS (OpenAPI 3.1.0)`, `openapi-regenerate-check: PASS` |
| Client gates | `client-version: PASS (0.1.0)`, `client-check: PASS` |
| Teardown | `Teardown verification: PASS (containers=none; volumes=none; networks=none; env_file=removed; port 18487 free)` |
| Site of the run | `http://127.0.0.1:18487/`, WordPress 7.1.5, caller `joos145-a8d1819a` (user 2, post 5) |
| The document | `contracts/openapi.json`, 180877 bytes, sha256 `da98bb4b40022d042ec5e5338412d34c2902ffa4fc10870c53dc9c6921c7b835` |

## The capabilities, over both transports

The demo prints the command and the answer of each one, with the answer compacted to one line and cut at
600 characters so the pass stays readable; the full answer of any one of them is one `curl` or one
`wp joos core` away, and the command is printed to be re-run. A WP-CLI command that fails stops the demo,
with one exception named in the script: `cache.flush@v1` is off on a shipped site and exits non-zero with
the refusal document, which is the answer being shown.

Three are worth quoting here, because they are the behaviours a reader would otherwise have to take on
trust.

A read over REST:

```
$ curl -s -u joos145-c2276c52:*** "http://127.0.0.1:18487/wp-json/joos/v1/capabilities/settings/get/v1?key=blogname"
{"data":{"key":"blogname","value":"Core Integration Test"},"meta":{"request_id":"..."}}
```

The same capability over WP-CLI:

```
$ wp joos core settings.get@v1 --key=blogname --format=json --user=joos145-c2276c52
{"key":"blogname","value":"Core Integration Test"}
```

A refusal, the same on both transports, as the problem document Core answered:

```
$ curl -s -u joos145-c2276c52:*** -H 'Content-Type: application/json' -d '{"group":"joos_module_state","dry_run":true}' .../cache/flush/v1
{"type":"urn:joos:problem:cache.flush_disabled","title":"Cache flushing is disabled","status":403,
 "detail":"cache.flush is off until the site defines JOOS_CACHE_FLUSH as true.","code":"joos.cache.flush_disabled",...}

$ wp joos core cache.flush@v1 --group=joos_module_state --dry_run=true --format=json --user=joos145-c2276c52
{"type":"urn:joos:problem:cache.flush_disabled","title":"Cache flushing is disabled","status":403,
 "detail":"cache.flush is off until the site defines JOOS_CACHE_FLUSH as true.","instance":"wp joos core cache.flush@v1",
 "code":"joos.cache.flush_disabled"}
```

A scoped token, issued, used inside its scope and refused outside it:

```
$ curl ... -d '{"label":"Phase 2 demo","capabilities":["settings.get@v1"]}' .../token/issue/v1
{"data":{"id":1,"token":"***","label":"Phase 2 demo","capabilities":["settings.get@v1"],"expires_at":null},...}

$ curl -s -H "Authorization: Bearer ***" ".../settings/get/v1?key=blogname"
{"data":{"key":"blogname","value":"Core Integration Test"},...}

$ curl -s -H "Authorization: Bearer ***" ".../settings/list/v1?pageSize=2"
{"type":"urn:joos:problem:token.out_of_scope","title":"Outside the token's scope","status":403,
 "detail":"The token this request presented was not issued for this capability.","code":"joos.token.out_of_scope",...}
```

The plaintext of a token is printed as `***` and the application password never appears: the demo is meant
to be run with somebody looking at the screen.

## The TypeScript client against the same site

```
$ tools/client-suite
...
ℹ tests 20
ℹ pass 20
ℹ fail 0
ℹ duration_ms 4989.376896
```

The 20 tests call every one of the 29 generated methods and read each answer as the type the client
declares, walk every page with the cursor the page before answered, write against the validator a read
reported and are refused with a stale one, retry a write under one `Idempotency-Key`, issue a token and use
it, load the built module in Node, assert the published file list, and require the compiler to refuse a
call the contract does not allow.

The last test makes "every capability" a gate rather than a sentence, and it reads what ran rather than
what a test said it would run: the suite's transport records the capability of every call that goes
through it, and the test compares that set with the capability keys of the published module. Measured by
removing the one call to `role.update@v1` from the suite: it failed with
`Capabilities nobody dispatched: role.update@v1`.

Then the published package, installed by name in an empty project outside this checkout:

```
$ tools/client-consumer-smoke
added 1 package in ...
{"coreVersion":"0.1.0","key":"blogname","value":"Core Integration Test"}
client-consumer-smoke: PASS (jooservices-core-client-0.1.0.tgz)
```

## What this demo exposed, and did not fix

A demo is allowed to find things; this ticket does not fix them. Both are raised, and the demo runs the
commands that show them rather than asserting them in prose — the section "The two gaps of the CLI
exposure, shown rather than asserted" is its own part of the run:

- **JOOWP-194 — a capability input named `user` cannot be given over WP-CLI.** WP-CLI reads `--user` as its
  own global flag, so `capability.effective@v1` always answers for the acting user. The demo runs
  `wp joos core capability.effective@v1 --user=1 --format=json --user=<administrator>` and prints which
  user it answered for; in this run that was the acting administrator, user 2, with 63 capabilities. Over
  REST the same capability answers for the account the query names, as the REST pass shows.
- **JOOWP-195 — a paginated capability cannot be paged over WP-CLI.** `cursor` and `pageSize` belong to the
  paging layer and are deliberately absent from the input schemas the CLI builds its flags from. The demo
  runs `wp joos core settings.list@v1 --pageSize=3`, which answers
  `Error: Parameter errors: unknown --pageSize parameter`, and prints the synopsis
  `wp help joos core settings.list@v1` offers, which this run printed as
  `wp joos core settings.list@v1 [--format=<format>]`. The three list capabilities are therefore called
  over WP-CLI without paging in the pass above.

Neither is a gap in the REST exposure, in the client or in the contract: both are the CLI adapter's, and
both are stated in the demo's own output rather than left for a reader to notice.

## What Phase 2 delivered

Each summary below is the ticket's own, read from Jira on 2026-12-09.

| Ticket | Delivered | Evidence |
|---|---|---|
| JOOWP-124 | settings.get and settings.set with the option allowlist | [`src/Settings`](../../src/Settings) |
| JOOWP-125 | settings.list and settings.delete | [`src/Settings`](../../src/Settings) |
| JOOWP-126 | The transient operations | [`src/Transients`](../../src/Transients) |
| JOOWP-127 | Standalone meta read and write for every object type | [`src/Meta`](../../src/Meta) |
| JOOWP-128 | Meta deletion and listing | [`src/Meta`](../../src/Meta) |
| JOOWP-129 | Meta key registration with its schema | [`src/Meta`](../../src/Meta) |
| JOOWP-130 | Role create, read, update and delete | [`src/Roles`](../../src/Roles) |
| JOOWP-131 | Capability grant and revoke | [`src/Roles`](../../src/Roles) |
| JOOWP-132 | The effective-capability read for a user | [`src/Roles`](../../src/Roles) |
| JOOWP-133 | Scheduled event list and read | [`src/Schedule`](../../src/Schedule) |
| JOOWP-134 | Schedule, unschedule and reschedule | [`src/Schedule`](../../src/Schedule) |
| JOOWP-135 | Custom interval registration | [`src/Schedule`](../../src/Schedule) |
| JOOWP-136 | The cache port and its WordPress adapter | [`src/Persistence/Cache`](../../src/Persistence/Cache) |
| JOOWP-137 | Cache read, write and delete operations | [`src/Cache`](../../src/Cache) |
| JOOWP-138 | Cache flush with its guard and dry run | [`src/Cache`](../../src/Cache) |
| JOOWP-139 | Cursor pagination | [`src/Capability/Pagination`](../../src/Capability/Pagination) |
| JOOWP-140 | ETag and If-Match | [`src/Capability/Etag`](../../src/Capability/Etag) |
| JOOWP-193 | Never pass an If-Match over, and give each capability its own state reader | [`src/Capability/Etag`](../../src/Capability/Etag) |
| JOOWP-141 | Idempotency-Key with the idempotency table | [`src/Capability/Idempotency`](../../src/Capability/Idempotency) |
| JOOWP-142 | Rate limits | [`src/Capability/RateLimit`](../../src/Capability/RateLimit) |
| JOOWP-143 | Scoped tokens in the token table | [`src/Identity`](../../src/Identity), [`src/Tokens`](../../src/Tokens) |
| JOOWP-144 | The TypeScript client, generated from the OpenAPI document | [`src/Client`](../../src/Client), [`clients/typescript`](../../clients/typescript) |
| JOOWP-145 | The client built, type-checked and tested | [`clients/typescript/tests`](../../clients/typescript/tests) |
| JOOWP-146 | The package packed, proved in a clean consumer and released deliberately | [`client-package.md`](client-package.md) |
| JOOWP-112 | This demo and this file | [`tools/demo-phase2`](../../tools/demo-phase2) |

Still open in Phase 2 when this was written: nothing but the two tickets this run raised, JOOWP-194 and
JOOWP-195, which belong to the CLI adapter rather than to this phase's API set.
