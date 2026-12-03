# Phase 0 spike 1 — Symfony compiled container on PHP 8.3

Owner: JOOWP-76 (measurement spike, not a feature).
Measured: 2026-12-04.
Harness: `tools/spikes/container`.
Question: a container compiled by `symfony/dependency-injection` `^7.4` and `symfony/config` `^7.4` on PHP 8.5, with `psr/container` as the only runtime dependency, executes on PHP 8.3.

## Conclusion

The compiled-container decision does not hold for the 7.4 line.

The file compiled on PHP 8.5.13 with `symfony/dependency-injection` v7.4.25 does not load on PHP 8.3.37. All 20 samples raised the same parse error:

```
ParseError: syntax error, unexpected token "->", expecting ";"
/app/generated/JoosSpikeContainer.php:71
```

Line 71 is the lazy service, dumped as `new \ReflectionClass('Joos\Spike\Container\Heavy')->newLazyGhost(...)`. PHP 8.4.28 and PHP 8.5.13 accept that syntax. On those two versions all 20 samples resolved every service and passed every check, including a lazy service whose constructor did not run until the object was used.

`symfony/dependency-injection` v7.3.11 produced a file with the same sha256 and the same parse error on PHP 8.3.37.

The numbers support lowering the Symfony line. Compiled on the same PHP 8.5.13 image, these two lines resolved every service on PHP 8.3.37, 8.4.28 and 8.5.13:

| Line | dependency-injection | config | PHP 8.3.37 | PHP 8.4.28 | PHP 8.5.13 |
| --- | --- | --- | --- | --- | --- |
| 7.2 | v7.2.9 | v7.2.9 | resolved | resolved | resolved |
| 6.4 | v6.4.51 | v6.4.51 | resolved | resolved | resolved |

Their lazy services are userland ghosts (`createLazyGhost`). `Heavy::$constructed` was 0 after `get()` and 1 after the method call on every successful run.

A hand-written container is not the fallback these runs support. v7.2.9 and v6.4.51 already execute the required graph on PHP 8.3 when the Symfony classes the dump references are on the autoload path.

Every measured dump, including v6.4.51 and v7.2.9, still `extends Symfony\Component\DependencyInjection\Container`. With only `psr/container` 2.0.2 installed, every file that parses fails at load with:

```
Error: Class "Symfony\Component\DependencyInjection\Container" not found
```

at line 17. Lowering the line removes the PHP 8.3 parse error. It leaves the Symfony parent class in the generated file. On the 6.4 and 7.2 runs, creating the lazy service also loaded `symfony/var-exporter`.

## Versions

Resolved by `composer update` on `joos-core-php:8.5` (Composer 2.11.3). Direct constraints in `tools/spikes/container/composer.json`: `psr/container` `^2.0`, `symfony/dependency-injection` `^7.4`, `symfony/config` `^7.4`, `php` `>=8.3`.

| Package | Version | PHP constraint of that package |
| --- | --- | --- |
| php (compile) | 8.5.13 | |
| php (execute) | 8.3.37, 8.4.28, 8.5.13 | |
| psr/container | 2.0.2 | `>=7.4.0` |
| symfony/dependency-injection | v7.4.25 | `>=8.2` |
| symfony/config | v7.4.24 | `>=8.2` |
| symfony/deprecation-contracts | v3.8.1 | `>=8.1` |
| symfony/filesystem | v8.2.0 | `>=8.4.1` |
| symfony/polyfill-ctype | v1.37.0 | `>=7.2` |
| symfony/polyfill-deepclone | v1.43.2 | `>=8.1` |
| symfony/polyfill-mbstring | v1.43.3 | `>=7.2` |
| symfony/service-contracts | v3.8.1 | `>=8.1` |
| symfony/var-exporter | v8.2.0 | `>=8.4.1` |

`symfony/filesystem` and `symfony/var-exporter` floated to v8 because the 7.4 packages allow `^8` and the Composer PHP was 8.5.13. `composer audit` on this lock reported no advisories. `platform_check.php` only checks the root constraint `php >= 8.3.0`.

## Images

`docker/php/Dockerfile` from branch `JOOWP-64-disposable-wordpress-tooling-and-fixture-builder` at commit `177f4ab` was copied into `tools/spikes/container/Dockerfile`. That branch was not checked out and none of its files were modified.

