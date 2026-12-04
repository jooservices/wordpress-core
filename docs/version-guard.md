# Version guard

Core does not boot when PHP is older than 8.3.0 or WordPress is older than 6.9.
Nothing in that path fatals, and the kernel is not loaded, so no Core service starts.

The plugin file keeps one inline check, `PHP_VERSION_ID < 80300`, ahead of the
autoloader. A file that parses on PHP 8.2 must not load `src/` on PHP 8.2. When
WordPress is actually loaded, that early return registers an admin notice for a
user who can `manage_options` and names the PHP requirement. When `add_action`
is absent the file returns without calling it.

When the autoloader is absent, the file returns without registering anything: no
Core class can be loaded, the guard included, so there is nothing to boot and a
registered hook would fatal instead.

On PHP 8.3 or newer the autoloader loads and the rest of the decision moves into
`JOOservices\Core\Kernel\Compat\VersionGuard`. `AdminNotice` turns each unmet
requirement into the sentence an administrator sees. WordPress calls stay in
`JOOservices\Core\Adapter\WordPress`: `RuntimeVersions` reads `PHP_VERSION_ID`,
`PHP_VERSION` and `$wp_version`, and `AdminNoticeRenderer` registers the
`admin_notices` callback. An empty WordPress version, or a value that is not a
string, is an unmet requirement. Comparison uses `version_compare`, so 6.9.0 and
6.10 satisfy the floor and a 6.9 pre-release does not.

When the guard reports that both floors are met, the bootstrap registers
`Kernel::boot` on `plugins_loaded` at priority 0, which is the only boot path.
