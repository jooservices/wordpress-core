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
| `assets` | Installs the pinned npm dependencies with `npm ci`, then `make assets-check` builds twice and fails when any emitted file differs between the two builds | none |
| `coverage` | Unit suite with Xdebug path coverage, then `tools/check-coverage.php` fails below 100 percent line or branch in any file (`make coverage-check`); uploads the Clover report | none |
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

- **WordPress matrix** (PHP 8.3, 8.4, 8.5 against WordPress 7.1.x, 7.0.x, 6.9.x): arrives with
  JOOWP-64, which adds the disposable WordPress harness. `ci.yml` holds a commented placeholder.
  The matrix above covers PHP versions only.
- **Boundary, port-contract, contract-drift and ability-parity gates**: arrive with JOOWP-51.

- **The plugin bootstrap is not covered by any coverage gate yet.** `jooservices-core.php` is outside
  the `<source>` include of `phpunit.xml` and is listed in `sonar.coverage.exclusions`, because it calls
  WordPress functions and cannot run in the Unit suite. It is still analysed by PHPStan and PHPCS, which
  is how two defects in it were found during review. The exclusion is temporary: the integration and
  smoke suites that arrive with JOOWP-64 load the plugin inside a real WordPress, and the bootstrap must
  be measured there. Until that lands, the project does not meet its own per-file coverage rule for this
  one file, and saying so here is the point of this entry.
  No job exists for them, so none can pass vacuously.
