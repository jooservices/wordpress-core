# The admin application

One page of wp-admin, **JOOcore**, carries a React application. It is the shell every screen lands in: the menu, the page, the mount, the data layer and the build. The modules, status, audit, tokens and runner screens are their own tickets and are added to one list, `js/admin-ui/screens.tsx`.

**Naming.** The product is called **JOOservices Core** in full text and **JOOcore** wherever a short name is needed: the menu entry, the page title, the heading and the navigation label of the application. The plugin's own name in its header stays the full one.

![The administrator's view of the page](evidence/admin-shell-administrator.png)

## The screens

| Screen | Reads | Needs | What it shows |
|---|---|---|---|
| Overview | nothing | nothing | where every caller lands |
| Status | `status.get@v1` | `manage_options` | Core, PHP and WordPress against their floors, the schema with every pending migration by name, whether the container was compiled, and the module counts by state |
| Modules | `module.list@v1` | `activate_plugins` | every module with its version and state, and for a failed module the reason the lifecycle recorded |
| Audit | `audit.list@v1` | `manage_options` | the trail newest first, filtered by actor, capability and request id (which combine), a page at a time with the cursor each page answered, and the recorded context of a row on request |
| Tokens | `token.list@v1` | `read` | every token with its label, scope, last use, expiry and state; issuing one, which needs `manage_options`; revoking one, which asks for a confirmation that names it |
| Runner | `capability.list@v1` | `manage_options` | a picker of every registered capability, the form of the one chosen drawn from its `input_schema`, the payload that form holds as the request would carry it, and where Core would refuse it, at the pointers Core reports. Execute runs it, and the result shows the status, duration, request id, answer and audit row |

A read is shown one way (`components/LoadedView.tsx`): a spinner while it is on its way, the problem document Core answered when it was refused, and the answer when it is in. A refused read therefore never draws an empty screen. The status is read once and shared by the heading and the Status screen, and the modules are read a page at a time with the cursor each page answered until the last, because the screen lists them all; a refusal on a later page discards what was read, since a list that stopped half way would look complete.

Each screen names the capability it reads, and the policy it needs is that capability's from the list described under *What a caller is offered*. A screen cannot ask for a different right than the API behind it: the comparison with the contracts was run against a deliberate mismatch and fails on it.

### Tokens: a value is shown once, and nowhere else

Issuing a token shows its value in a notice that says it will not be shown again, with a button to dismiss it; the value is held in the screen's own state and returned to the form that asked, never put in the store, so no later read can show it. The scope is chosen from the capabilities this installation registered (`capability.list@v1`), and the form is only drawn for a caller who may issue, as the list is for any caller who may read: a caller without `manage_options` sees the list and none of the controls.

A real-browser run found a place the value outlived its notice. WordPress keeps what a notice announces to a screen reader in a live region on the page, and the notice announced its own text, token included, so the value stayed in the page after the notice was dismissed. The notice now announces a sentence and never the value, `tokens-screen.test.tsx` fails on the old behaviour, and a scan of every element of the page after dismissal finds the value nowhere.

The path the ticket describes, run in a browser on a disposable site: a token issued from the screen was used against the API (200), the value was gone from the whole page once dismissed, revoking it asked for a confirmation reading "Revoke the token “…” (#5)?", the row then read `Revoked` with its time, and the same token was refused (401). The refused call is the first row of the audit screen (`unresolved`, `joos.unauthenticated`), and filtering by its request id leaves exactly that row.

![A token has just been issued: its value in a notice that says it will not be shown again](evidence/admin-tokens-issued.png)

![The confirmation names the token](evidence/admin-tokens-revoke-confirmation.png)

![The audit screen, filtered by request id](evidence/admin-audit-screen.png)

### Searching the trail

`searchAudit` replaces the rows for a new set of filters and `loadMoreAudit` appends the page after the last one. Every request carries the filters and the number of its own search, not the latest, and an answer or a refusal to a search that was replaced since is dropped, so a slow earlier answer can never put its rows under another filter's heading. A refusal on a later page keeps the rows already read above the problem.

![The status screen, with one migration rolled back and one module failed](evidence/admin-status-screen.png)

![The modules screen](evidence/admin-modules-screen.png)

Run on a disposable site with one module forced to fail and the last migration rolled back, both screens in a real browser showed what the two operations answered over REST: `billing` failed with its recorded reason and `orders` active, and `2026120801_module_state_message` pending under `core`, with no console error or warning.

## The form drawn from a schema

The Runner draws no hand-written form: `js/admin-ui/form/schema.ts` classifies a capability's input schema into a field kind, and `components/form/` draws one field per kind. A new capability therefore needs no screen of its own.

| Schema | Field |
|---|---|
| `type: string`, with `maxLength` | text |
| `integer`, `number` | text that must parse, with "Enter a whole number." / "Enter a number." beside it when it does not |
| `boolean` | not set, yes or no |
| `enum` | the options, told apart by position so a number and its string stay different |
| `type: object` with properties, or `additionalProperties: false` | a group with a field per member; required members are marked and an unset member is left out of the payload |
| `type: object` with `additionalProperties` open | a map: rows of a key and a value, an empty key skipped and a repeated key flagged |
| `type: array` | items that can be added, moved up or down, and removed, within `minItems` and `maxItems`; an item nobody filled in is sent as `null` |
| `anyOf`, or a `type` list | a choice of alternative, then the field of the one chosen; changing it empties the value |
| `true`, or a schema with no type | JSON, which says when it cannot be read |

An optional member nobody filled in is absent from the payload, never `null` or an empty string, because sending what the person did not enter would say something they did not. A required one that was emptied is sent as the empty list or object. The schemas of `settings.set`, `meta.set` and `schedule.create` are exercised in `form-fields.test.tsx`, and the page was driven in a real browser against all 35 registered capabilities, choosing four of them: no console error or warning.

![The Runner with settings.set chosen: a key, a JSON value and the payload they make](evidence/admin-runner-form.png)

## Refusing in the browser what the server refuses

A payload is judged in the browser before it is sent, by the schema the server enforces: the Runner compiles each capability's `input_schema` (the one `capability.list` serves) with Ajv 2020 (`js/admin-ui/validation/validator.ts`). The refusal names each place by an RFC 6901 pointer, and the pointer is the one Core reports, because the caller has to fix the same field whichever side said so. `sendIfAcceptable` (`validation/bridge.ts`) is how a payload will reach the server from the UI: a payload it refuses is never sent, and when the validator could not be built (a page that forbids generated code, a schema Ajv does not understand) the verdict is *unchecked*, which the Runner says in so many words and which is not the same as accepted, and the payload goes through so the server decides, because refusing what the server would accept is worse than sending what it will refuse. The Runner's execute control is its caller.

**What is pinned.** `ajv` is an exact version in `package.json`, and a test fails when the installed version or the lock disagrees. Every input schema declares draft 2020-12, Ajv's `2020` build implements it, and the server's library judges it (`SchemaValidatorTest::testDraft202012PrefixItemsValidates`).

**How "the same" is proved.** `tools/validation-parity-fixture` builds a corpus from each of the 34 registered capabilities' own schemas (2790 payloads: a valid one, then every member and the root replaced by each kind of wrong value, by the edges of its own bounds, removed, or accompanied by an undeclared member) and records what the production `SchemaValidation` stage answers to each, after the payload has been through JSON text and decoded as a request body is. `make validation-parity-check`, part of `make openapi-check` and so of CI, fails when the committed fixture is not what the server answers now. `validation-parity.test.ts` then requires, for every capability, that the browser refuses a payload exactly when the server does and at the same pointers: 0 differences in 2790. With the server's stage-by-stage ordering removed it fails on `cache.flush` and `role.update`.

Three behaviours of the server are mirrored on purpose, each found because the corpus showed a difference:

- **The paging members** `cursor` and `pageSize` are not judged for a paginated capability, as on the server.
- **An object whose keys are `0` to `n-1` is a list, and the empty object is the first case.** PHP decodes such an object to an array with list keys, so the server accepts `{}` where a list is declared and refuses it where an object is, and refuses `{"0": …}` at `capabilities` because `maxItems: 0` applies to lists. The browser takes the same view. One case cannot be told apart in a browser: a script object enumerates integer keys in ascending order whatever order they were written in, so `{"1": …, "0": …}`, which PHP keeps as an object, reads as a list here.
- **The order of the keywords.** The server's library judges the type and the allowed values first, then the keywords of the value's own kind, and only if both passed the keywords that combine schemas (`anyOf` and the like), and reports only the first group that failed. A payload with a wrong `slug` and no member that `anyOf` asks for is refused at `/slug` only. Ajv reports every group, so `validation/staging.ts` keeps what the server would have.

**What the browser does not judge.** A site can declare a value schema for a meta key, which the server applies to `meta.set` after the input schema; the browser cannot know it and never refuses on it.

**Cost.** The bundle grew from 36 KB to 166 KB with the validator.

![The Runner reports the two places Core refuses a role, at the pointers Core reports](evidence/admin-runner-validation.png)

A run in a real browser against a disposable site entered `role.create` with the slug `Bad Slug` and the capability key `bad key`: the Runner named `/slug` and `/capabilities`, and the same payload over REST with the page's own nonce answered 422 with the errors at `/slug` and `/capabilities`. A valid payload was accepted by both.

## Executing from the Runner

The Runner runs the capability it drew the form for, through the generated client and through nothing else. `execute.ts` finds the client's method in `CAPABILITY_METHODS`, the exact key-to-method map the generator writes beside the client, so the path, the method and whether the input travels in the query are the generator's decisions and the Runner never works out a route of its own. The method is never rebuilt from the key, because a method name folds the key's punctuation away and a module's `settings_get@v1` would otherwise run Core's `settings.get@v1`; a key the map does not list is refused and nothing is sent. A test requires the map to list exactly the registered capabilities. A payload goes through `sendIfAcceptable`, so the browser validator's refusal is shown and nothing is sent.

What a call came to is shown the same way whatever it was:

| Shown | From |
|---|---|
| Status | the status of the answer, or of the problem document when the call was refused |
| Duration | measured around the call in the browser, in milliseconds |
| Request | the `X-Request-ID` the answer carried: the id the audit row is found by, and the one a person quotes |
| ETag | the validator the answer reported, when the capability has one |
| Answer | the data, or the problem document with its code and each field error |
| Audit row | `audit.list@v1` asked for that request id; the id is compared, so another request's row is never shown as this call's, and a call that left no row says so |

**If-Match and Idempotency-Key.** Both are headers of the call, typed or generated (a generated key falls back to `crypto.getRandomValues` where `randomUUID` is unavailable, as on a site served over plain HTTP), and the result lists what was sent beside what came back, so an answer is read against what was asked. The validator a call reported is kept, and a later write can be made against it with one click; a call that reports no validator leaves the held one as it is, whichever call finishes last, and a write made with an older validator is answered `409 joos.conflict`, which is shown as it came.

A write that succeeded makes the screens read again what they hold: the tokens list and the caller's rights, so a token issued or revoked here is not shown stale on the Tokens screen. A failed refresh is recorded where it belongs and does not touch the result of the call.

**Field errors against the controls.** What the browser refuses (once a call has been tried) and what Core refuses are both shown under the control their pointer names. Each field knows its own pointer from where it sits (`/tags/1`, `/extra/flag`, with `~` and `/` escaped as RFC 6901 says), and a choice between alternatives shows what is wrong once. What Core refused stays against the controls only while the form holds the payload it refused; changing the form removes it, because those messages are about something else.

A run against a disposable site entered the Runner in a real browser: `settings.get@v1` for `blogname` answered 200 in 59 ms with request `af2147c3…`, and the audit row shown for it is the one the audit read returns for that id (`settings.get@v1`, `cookie:2`, `ok`). `settings.set@v1` made with the validator of that read and a generated key answered 200 and left its own row; the same write made again with the now stale validator answered `409 joos.conflict`, shown with its own audit row, whose result is `joos.conflict`.

![A read: its status, duration, request id, validator, answer and the audit row found by that id](evidence/admin-runner-read.png)

![A write made with a stale validator, answered 409, with the audit row of that refusal](evidence/admin-runner-stale-write.png)

## Confirming a write, and asking a dry run first

What running a capability does is said from what its contract states, in `risk.ts`, and from nothing else: no list of names is kept, so a capability added tomorrow is treated by what it declares.

| The contract says | The Runner does |
|---|---|
| side effect `pure` | a read: it runs when asked, with no question |
| any other side effect | a write: it asks first, naming the capability, showing the payload exactly as it will be sent, and saying what the call changes |
| the input has a boolean `dry_run` | the call is first made with `dry_run: true` and its outcome shown; the real call (`dry_run: false`) is offered only after a dry run that was not refused, for the form that dry run was made for |
| the caller's account lacks the contract's policy | the capability is marked `(unavailable)` in the picker and, when chosen, shows the reason the server would give with no execute, dry run or header control |

The sentence that says what a call changes comes from the side-effect class: `local_write` "changes data on this site"; `external` and `mixed` say it has an effect outside the site and cannot be undone from here, which is Core's own reading of those two classes for the WordPress Abilities API (`AbilityAnnotations`). No contract marks a capability *destructive* beyond that, and none registered today is `external` or `mixed`, so every write is asked about and every write that offers a dry run is asked to make one. The Runner sets `dry_run` itself, true for the dry run and false for the real call, and the form is not offered the member at all, because a control for it would be one more way to run the call for real by accident.

A question is about one payload: changing the form withdraws it, so what is confirmed is what is sent, and a dry run is for the form it was made for, so changing the form asks for another. A dry run the server refused (for example `joos.cache.flush_disabled`, which a shipped site answers) does not offer the real call, because what it would do is not known.

- **Approval is only what the latest dry run said.** Starting a dry run withdraws the approval an earlier one gave, and only a dry run that was answered restores it, for the form it was made for, so a refused repeat cannot leave the real call open on the strength of the one before it.
- **The two phases are different requests.** The server holds an idempotency key to the input it first saw, so the dry run is sent under the person's key with `:dry-run` appended, stable for a retry of the dry run and never the key of the real call; the result shows the key that was sent.
- **Focus.** The question takes focus when it opens and gives it back to the button that opened it when it closes, so a keyboard or a screen reader is not left behind.
- **A right that goes away withdraws the question.** The confirmation is drawn only while the caller may run the capability, so a stale Confirm button cannot be pressed after the rights were read again and the capability became unavailable.
- **The newest read wins.** Reads of the tokens and of the caller's rights can overlap with the refresh a write starts; each read of a key carries a stamp, and an answer or a failure from one that began before a newer one is dropped, so an older response never replaces a newer list.

**A defect this found.** A write makes the screens read again what they hold (the tokens and the caller's rights). The first version did that through the same `load` as a first read, which marks the read as loading, and the shell shows a spinner in place of the whole application while the caller's rights load, so a write removed the Runner from under the person and lost the form and the result. Only a real browser showed it. The refresh now replaces what is held when the answer arrives and never reports it as loading; `runner-execute.test.tsx` runs a write inside the whole application and fails on the old behaviour.

A run against a disposable site, in a real browser: `settings.get@v1` ran with no question; `settings.set@v1` asked "Run settings.set@v1? It changes data on this site." with the payload; `cache.flush@v1` (flushing switched on for the site) had its real call disabled until a dry run answered 200 with `{"dry_run": true, "groups": [{"group": "joos_module_state", "count": null}]}`, then asked with `dry_run: false` and "The dry run above was made for this payload."; and a subscriber was answered 403 with no menu entry and no application.

![The confirmation of a write names the capability, says what it changes and shows the payload](evidence/admin-runner-confirm-write.png)

![The real call after a dry run asks again, with dry_run false](evidence/admin-runner-dry-run.png)

## What a caller is offered

The application keeps one list of the policy each capability it uses asks for (`js/admin-ui/availability.ts`), and `tests/Unit/Adapter/WordPress/Admin/CapabilityPoliciesTest.php` compares it with the contracts (it fails when one policy is changed). A screen derives the right it needs from the capability it reads, so the screens and the controls all rest on that one comparison.

| What | Rule |
|---|---|
| A screen | not in the navigation, and not opened by typing its address, when the caller may not run the capability it reads |
| A control | not drawn when the caller may not run its capability: the issue form needs `token.issue@v1` and a revoke button `token.revoke@v1` |
| A read | not made: the heading's version is read only by a caller who may read the status, so a caller is never shown a refusal for something the page asked without being asked to |
| What is missing | listed on the Overview as unavailable to you, each with the code the server would answer and a sentence |

A scoped token is asked about first, as the server asks: a capability outside its scope is `joos.token.out_of_scope` whatever the account behind it may do, and a capability inside it is still refused when the account lacks the right, since a token narrows access and never widens it. The application itself authenticates with the session cookie, which carries no scope, so no path in the interface produces a scoped caller today; the model takes the scope as a parameter and is tested for it at that level (`tests/availability.test.ts`).

A subscriber cannot reach the page at all, so the application's own line of defence is tested directly: `permissions.test.tsx` opens every screen by its address as a caller who holds only `read` and reads back what the site was asked for, which is the rights and the caller's own tokens and nothing else.

In a real browser, as a user who holds `manage_options` but not `activate_plugins`: the navigation has no Modules, `#/modules` falls back to the Overview, the Overview lists `module.list@v1` as unavailable (`joos.forbidden`, "Your account does not hold the right this needs: activate_plugins."), no request to `module/list` was made, and there was no console error. As an administrator the list is absent and every screen opens.

![A user who may manage options but not activate plugins](evidence/admin-permissions-limited-user.png)

## Who sees it

The menu asks for `manage_options`. WordPress hides the entry from a caller without that right and answers the page, for one who types its address, with its own "not allowed to access this page" (403). Core writes no refusal of its own, so there is none to fall out of step. `tests/Integration/AdminApplicationTest.php` proves both with real logins: an administrator sees the entry and the page loads, an editor sees neither and is refused.

A screen can ask for a finer right. It names the policy its data needs, which is the WordPress capability the contract of the operation behind it requires, and a caller who lacks it is neither shown the link nor reaches the screen by typing the address (`js/admin-ui/router.ts`). What the caller holds is read from `capability.effective@v1`, and until that answer is in the caller may use nothing: a control offered too early is a request the site may refuse.

## How it reaches Core

Only through the generated client. The page prints a configuration object before the bundle, and nothing else:

```js
window.joosCoreAdmin = { restUrl: "https://example.test/wp-json/", nonce: "…" };
```

`restUrl` is the REST root as WordPress reports it (`rest_url()`), so a site with plain permalinks, whose root is `?rest_route=/`, works as one with pretty ones. The client sends the session cookie and the nonce in `X-WP-Nonce`, which is how WordPress proves who is asking; a cookie alone is a caller that proved nothing (`joos.unauthenticated`). A page assembled without this object shows that and starts no client.

`js/admin-ui/tests/architecture.test.ts` reads the sources and fails on a direct `fetch`, the `apiFetch` package, a hand-built `wp-json` address or an `XMLHttpRequest`. A refusal is shown from the problem document Core answered (`js/admin-ui/problem.ts`): title, detail, each refused field, the code and the request id, with nothing translated from the status.

## The data layer

A `@wordpress/data` store (`js/admin-ui/store.ts`) holds what the application knows about the site. A read is made the first time a screen selects it and only once, and a refusal is kept as the problem document, so a failure of one read does not take another with it. The client is handed in, which is how the store is tested with answers and refusals and no site.

## What the browser run found

Opening the page in a real browser, as the first run after the unit and integration suites were green, found a defect none of them could: the transport called `fetch` as a method of itself, which Node accepts and a browser refuses with "Illegal invocation". The page showed "Core could not be reached". It is fixed in `clients/typescript/src/transport.ts` and `clients/typescript/tests/transport.test.ts` reads the receiver so Node can now see it. The run after the fix: HTTP 200 on the page, the menu entry present, the application mounted with `JOOcore 0.1.0` and the Overview screen, two answered requests (`status.get@v1` and `capability.effective@v1`, both 200), and no console error or warning. As an editor: HTTP 403, no menu entry, no application.

## Not covered here

The installable artifact copies `build/assets` when the bundle was built, but the release process does not yet build it first, so an artifact made by `make vendor-prefix` alone shows the "has not been built" message. Making the bundle part of the release is a release task.
