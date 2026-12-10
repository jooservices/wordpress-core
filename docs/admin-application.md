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

A read is shown one way (`components/LoadedView.tsx`): a spinner while it is on its way, the problem document Core answered when it was refused, and the answer when it is in. A refused read therefore never draws an empty screen. The status is read once and shared by the heading and the Status screen, and the modules are read a page at a time with the cursor each page answered until the last, because the screen lists them all; a refusal on a later page discards what was read, since a list that stopped half way would look complete.

Each screen names the capability it reads (`reads`) and the policy it needs (`requires`), and `tests/Unit/Adapter/WordPress/Admin/ScreenPoliciesTest.php` compares the policy with the one the contract of that capability declares. A screen cannot ask for a different right than the API behind it: the test was run against a deliberate mismatch and fails on it.

![The status screen, with one migration rolled back and one module failed](evidence/admin-status-screen.png)

![The modules screen](evidence/admin-modules-screen.png)

Run on a disposable site with one module forced to fail and the last migration rolled back, both screens in a real browser showed what the two operations answered over REST: `billing` failed with its recorded reason and `orders` active, and `2026120801_module_state_message` pending under `core`, with no console error or warning.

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