`joos-core-php:8.3` was already on this machine (`sha256:155bd6a658174052ed2dd2508c5c7c90c79148d56d6fbaa63b4784a4d33782eb`, created 2026-12-04T04:07:28+07:00). Its history is the same Dockerfile: `apt-get install git make python3 unzip`, `pecl install xdebug`, `xdebug.mode=off`, Composer copied from `composer:2`, `WORKDIR /app`. It was not rebuilt.

`joos-core-php:8.4` and `joos-core-php:8.5` were built from the copied Dockerfile:

```bash
docker build --build-arg PHP_VERSION=8.4 -t joos-core-php:8.4 tools/spikes/container
docker build --build-arg PHP_VERSION=8.5 -t joos-core-php:8.5 tools/spikes/container
```

| Tag | Image id | PHP | Xdebug | `xdebug.mode` ini | `ini_get('xdebug.mode')` | `opcache.enable_cli` |
| --- | --- | --- | --- | --- | --- | --- |
| joos-core-php:8.3 | `sha256:155bd6a658174052ed2dd2508c5c7c90c79148d56d6fbaa63b4784a4d33782eb` | 8.3.37 | 3.5.3 | `off` | empty string | `0` |
| joos-core-php:8.4 | `sha256:277fb1b04e222489f3bdf2ea13da65d8be4e10653696d9d332b954180014ba35` | 8.4.28 | 3.5.3 | `off` | empty string | `0` |
| joos-core-php:8.5 | `sha256:0aef6da39f5c7f236939891e0375448f5fb21afb56b6c98391deb6b852697b17` | 8.5.13 | 3.5.3 | `off` | empty string | `0` |

SAPI is `cli` on every run. OPcache is not enabled for CLI, so each `php` process parses the generated file.

## Service graph

`graph/container.php` is loaded with `Symfony\Component\Config\FileLocator` and `PhpFileLoader`.

| Service | What it exercises | Result on every successful resolve |
| --- | --- | --- |
| `SystemClock` | implementation | `now()` returns `system-clock` |
| `ClockPort` alias to `SystemClock` | interface bound to an implementation | same shared instance as `SystemClock` |
| `Greeter` | constructor injection of `ClockPort`, scalar parameter `joos.site_name`, optional `AbsentPort` | `absent` is null, `site_name` is `joos-spike` |
| `AbsentPort` | optional dependency, not registered | `has()` is false |
| `Widget` via `WidgetFactory::create` | factory service | label `spike-widget` |
| `Heavy` with `lazy()` | lazily resolved service | constructor count 0 after `get()`, 1 after `weight()` |

`Heavy` is not `final`, so a ghost that extends it can be generated.

Dump options passed to `PhpDumper::dump()`: `class` `JoosSpikeContainer`, `namespace` `Joos\Spike\Container\Generated`, `debug` false, `as_files` false, `build_time` 0. One file, `generated/JoosSpikeContainer.php`.

## Commands

From `tools/spikes/container`:

```bash
docker build --build-arg PHP_VERSION=8.4 -t joos-core-php:8.4 tools/spikes/container
docker build --build-arg PHP_VERSION=8.5 -t joos-core-php:8.5 tools/spikes/container
./run.sh
```

`run.sh` runs `composer update` and 20 compiles on `joos-core-php:8.5`, then `composer install --no-dev` into `runtime-psr`, then one psr-only resolve and 20 full-autoload resolves on 8.3, 8.4 and 8.5. Each resolve is a new `php` process.

Lower lines, same graph and the same `compile.php` / `resolve.php`:

```bash
./compare-line.sh 6.4
./compare-line.sh 7.2
./compare-line.sh 7.3
```

`6.4.*` installed under Composer's default advisory block. `7.2.*` and `7.3.*` were refused on the first attempt (`symfony/config` advisory `PKSA-9myg-zzdn-22rg`). The script then set `policy.advisories.block` to false and those two lines installed. `7.3` had to be installed a second time after a curl timeout; the lock from that resolve was kept.

## How the timings were taken

`hrtime(true)` inside the PHP process. Values are nanoseconds. Milliseconds below are those integers divided by 1,000,000.

Compile timer, after `vendor/autoload.php` is loaded: load `graph/container.php`, `ContainerBuilder::compile()`, `PhpDumper::dump()`, write the file. Twenty fresh processes. The recorded compile time is `total_ns`.

