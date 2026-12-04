.PHONY: precheck verify validate lint boundary test test-integration test-coverage coverage-check assets assets-check smoke phase0

precheck: validate lint test

verify: validate lint coverage-check

validate:
	composer validate --strict

lint:
	composer lint

# The WordPress boundary: the PHPStan rule on its own (level 0, so only the boundary is
# judged) and the architecture tests. `make lint` runs the same rule inside the full analysis.
boundary:
	vendor/bin/phpstan analyse --no-progress --configuration=tools/phpstan/boundary.neon
	vendor/bin/phpunit --testsuite Architecture --no-coverage

test:
	vendor/bin/phpunit --testsuite Unit --no-coverage

# Uses the disposable WordPress. It runs against an existing site when one is up,
# and otherwise starts one of its own and removes it again whatever the result.
test-integration:
	tools/with-disposable-site vendor/bin/phpunit --testsuite Integration --no-coverage

smoke:
	tools/with-disposable-site vendor/bin/phpunit --testsuite Smoke --no-coverage

phase0:
	tools/demo-phase0

# Branch coverage needs a driver with path-coverage support. pcov measures lines
# only, so the run is refused rather than silently reporting line coverage alone.
test-coverage:
	@php -r 'if (!extension_loaded("xdebug")) { fwrite(STDERR, "make: branch coverage needs Xdebug; pcov cannot produce path coverage. Run this target in the project PHP image, which installs Xdebug.\n"); exit(1); }'
	XDEBUG_MODE=coverage php -d memory_limit=1G vendor/bin/phpunit --testsuite Unit --coverage-text --coverage-clover=.phpunit.cache/coverage.xml --path-coverage

coverage-check: test-coverage
	php tools/check-coverage.php .phpunit.cache/coverage.xml

assets:
	npm run build

assets-check:
	tools/check-reproducible
