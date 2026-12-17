.PHONY: admin-ui-check error-catalogue error-catalogue-check precheck verify validate lint boundary test test-integration test-coverage coverage-check assets assets-check smoke phase0 phase2 vendor-prefix vendor-prefix-check spike-prefixed-tree container-compile container-compile-check openapi openapi-validate openapi-drift openapi-parity openapi-check validation-parity validation-parity-check client client-check client-version client-suite client-consumer-smoke

precheck: validate error-catalogue-check lint test openapi-check

verify: validate error-catalogue-check lint coverage-check

validate:
	composer validate --strict

lint:
	composer lint

# The WordPress boundary: the PHPStan rule on its own (level 0, so only the boundary is
# judged) and the architecture tests. `make lint` runs the same rule inside the full analysis.
boundary:
	vendor/bin/phpstan analyse --no-progress --configuration=tools/phpstan/boundary.neon
	vendor/bin/phpunit --testsuite Architecture --no-coverage

# Regenerate src/Error/Catalogue.php from src/Error/catalogue.json.
error-catalogue:
	php tools/generate-error-catalogue

# Fails on a duplicate or malformed code, or when the checked-in Catalogue.php is stale.
error-catalogue-check:
	php tools/generate-error-catalogue --check

test:
	vendor/bin/phpunit --testsuite Unit --no-coverage

# Uses the disposable WordPress. It runs against an existing site when one is up,
# and otherwise starts one of its own and removes it again whatever the result.
test-integration: assets
	tools/with-disposable-site vendor/bin/phpunit --testsuite Integration --no-coverage

smoke:
	tools/with-disposable-site vendor/bin/phpunit --testsuite Smoke --no-coverage

phase0:
	tools/demo-phase0

phase1:
	tools/demo-phase1

# Runs every capability of the first API set on a disposable site over REST and over
# WP-CLI, runs the TypeScript client against the same site, reports the contract gates,
# then removes the site and verifies the teardown.
phase2:
	tools/demo-phase2

# Branch coverage needs a driver with path-coverage support. pcov measures lines
# only, so the run is refused rather than silently reporting line coverage alone.
test-coverage:
	@php -r 'if (!extension_loaded("xdebug")) { fwrite(STDERR, "make: branch coverage needs Xdebug; pcov cannot produce path coverage. Run this target in the project PHP image, which installs Xdebug.\n"); exit(1); }'
	XDEBUG_MODE=coverage php -d memory_limit=1G vendor/bin/phpunit --testsuite Unit --coverage-text --coverage-clover=.phpunit.cache/coverage.xml --path-coverage

coverage-check: test-coverage
	php tools/check-coverage.php .phpunit.cache/coverage.xml

# The locked build tools are installed when they are missing or older than the lockfile,
# so a fresh checkout and a worktree both build with one command.
node_modules/.package-lock.json: package-lock.json
	npm ci --no-audit --no-fund

assets: node_modules/.package-lock.json
	npm run build

assets-check:
	tools/check-reproducible

# Everything that proves the admin application: its types, its lint, its tests at 100
# percent per file, and that its bundle leaves WordPress's own JavaScript out.
admin-ui-check: node_modules/.package-lock.json
	npm run typecheck
	npm run lint:js
	npm run coverage:js
	tools/check-admin-bundle

# Prefixes the runtime dependencies under JOOservices\Core\Vendor, emits the plugin
# entry re-pointed at the tree's standalone autoloader, and proves the acceptance
# criteria (no original namespace, licence/notice retained, no prefixing tool shipped,
# installable plugin entry).
vendor-prefix:
	php tools/vendor-prefix

# Two checks of one tree. The first reads the files, which is what a fixture can
# stand in for; the second loads the tree's own autoloader in a separate process and
# makes it compile and validate, because a tree can pass every structural check and
# still be unusable. The first also fails when the installable plugin entry is missing
# or still requires Composer's vendor/autoload.php.
vendor-prefix-check:
	php tools/check-vendor-prefix build/vendor-prefixed
	php tools/vendor-prefix-probe.php build/vendor-prefixed

# Disposable site with the pinned WooCommerce and Yoast releases and the prefixed
# tree. Records docs/evidence/prefixed-tree-woocommerce-yoast.md.
spike-prefixed-tree:
	tools/spikes/prefixed-tree/run.sh