Load-and-resolve timer, after `graph/Graph.php` and the autoload (or the three `psr/container` interface files) are loaded: `require` the generated file, `new JoosSpikeContainer`, `get()` for the six service ids. Checks run after the timer. Twenty fresh processes per PHP version. Median for 20 samples is the mean of sorted ranks 10 and 11. The 95th percentile is nearest-rank `ceil(0.95 * 20)` = rank 19.

## Compile on PHP 8.5.13

Twenty compiles. Byte size 5729 on every sample. sha256 `7ae4950e2e475e0864c55ab5035504dc340059105d17f0e07ac63c7f13a7ded1` on every sample. `wc -l` of the file is 157. The harness `lines` field is 158 on every sample because `preg_split` keeps an empty element after the final newline.

| Phase | min (ns) | median (ns) | p95 (ns) | max (ns) |
| --- | ---: | ---: | ---: | ---: |
| load definitions | 11714702 | 12354865.5 | 18635779 | 19731053 |
| `ContainerBuilder::compile()` | 18068105 | 19216902 | 26870989 | 30802196 |
| `PhpDumper::dump()` | 6074999 | 6270537 | 9088999 | 9507750 |
| write file | 257993 | 286968 | 367080 | 1541699 |
| total | 36534003 | 38557980 | 52133311 | 60402356 |

Total median 38.557980 ms. Total p95 52.133311 ms.

Sorted `total_ns`: 36534003, 36783036, 37077007, 37326211, 37491986, 37597753, 37703781, 37948636, 38012731, 38210149, 38905811, 39187531, 39497864, 39792863, 40143852, 42784734, 46931500, 47919104, 52133311, 60402356.

The per-phase series are in `results/compile-8.5.jsonl`.

## Execute the 7.4 file

Full autoload is the vendor directory installed on PHP 8.5, mounted into each image. It was not reinstalled on 8.3 or 8.4.

### PHP 8.3.37

0 of 20 samples loaded the file. All 20 failed in `require` with the parse error above, line 71. No service was resolved. There is no successful load-and-resolve time on PHP 8.3.

Time from the start of `require` until the `ParseError`, sorted ns: 101629, 102269, 102359, 104874, 105111, 105707, 105993, 105996, 106066, 106395, 109653, 112567, 112672, 119422, 119807, 123478, 124476, 138388, 144112, 168299.

Median 108024 ns (0.108024 ms). p95 144112 ns (0.144112 ms).

The psr-only run on 8.3 failed with the same parse error (114699 ns). The parser rejects the file before the missing parent class is reported.

### PHP 8.4.28

20 of 20 samples `ok`. Checks empty. `describe` is `clock=system-clock`, `absent=null`, `site_name=joos-spike`. Widget label `spike-widget`. `Heavy::$constructed` is 0 after `get()` and 1 after `weight()`, weight `heavy:system-clock`. `has(AbsentPort)` is false.

Sorted load-and-resolve ns: 1887161, 1923811, 1927507, 1938847, 1941149, 1946954, 1958633, 1958687, 1959286, 1962065, 1972044, 1973311, 1991959, 1998878, 2001763, 2006669, 2033882, 2186132, 2328572, 3465880.

Median 1967054.5 ns (1.9670545 ms). p95 2328572 ns (2.328572 ms).

### PHP 8.5.13

20 of 20 samples `ok`, with the same check results as 8.4.28.

Sorted load-and-resolve ns: 1891890, 1907055, 1931264, 1938384, 1939547, 1964678, 1993317, 1995400, 2003525, 2008228, 2016714, 2027322, 2154053, 2227415, 2256994, 2333772, 2338791, 2379990, 2430249, 3148643.

Median 2012471 ns (2.012471 ms). p95 2430249 ns (2.430249 ms).

### Difference between 8.4 and 8.5

The resolved values and the included vendor files match. The medians are 1.9670545 ms on 8.4 and 2.012471 ms on 8.5. PHP 8.3 does not parse the file.

Included vendor files on a successful 8.4 and 8.5 resolve (same list on all 20 samples of each): Composer autoload, `symfony/deprecation-contracts`, `symfony/polyfill-ctype`, `symfony/polyfill-deepclone`, `symfony/polyfill-mbstring`, `symfony/dependency-injection` (`Container.php`, argument classes, `ServiceLocator.php`, `ContainerInterface.php`), `symfony/service-contracts`, `psr/container`. `symfony/var-exporter` is not in that list. The full relative paths are in `results/resolve-8.5-full.jsonl`.

## psr/container only

