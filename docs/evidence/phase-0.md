# Phase 0 evidence (JOOWP-80)

## Phase 0 delivery index

| Ticket | Delivered | Evidence |
| --- | --- | --- |
| JOOWP-62 | Composer package and guarded plugin bootstrap | [`composer.json`](../../composer.json), [`jooservices-core.php`](../../jooservices-core.php), [`tests/Smoke`](../../tests/Smoke) |
| JOOWP-64 | Disposable WordPress harness, release fixtures, and Smoke suite | [`docs/infrastructure.md`](../infrastructure.md), [`tools/test-wordpress`](../../tools/test-wordpress), [`tools/build-wordpress-fixture`](../../tools/build-wordpress-fixture), [`tests/Smoke`](../../tests/Smoke) |
| JOOWP-70 | Reproducible JavaScript assets with WordPress packages externalized | [`docs/assets.md`](../assets.md), [`tools/check-reproducible`](../../tools/check-reproducible) |
| JOOWP-72 | CI workflow, quality gate, and PHP/WordPress matrix | [`docs/ci.md`](../ci.md) |
| JOOWP-76 | Symfony compiled-container compatibility measurements | [`phase-0-spike-1.md`](phase-0-spike-1.md) |
| JOOWP-80 | Bulk Abilities and Block Bindings measurements | [Spikes 3 and 4 in this file](phase-0.md#spike-3---bulk-ability-registration) |
| JOOWP-82 | Lease-claim race and per-request boot-cost measurements | [`phase-0-spikes-5-6.md`](phase-0-spikes-5-6.md) |
| JOOWP-109 | SKIP LOCKED claim and index follow-up | [`phase-0-spike-7.md`](phase-0-spike-7.md) |
| JOOWP-74 | No-argument disposable-site demo, plugin activation, and Smoke run | [`tools/demo-phase0`](../../tools/demo-phase0), this index |

## Other spike evidence

- [Spike 1 — Symfony compiled container](phase-0-spike-1.md)
- [Spikes 5 and 6 — lease claim and boot cost](phase-0-spikes-5-6.md)
- [Spike 7 — SKIP LOCKED claim](phase-0-spike-7.md)

## Design findings

1. **Finding 1 (spike 3):** The abilities endpoint exposed all 30 registered abilities only when `meta.show_in_rest` was true, with 0 abilities visible when it was false ([evidence](phase-0.md#spike-3---bulk-ability-registration)).
2. **Finding 2 (spike 4):** A throwing Block Bindings callback returned HTTP 500 on both front-end requests and editor loads on WordPress 6.9.12 and 7.1.5 ([evidence](phase-0.md#spike-4---block-bindings-source)).
3. **Finding 3 (spike 1):** The Symfony DependencyInjection 7.4.25 dump failed to parse on PHP 8.3.37 in 20 of 20 samples, and every measured dump extends `Symfony\Component\DependencyInjection\Container` ([evidence](phase-0-spike-1.md#conclusion)).
4. **Finding 4 (spikes 5 and 7):** The single-UPDATE job claim produced 0 duplicate claims but 1,867–2,034 autocommit deadlocks per run, so the design adopted `SELECT … FOR UPDATE SKIP LOCKED`, which recorded 0 deadlocks with the `(run_after, id)` index ([spike 5 evidence](phase-0-spikes-5-6.md), [spike 7 evidence](phase-0-spike-7.md)).

Measurement spike for Confluence page 25034829, section 14, items 3 and 4. The numbers below are the runs taken with `WP_DEBUG` and `WP_DEBUG_LOG` true. Registration time is `hrtime(true)` around the registration calls inside the `apache2handler` request. The millisecond column is that nanosecond value divided by 1,000,000. `curl_time_total` is the separate HTTP timing from curl.

Measured 2026-12-03 20:20–20:28 UTC.

## Versions

| Item | WordPress 6.9 site | WordPress 7.1 site |
| --- | --- | --- |
| `$wp_version` | 6.9.12 | 7.1.5 |
| Image | `joowp-sdk-wordpress:6.9.12` | `wordpress:php8.5-apache` |
| Image id | `sha256:7ba35223cf735726a01744989c2ad23f298c338599b8812ef548eff0746d039c` | `sha256:d06359ad3dd77b89e3f49f4ab633222b5367a81d63d4bdf02013b94442147674` |
| PHP | 8.5.13 | 8.5.13 |
| PHP SAPI of the measured requests | `apache2handler` | `apache2handler` |
| Apache | 2.4.71 (Debian) | 2.4.71 (Debian) |
| Database image | `mariadb:11.4` | `mariadb:11.4` |
| Active theme | `twentytwentyfive` | `twentytwentyfive` |
| Loopback port | 18580 | 18581 |
| Compose project | `joowp80-6912` | `joowp80-715` |

Sites came from the SDK harness, used read-only. Env files stayed outside that repository.

```bash
SDK=/home/joos/Workspaces/JOOservices/projects/wordpress-sdk
WP_TEST_ENV_FILE=/tmp/joowp80-6912.env \
  WP_TEST_PROJECT=joowp80-6912 \
  WP_TEST_PORT=18580 \
  WP_TEST_WORDPRESS_IMAGE=joowp-sdk-wordpress:6.9.12 \
  WP_TEST_EXPECT_VERSION=6.9.12 \
  "$SDK/tools/test-wordpress" up

WP_TEST_ENV_FILE=/tmp/joowp80-715.env \
  WP_TEST_PROJECT=joowp80-715 \
  WP_TEST_PORT=18581 \
  WP_TEST_WORDPRESS_IMAGE=wordpress:php8.5-apache \
  WP_TEST_EXPECT_VERSION=7.1.5 \
  "$SDK/tools/test-wordpress" up
```

`wp core version` printed `6.9.12` and `7.1.5`. Each plugin report repeated the same version with `php_version` `8.5.13` and `php_sapi` `apache2handler`.

## Spike 3 - bulk ability registration

### Commands

`tools/spikes/abilities-probe` registers category `joos-spike` on `wp_abilities_api_categories_init`, then `joos/probe-01` through `joos/probe-30` on `wp_abilities_api_init`. Each call passes a label, a description, category `joos-spike`, a permission callback that returns true, and an execute callback that returns `joos-probe-ok`. `meta.show_in_rest` is set only when option `joos_abilities_probe_show_in_rest` is `1`.

```bash
WP_TEST_ENV_FILE=/tmp/joowp80-6912.env tools/spikes/abilities-probe/run.sh
WP_TEST_ENV_FILE=/tmp/joowp80-715.env tools/spikes/abilities-probe/run.sh
```

The runner copies the plugin into the already-running site, turns on `WP_DEBUG`, `WP_DEBUG_LOG`, and `WP_DEBUG_DISPLAY` false, activates `joos-abilities-probe`, and requests `GET /wp-json/wp-abilities/v1/abilities?per_page=100` as the administrator application password (`joowp_sdk_admin`). It takes three samples with the option set to `1`, then one sample with the option set to `0`. Each sample deletes `debug.log` and the plugin report before the request.

### Raw measurements

Every sample returned HTTP 200, `X-WP-TotalPages: 1`, `notices: []`, and no `debug.log`. `registered_non_null` was 30 and `null_returns` was 0 on every sample, including the samples that omitted `show_in_rest`. The thirty names were `joos/probe-01` through `joos/probe-30` in that order on every sample.

WordPress 6.9.12, `show_in_rest` true. `joos_count` 30. `X-WP-Total` 32. Core names, in order: `core/get-site-info`, `core/get-environment-info`.

| Sample | registration_ns | registration_ms | category_ns | curl_time_total (s) |
| --- | ---: | ---: | ---: | ---: |
| 1 | 138335 | 0.138335 | 3052 | 0.057829 |
| 2 | 136258 | 0.136258 | 2666 | 0.054405 |
| 3 | 137960 | 0.137960 | 2391 | 0.049774 |

WordPress 6.9.12, `show_in_rest` false. `joos_count` 0. `X-WP-Total` 2. Names: `core/get-site-info`, `core/get-environment-info`. `registered_non_null` 30.

| Sample | registration_ns | registration_ms | category_ns | curl_time_total (s) |
| --- | ---: | ---: | ---: | ---: |
| 1 | 137067 | 0.137067 | 2813 | 0.041199 |

WordPress 7.1.5, `show_in_rest` true. `joos_count` 30. `X-WP-Total` 33. Core names, in order: `core/get-site-info`, `core/get-user-info`, `core/get-environment-info`.

| Sample | registration_ns | registration_ms | category_ns | curl_time_total (s) |
| --- | ---: | ---: | ---: | ---: |
| 1 | 159518 | 0.159518 | 2667 | 0.069551 |
| 2 | 183958 | 0.183958 | 2683 | 0.061085 |
| 3 | 2161790 | 2.161790 | 4721 | 0.075684 |

WordPress 7.1.5, `show_in_rest` false. `joos_count` 0. `X-WP-Total` 3. Names: `core/get-site-info`, `core/get-user-info`, `core/get-environment-info`. `registered_non_null` 30.

| Sample | registration_ns | registration_ms | category_ns | curl_time_total (s) |
| --- | ---: | ---: | ---: | ---: |
| 1 | 144940 | 0.144940 | 2605 | 0.047126 |

No notice, warning, or limit message was written on either version for this batch of 30. Sample 3 on 7.1.5 measured `registration_ns` 2161790; the other two samples on that version measured 159518 and 183958. All four values are the raw timer readings.

### Behavioural difference

The list on 6.9.12 contains two core abilities and omits `core/get-user-info`. The list on 7.1.5 contains those two plus `core/get-user-info`. With `show_in_rest` true the totals are 32 and 33. With `show_in_rest` omitted the totals are 2 and 3, and none of the thirty `joos/probe-*` abilities appear, while `wp_register_ability` still returns a non-null ability thirty times.

### Conclusion

This settles the open spike "registering many abilities at once has no limit" for the batch of 30 the spike names. Both 6.9.12 and 7.1.5 registered all thirty abilities, with zero null returns and no notice, warning, or limit at that count. The abilities endpoint returns all thirty only when `meta.show_in_rest` is true. Counts other than 30 were not registered, so this record has no measurement of a cap above 30.

## Spike 4 - Block Bindings source

### Commands

`tools/spikes/bindings-probe` registers source `joos/spike-marker` on `init` with label `JOOS spike marker`. The callback returns `JOOS_BINDING_MARKER`, returns null when the block arg `mode` is `null`, and throws `RuntimeException` `JOOS_BINDING_THROW` when `mode` is `throw`. The callback unsets the unused block and attribute parameters before it branches, so a throw stack shows those two arguments as `NULL` at the callback frame. The caller frame still shows `get_value(Array, WP_Block, 'content')`.

Three published pages, one core paragraph each, saved inner HTML `fallback-not-the-marker`:

- `joos-binding-marker` (page id 4), binding args `{"mode":"marker"}`
- `joos-binding-null` (page id 5), binding args `{"mode":"null"}`
- `joos-binding-throw` (page id 6), binding args `{"mode":"throw"}`

```bash
WP_TEST_ENV_FILE=/tmp/joowp80-6912.env tools/spikes/bindings-probe/run.sh
WP_TEST_ENV_FILE=/tmp/joowp80-715.env tools/spikes/bindings-probe/run.sh
```

The runner publishes the pages with wp-cli, then fetches each front end anonymously with curl. `debug.log` is deleted before each fetch.

The editor pass logged into `wp-login.php` with Playwright 1.65.1 (`mcr.microsoft.com/playwright:v1.65.1-noble`, headless) and opened `wp-admin/post.php?post={id}&action=edit` for pages 4, 5, and 6. The recorded pass waits up to 30 seconds for `iframe[name=editor-canvas]`. Script: `tools/spikes/bindings-probe/editor-check.mjs`.

A follow-up load of page 4 searched the parent document HTML for `JOOS_BINDING_MARKER`.

### Front end

Plugin report on every front-end request: `registered` true, `source` `joos/spike-marker`, `notices` `[]`, `wp_debug` true, `wp_debug_log` true. Marker and null pages left no `debug.log`. The throw page wrote the fatal below.

During `wp post create`, wp-cli printed `file_put_contents(.../joos-bindings-probe-report.json): Failed to open stream: Permission denied` at `joos-bindings-probe.php:97` (six times on each site). The wp-cli process runs as uid 82 and `wp-content` is owned by uid 33. The registration figures below are from the later `apache2handler` reports, which were written.

WordPress 6.9.12.

| Page | HTTP | curl_time_total (s) | body_bytes | marker | throw string | fallback | registration_ns | Bound paragraph |
| --- | ---: | ---: | ---: | --- | --- | --- | ---: | --- |
| marker | 200 | 0.126235 | 62842 | present | absent | absent | 8852 | `<p>JOOS_BINDING_MARKER</p>` |
| null | 200 | 0.069018 | 62836 | absent | absent | present | 19748 | `<p>fallback-not-the-marker</p>` |
| throw | 500 | 0.079432 | 2653 | absent | absent | absent | 21467 | critical-error page |

Effective URLs: `http://127.0.0.1:18580/joos-binding-marker/`, `.../joos-binding-null/`, `.../joos-binding-throw/`.

Throw `debug.log`, 2026-12-03 20:23:52 UTC:

```text
PHP Fatal error: Uncaught RuntimeException: JOOS_BINDING_THROW in .../joos-bindings-probe.php:56
#0 class-wp-block-bindings-source.php(86): joos_bindings_probe_get_value(Array, NULL, NULL)
#1 class-wp-block.php(355): WP_Block_Bindings_Source->get_value(Array, Object(WP_Block), 'content')
#2 class-wp-block.php(535): WP_Block->process_block_bindings()
#3 blocks.php(2383): WP_Block->render()
#4 blocks.php(2466): render_block(Array)
#5 class-wp-hook.php(341): do_blocks(...)
#6 plugin.php(205): WP_Hook->apply_filters('the_content', ...)
#7 blocks/post-content.php(50): apply_filters('the_content', ...)
#14 template-canvas.php(12): get_the_block_template_html()
```

The response body is the WordPress critical-error page. Its paragraphs are `There has been a critical error on this website.` and the troubleshooting link. The marker, the exception message, and the fallback string are absent from that body.

WordPress 7.1.5.

| Page | HTTP | curl_time_total (s) | body_bytes | marker | throw string | fallback | registration_ns | Bound paragraph |
| --- | ---: | ---: | ---: | --- | --- | --- | ---: | --- |
| marker | 200 | 0.146416 | 66577 | present | absent | absent | 13153 | `<p class="wp-block-paragraph">JOOS_BINDING_MARKER</p>` |
| null | 200 | 0.091951 | 66571 | absent | absent | present | 11863 | `<p class="wp-block-paragraph">fallback-not-the-marker</p>` |
| throw | 500 | 0.090866 | 2704 | absent | absent | absent | 16729 | critical-error page |

Effective URLs use port 18581 and the same slugs. Throw `debug.log`, 2026-12-03 20:25:20 UTC, is the same uncaught `RuntimeException: JOOS_BINDING_THROW`. The line numbers differ: `class-wp-block.php(352)` `get_value`, `class-wp-block.php(569)` `process_block_bindings`, `blocks.php(2514)` and `blocks.php(2597)`, `class-wp-hook.php(353)`, `plugin.php(206)`, then `post-content.php(50)` and `template-canvas.php(12)`. The HTTP result is 500 and the body is the same critical-error page.

Rendered HTML difference on the successful pages: 7.1.5 adds `class="wp-block-paragraph"` on the bound paragraph. 6.9.12 renders a bare `<p>`. The saved block markup has no class. The theme footer paragraphs in the same documents differ the same way (`has-small-font-size` on 6.9.12, `has-small-font-size wp-block-paragraph` on 7.1.5).

### Editor

Recorded canvas pass, after the iframe wait. An earlier pass read the iframe before it existed on 7.1.5; that pass is not the canvas measurement below. The throw page was HTTP 500 on both editor passes.

| Version | Page | HTTP | Canvas text | Marker in canvas | Fallback in canvas | Label in canvas |
| --- | --- | ---: | --- | --- | --- | --- |
| 6.9.12 | marker | 200 | `JOOS binding marker` / `JOOS spike marker` | absent | absent | present |
| 6.9.12 | null | 200 | `JOOS binding null` / `JOOS spike marker` | absent | absent | present |
| 6.9.12 | throw | 500 | empty, no iframe | absent | absent | absent |
| 7.1.5 | marker | 200 | `JOOS binding marker` / `JOOS spike marker` | absent | absent | present |
| 7.1.5 | null | 200 | `JOOS binding null` / `JOOS spike marker` | absent | absent | present |
| 7.1.5 | throw | 500 | empty, no iframe | absent | absent | absent |

On both versions the marker and null canvas paragraph is `data-type="core/paragraph"`, `contenteditable="false"`, `aria-readonly="true"`, and its text is the source label `JOOS spike marker`. The 6.9.12 paragraph style includes `min-width: 1px`. The 7.1.5 paragraph style recorded in the same check does not. Title on the successful pages: `Edit Page “…” ‹ SDK Integration Test — WordPress`. Title on the throw page: `WordPress › Error`. Console on the throw page: `Failed to load resource: the server responded with a status of 500`.

Parent HTML of the marker editor page contains `JOOS_BINDING_MARKER` twice, inside the preloaded page JSON, and contains the fallback string as well (`markerInParentHtml` true, `fallbackInParentHtml` true). The null editor page contains the fallback string and does not contain the marker (`markerInParentHtml` false, `fallbackInParentHtml` true).

The two marker hits on 6.9.12, unicode-escaped in the parent HTML:

- `content.rendered`: `\n<p>JOOS_BINDING_MARKER</p>\n`
- `excerpt.rendered`: `<p>JOOS_BINDING_MARKER</p>\n`

The two marker hits on 7.1.5:

- `content.rendered`: `\n<p class="wp-block-paragraph">JOOS_BINDING_MARKER</p>\n`
- `excerpt.rendered`: `<p>JOOS_BINDING_MARKER</p>\n`

Throw editor `debug.log` (same exception, during preload of `/wp/v2/pages/6`, twice per version because the editor pass was run twice):

- 6.9.12 at 20:26:51 UTC and 20:28:37 UTC. `class-wp-rest-posts-controller.php(1971)` applies `the_content`, `(666)` `prepare_item_for_response`, `rest_preload_api_request` for `/wp/v2/pages/6`, `block-editor.php(762)` `block_editor_rest_api_preload`, `edit-form-blocks.php(114)`, `post.php(187)`.
- 7.1.5 at 20:27:38 UTC and 20:28:45 UTC. Same path with `class-wp-rest-posts-controller.php(2006)` and `(669)`, `block-editor.php(738)`, `edit-form-blocks.php(132)`, `post.php(199)`.

On the 7.1.5 marker and null editor pages the console also logged: `global-styles-css-custom-properties-inline-css was added to the iframe incorrectly. Please use block.json or enqueue_block_assets to add styles to the iframe.` The 6.9.12 console log for those pages contains the JQMIGRATE line and does not contain that warning.

`docker logs --since` on the front-end runner returned the container log from process start, so those lines were not used as the fatal record. The fatal record is `debug.log`.

### Conclusion

This settles the open spike "Block Bindings can expose arbitrary capability data" for one source bound to a core paragraph on a published page. On both 6.9.12 and 7.1.5 the callback string replaces that paragraph on the front end. The block editor canvas shows the source label `JOOS spike marker`. The callback string is in the editor document as `content.rendered` and `excerpt.rendered` of the preloaded page. A null return leaves the saved fallback paragraph on the front end, and the canvas still shows the label. A thrown exception is uncaught: the front end returns HTTP 500, and opening the block editor returns HTTP 500 because `block_editor_rest_api_preload` renders the page through `the_content`.
