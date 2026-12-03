# JOOservices WordPress Core

A PHP framework that runs inside WordPress and standardises every developer-facing contract.

A developer who uses Core does not need to know the WordPress underneath: WordPress exists only inside
Core's adapter namespace. Core supplies the externally callable operations WordPress itself does not
expose, and serves the front end as well as the back end.

- Requires PHP 8.3 or newer and WordPress 6.9 or newer.
- Licensed under MIT. No GPL-licensed code is bundled.
- Identifier prefix `joos`: REST `joos/v1`, CLI `wp joos core`, tables `{prefix}joos_*`, hooks `joos_core/*`.

Developed under [JOOWP-48](https://jooservices.atlassian.net/browse/JOOWP-48).
Design documentation lives in the Confluence space JOOWP under `Core — Overview`.

## Status

Phase 0 of the delivery plan. The package is not usable yet and no release exists.