# Compiles the service graph to build/container-<hash>.php. The hash is the manifest
# in joos-modules.json. A site with active modules hashes those as well and writes
# its own file with `wp joos core container:warm`. Symfony, the compiler, is a
# development dependency; the warm command does not need it.
container-compile:
	php tools/container-compile

# Two checks of one file. The first reads it, which is what a fixture can stand in
# for; the second loads it in a separate process where no Symfony package is
# reachable and makes it resolve a service, because a file can pass every structural
# check and still fail to load.
container-compile-check:
	php tools/check-container-compile
	php tools/container-compile-probe.php

# Generates contracts/openapi.json from the registry. The same inputs produce the
# same bytes, which the OpenAPI tool test and the CI job both assert.
openapi:
	php tools/openapi-generate

# AC1: the generated document validates against the OpenAPI 3.1 schema.
openapi-validate:
	php tools/openapi-validate

# AC3: the drift gate fails a REST-exposed capability missing a schema, a test or
# its entry, naming the capability.
openapi-drift:
	php tools/openapi-drift

# AC4: the parity gate fails a capability marked for Abilities exposure that is
# not registered, naming the capability.
openapi-parity:
	php tools/openapi-parity

# The committed contract must be exactly what the registry and the catalogue
# generate. CI compared the bytes and nothing local did, so a branch that added an
# error code could pass every local gate and fail in CI for a file it never touched.
openapi-regenerate-check:
	@committed=$$(sha256sum contracts/openapi.json); \
	$(MAKE) --no-print-directory openapi >/dev/null; \
	regenerated=$$(sha256sum contracts/openapi.json); \
	if [ "$$committed" != "$$regenerated" ]; then \
		echo "openapi: contracts/openapi.json is not what the generator produces; run make openapi and commit it."; \
		exit 1; \
	fi
	@echo "openapi-regenerate-check: PASS"

# Generates the TypeScript client from contracts/openapi.json. The document is the
# only input, so the same document produces the same bytes.
client:
	php tools/generate-client

# The committed client must be exactly what the generator writes from the committed
# document, and writing it twice must produce the same bytes: a client that drifted
# from the contract is a client that tells a caller the wrong types.
client-check:
	php tools/client-version
	@committed=$$(sha256sum clients/typescript/src/generated.ts); \
	$(MAKE) --no-print-directory client >/dev/null; \
	once=$$(sha256sum clients/typescript/src/generated.ts); \
	$(MAKE) --no-print-directory client >/dev/null; \
	twice=$$(sha256sum clients/typescript/src/generated.ts); \
	if [ "$$committed" != "$$once" ]; then \
		echo "client: clients/typescript/src/generated.ts is not what the generator produces; run make client and commit it."; \
		exit 1; \
	fi; \
	if [ "$$once" != "$$twice" ]; then \
		echo "client: the generator is not reproducible: two runs of the same document differ."; \
		exit 1; \
	fi
	@echo "client-check: PASS"

# Writes the Core version into the client, so one number says which Core a consumer is
# talking to. `make client-check` refuses a client whose version does not match.
client-version:
	php tools/client-version --write

# Packs the client exactly as a publish would and installs that tarball in a clean
# project outside this checkout, which then calls a capability against the disposable
# WordPress. It starts a site when none is up and removes it afterwards.
client-consumer-smoke:
	tools/with-disposable-site tools/client-consumer-smoke

# Builds the client, type-checks it with its suite, and runs that suite against the
# disposable WordPress. It starts a site when none is up and removes it afterwards.
client-suite:
	tools/with-disposable-site tools/client-suite

# The fixture the browser validator is proved against: what the production validation
# stage answers for a corpus of payloads of every capability. `validation-parity` writes
# it; `validation-parity-check` fails when it is not what the server answers now, so a
# schema that changed cannot leave the browser judging against an old answer.
validation-parity:
	php tools/validation-parity-fixture --write

validation-parity-check:
	php tools/validation-parity-fixture

# The checks of the contract, run in CI and by `make precheck`.
openapi-check: openapi-drift openapi-parity openapi-validate openapi-regenerate-check validation-parity-check
