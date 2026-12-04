# JavaScript assets

Run `npm ci` to install the locked build tools, then `npm run build` (or `make assets`) to emit `build/assets/index.js` and its `build/assets/index.asset.php` manifest. `npm run start` watches the same entry point; `npm run lint:js` and `npm run lint:style` run the WordPress JavaScript and style linters.

The entry point imports `@wordpress/element` and `@wordpress/i18n`. `@wordpress/scripts` uses `@wordpress/dependency-extraction-webpack-plugin` to leave WordPress package code out of the bundle and record the corresponding `wp-*` script handles and a content version in the adjacent `.asset.php` file. WordPress already enqueues these packages as `wp.*` globals, so bundling their source duplicates code. Core is MIT while the `@wordpress` packages are GPL-2.0-or-later; keeping those packages external also avoids shipping their GPL source in Core's JavaScript bundle.

A later enqueueing ticket can load the manifest and pass its dependencies and version to WordPress:

```php
$asset = require __DIR__ . '/build/assets/index.asset.php';

wp_enqueue_script(
	'joos-core-asset-pipeline',
	plugins_url( 'build/assets/index.js', __FILE__ ),
	$asset['dependencies'],
	$asset['version'],
	true
);
```

Run `tools/check-reproducible` (or `make assets-check`) to build from a clean `build/assets/` directory twice and compare SHA-256 checksums for every emitted file.
