# JavaScript assets

`npm run build` (or `make assets`) emits `build/assets/index.js` and its `build/assets/index.asset.php` manifest from the admin application in `js/admin-ui/`. `make assets` installs the locked build tools first when they are missing or older than `package-lock.json`. `npm run start` watches the same entry point.

The application imports the generated client as a package (`@jooservices/core-client`, linked from `clients/typescript`), so every script that needs it — `build`, `start`, `typecheck`, `test:js` and `coverage:js` — builds the client first (`npm run client`, run by their `pre` hooks), and a fresh checkout works with any of them. The application therefore uses exactly what a consumer of the package would, not a second copy of it.

`@wordpress/scripts` uses `@wordpress/dependency-extraction-webpack-plugin` to leave WordPress package code out of the bundle and record the corresponding `wp-*` script handles and a content version in the adjacent `.asset.php` file. WordPress already enqueues these packages as `wp.*` globals, so bundling their source duplicates code. Core is MIT while the `@wordpress` packages are GPL-2.0-or-later; keeping those packages external also avoids shipping their GPL source in Core's JavaScript bundle. The same holds for React, which WordPress provides.

Three checks keep that true. `make assets-check` runs the first and `make admin-ui-check` runs the other two with the application's own tests:

| Check | What it proves |
|---|---|
| `tools/check-reproducible` (`make assets-check`) | two builds from a clean directory give byte-identical files |
| `tools/check-admin-bundle` | the module list webpack reports holds no source from `node_modules/@wordpress` or `react`, and the manifest names `wp-components` and `wp-data`. The function it uses is tested against a bundle that does contain such source, so the check is known to fail when it should |
| `npm run typecheck` | the application compiles against the types generated from the contract: an API change is a type error here before it is a blank screen |

`npm run lint:js` runs the WordPress JavaScript linter, which also decides how the tests are written: it requires Vitest, which is why the application's tests use it and not `node:test`. `npm run coverage:js` runs them with 100 percent statements, branches and functions required of every file.

The PHP side loads the bundle from the manifest and does not keep a list of its own:

```php
$manifest = AssetManifest::read( $buildDirectory . '/index.asset.php' );

wp_enqueue_script( 'joos-core-admin', $url, $manifest->dependencies, $manifest->version, [ 'in_footer' => true ] );
```

When the bundle was never built the admin page says so and names the command, instead of showing an empty page. The installable artifact copies `build/assets` when it exists.
