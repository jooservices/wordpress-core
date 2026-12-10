# Continuous integration

Workflows live in `.github/workflows/`. Every action is pinned to a commit sha, every job
declares its own minimal `permissions`, and every job runs on `ubuntu-latest`.

## The merge-blocking gate

**`Quality gate`** (job `quality-gate` in `ci.yml`) is the single check a branch protection
requires. It depends on every other `ci.yml` job and goes red unless each one succeeded,
including when one was cancelled or skipped.

Repository settings (branch protection) are applied by a maintainer, not by this repository.
The rules should require `Quality gate`, `Validate PR title`, `Validate commit messages` and
`Template, ticket and identity` (the PR guard).

## `ci.yml` jobs

Runs on pull requests and pushes to `develop` and `main`, and on demand.

| Job | What it does | Credentials read |
|---|---|---|
| `validate` | `composer validate --strict`; fails when `composer.lock` is stale | none |
| `lint` | PHPStan level max with the WordPress extension, then PHPCS PSR-12 (`make lint`), on PHP 8.3, 8.4 and 8.5 | none |
| `security` | Gitleaks on source and the full git history, Semgrep with the `p/php` rules, `composer audit --locked`. Each runs even if an earlier one failed | none |
| `test` | The Unit suite (`make test`) on PHP 8.3, 8.4 and 8.5 | none |
| `assets` | Installs the pinned npm dependencies with `npm ci`, then `make assets-check` builds twice and fails when any emitted file differs between the two builds, then `make admin-ui-check` runs the admin application's type check, lint, tests at 100 percent per file and the bundle check | none |
| `coverage` | Unit suite with Xdebug path coverage, then `tools/check-coverage.php` fails below 100 percent line or branch in any file (`make coverage-check`); uploads the Clover report | none |
| `wordpress-matrix` | PHP 8.3, 8.4 and 8.5 crossed with WordPress 7.1.5, 7.0.9 and 6.9.12. Each cell builds the fixture, starts the disposable site, runs the Smoke suite (`make smoke`) and tears the site down even when the suite fails | none |
| `sonarqube` | Scans with `sonar-project.properties` using the coverage report and waits for the Sonar quality gate | `SONAR_TOKEN`, `SONAR_HOST_URL` |
| `quality-gate` | Aggregate of the jobs above | none |

`sonarqube` skips cleanly, with a notice and a step summary line, when either secret is not
available (not configured yet, or a pull request from a fork). A skipped scan counts as a
success for `quality-gate`; configure both secrets to make it a real check. Values are
passed through the environment and never printed.

## Other workflows

| Workflow | Job | What it does | Credentials read |
|---|---|---|---|
| `codeql.yml` | `Analyze GitHub Actions` | CodeQL for the `actions` language (CodeQL does not support PHP) | none (the workflow token) |
| `workflow-audit.yml` | `Zizmor` | zizmor over the workflows with `zizmor.yml`; findings fail the job and upload SARIF | none (the workflow token) |
| `semantic-pr.yml` | `Validate PR title` | PR title is `type(scope): Subject (JOOWP-n)` | none (the workflow token) |
| `commitlint.yml` | `Validate commit messages` | Every commit in the PR follows the same format (`.github/commitlint.config.mjs`) | none |
| `scorecard.yml` | `Scorecard analysis` | OpenSSF Scorecard on `develop`, weekly | none (the workflow token) |
| `pr-guard.yml` | `Template, ticket and identity` | Synced from the workspace; not edited here | none |

## Not here yet

- **Boundary, port-contract, contract-drift and ability-parity gates**: arrive with JOOWP-51.
  No job exists for them, so none can pass vacuously.

## Coverage exclusion that stays

`jooservices-core.php` is loaded by the Smoke suite inside the disposable site. It stays
outside the `<source>` include of `phpunit.xml` and stays in `sonar.coverage.exclusions`.

The uncovered code is line 21, the `return` inside `if (PHP_VERSION_ID < 80300)`, and the
true branch of that condition on line 20. `PHP_VERSION_ID` is fixed by the interpreter.
The Smoke suite and the coverage job run on PHP 8.3, 8.4 and 8.5, so that branch never
executes in the report the gate reads. The suite still runs the same file on PHP 8.2,
with `ABSPATH` defined and `$wp_version` set to a supported WordPress, and asserts the
process exits 0 without a fatal. On PHP 8.2 the guard returns before `add_action`; if it
did not, that call would be a fatal, and the test would fail.

Putting the file into the 100 percent gate would fail the line check on a statement no
supported runtime can execute. The gate is not lowered, and the exclusion stays for this
reason. PHPStan and PHPCS still analyse the file.
