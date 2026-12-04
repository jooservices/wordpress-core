# The WordPress boundary

A developer using Core never needs to know WordPress. WordPress symbols may appear only
inside the namespace `JOOservices\Core\Adapter\WordPress`. Two gates enforce it; `make boundary`
runs both, and `make lint` runs the first inside the full analysis.

## PHPStan rule

`tools/phpstan/WordPressSymbolOutsideAdapterRule.php` fails when a class, interface, function or
constant named `WP_*` or `wp_*` (case-insensitive, global namespace) is referenced from a file
outside the allowed namespace or its children. The error names the file, the line and the symbol
and carries the identifier `joos.boundary.wordPressSymbol`.

The rule uses no Core class and takes the allowed namespace as an argument, so the directory can
ship in the conformance kit: include `tools/phpstan/boundary.php` from a `phpstan.neon`. It is a
PHP configuration file because the rule class must be loadable while PHPStan builds its
container, before any bootstrap file runs, and Composer does not autoload `tools/`.

Not covered by name: helpers that do not start with `wp_` (for example `is_wp_error`), and hook
names, which are strings.

## Architecture tests

`tests/Architecture` (testsuite `Architecture`) reads every file under `src` and asserts:

- Domain depends on nothing else of ours.
- Port depends on Domain only.
- Application depends on Port, Domain and Capability only.
- Nothing outside Adapter depends on Adapter.

Other layers may depend on any layer except Adapter. `DependencyRulesTest` feeds the rules
sources that break and keep the direction, so a green run on the real tree means something.
