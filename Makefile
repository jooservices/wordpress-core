.PHONY: precheck verify validate lint test test-coverage coverage-check

precheck: validate lint test

verify: validate lint test

validate:
	composer validate --strict

lint:
	composer lint

test:
	vendor/bin/phpunit --testsuite Unit --no-coverage

test-coverage:
	XDEBUG_MODE=coverage vendor/bin/phpunit --testsuite Unit --coverage-text --coverage-clover=.phpunit.cache/coverage.xml --path-coverage

coverage-check: test-coverage
	php -r '$$coverage = simplexml_load_file(".phpunit.cache/coverage.xml"); if ($$coverage === false) { fwrite(STDERR, "Coverage report is missing.\n"); exit(1); } $$files = $$coverage->xpath("//file"); if ($$files === false || count($$files) === 0) { fwrite(STDERR, "Coverage report has no source files.\n"); exit(1); } foreach ($$files as $$file) { $$metrics = $$file->metrics; $$name = (string) $$file["name"]; if ((int) $$metrics["statements"] !== (int) $$metrics["coveredstatements"] || (int) $$metrics["conditionals"] !== (int) $$metrics["coveredconditionals"]) { fwrite(STDERR, "Coverage below 100%: " . $$name . "\n"); exit(1); } } echo "100% line and branch coverage for " . count($$files) . " source file(s).\n";'