`composer install --no-dev` of the same lock into `runtime-psr` installed one package: `psr/container` 2.0.2. `resolve.php --runtime=psr` loads `graph/Graph.php` and the three `psr/container` interface files. It does not load Composer's autoload.

| PHP | Result |
| --- | --- |
| 8.3.37 | `ParseError` at line 71, same message as the full-autoload run |
| 8.4.28 | `Error: Class "Symfony\Component\DependencyInjection\Container" not found` at line 17, 232080 ns |
| 8.5.13 | same `Error` at line 17, 231166 ns |

## Lower lines compiled on PHP 8.5.13

One compile and one full-autoload resolve per PHP version. These are single runs, not medians. Raw JSON is under `results/line-6.4`, `results/line-7.2` and `results/line-7.3`.

| | v7.4.25 | v7.3.11 | v7.2.9 | v6.4.51 |
| --- | --- | --- | --- | --- |
| config | v7.4.24 | v7.3.10 | v7.2.9 | v6.4.51 |
| var-exporter resolved | v8.2.0 | v7.4.22 | v7.4.22 | v7.4.22 |
| generated bytes | 5729 | 5729 | 6576 | 6432 |
| sha256 | `7ae4950e2e475e0864c55ab5035504dc340059105d17f0e07ac63c7f13a7ded1` | same as v7.4.25 | `8c4c6c5c8c70140aecd9c5ac7baddf35f9d2e236a472116b0fc9a84ffd1520a3` | `3600de3a9bde65835e84a478533f64e39fb30375f3552d91f7dcc3cab5093937` |
| PHP 8.3 full autoload | parse error line 71 | parse error line 71 | ok, 4346610 ns | ok, 4284188 ns |
| PHP 8.4 full autoload | ok (20 samples) | ok, one run | ok, 3792860 ns | ok, 4187477 ns |
| PHP 8.5 full autoload | ok (20 samples) | ok, one run | ok, 3823310 ns | ok, 3839938 ns |
| psr-only, where the file parses | `Container` not found | `Container` not found | `Container` not found | `Container` not found |
| `composer audit` | no advisories | `PKSA-9myg-zzdn-22rg` on `symfony/config` | same advisory | no advisories |

v7.2.9 and v6.4.51 emit, at the heavy service:

```php
$container->createProxy('HeavyGhost...', static fn () => \HeavyGhost...::createLazyGhost(...));
```

and a ghost class that `use`s `Symfony\Component\VarExporter\LazyGhostTrait`. Their included-file lists contain `symfony/var-exporter/LazyGhostTrait.php` and the internal lazy-object classes. v7.3.11 and v7.4.25 emit `new \ReflectionClass(...)->newLazyGhost(...)` and do not load `var-exporter` when the file runs on PHP 8.4 or 8.5.

## This lock on PHP 8.3

`composer install` of `tools/spikes/container/composer.lock` on `joos-core-php:8.3` exits 2. Exact message, from `results/compiled-on-8.3/composer-install.txt`:

```
Your lock file does not contain a compatible set of packages. Please run composer update.

Problem 1
  - symfony/filesystem is locked to version v8.2.0 and an update of this package was not requested.
  - symfony/filesystem v8.2.0 requires php >=8.4.1 -> your php version (8.3.37) does not satisfy that requirement.
Problem 2
  - symfony/var-exporter is locked to version v8.2.0 and an update of this package was not requested.
  - symfony/var-exporter v8.2.0 requires php >=8.4.1 -> your php version (8.3.37) does not satisfy that requirement.
```

Running `compile.php` on PHP 8.3.37 against the vendor directory that was installed on PHP 8.5 fatals. Output is `results/compiled-on-8.3/fatal.txt`:

```
Fatal error: Uncaught Error: Call to undefined method Symfony\Component\VarExporter\ProxyHelper::generateLazyGhost()
in /app/vendor/symfony/dependency-injection/LazyProxy/PhpDumper/LazyServiceDumper.php:61
```

That run does not produce a container file. The PHP 8.3 resolves of the 7.4 file used the already-installed 8.5 vendor; they did not use this failed install.

## Not measured

A dump of `symfony/dependency-injection` v7.4 produced by running the compiler on PHP 8.3, with dependencies resolved for PHP 8.3, was not measured. The lock from `composer update` on PHP 8.5.13 does not install on PHP 8.3.37, so that pair was not available from this lock. The spike's compile step is the PHP 8.5 compile recorded above.
