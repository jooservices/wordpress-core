# Module manifest

A module ships one `joos-module.json`. Core refuses it before that module can register a capability or create a table when the Core range does not match the running Core, when a capability key or a table is already owned, or when the file is malformed. The refusal names the cause: the range, both owners, or the field.

This file is not `joos-modules.json`, which is the manifest half of the container hash, and it is not `joos-core.json`. The hash also covers the key and version of every active module.

The field table and the refusal table below are the contract. A unit test reads them and compares them to `ModuleManifest::FIELDS` and `ManifestException::REFUSALS`. There is no published JSON Schema for this file yet; that is Phase 5. The checks live in PHP. `SchemaValidator` reports a pointer and a sentence from the schema library, and the sentences below have to name the field, the range, or both owners, so this ticket does not keep a second declaration of the same fields beside the tables.

## Running Core

The running Core version is the `Version` header of `jooservices-core.php`. `CoreVersion::fromPluginHeader()` reads it from the first 8KB of that file, which is as much as WordPress reads for a plugin header. `ManifestValidator` has no version of its own. The caller passes the string that reader returns:

```php
$version = CoreVersion::fromPluginHeader($pluginFile);
$validator = new ManifestValidator(new CapabilityRegistry(), $version, ClaimLedger::core());
$manifest = $validator->boot($directory . '/joos-module.json');
```

`boot()` returns the manifest when it is acceptable and throws `ManifestException` when it is not. The ledger is not modified. The caller records a module only after `boot()` returns:

```php
$claims = ClaimLedger::core()->withModule($manifest);
```

The next module is booted with that ledger. A version string that is not a stable `major.minor.patch` is refused at construction, because the comparison target has to be one.

## Fields

Every field is required. A string field may not be empty. A property that is not in this table is refused.

| Field | Required | Purpose |
| --- | --- | --- |
| `key` | yes | Owner name quoted when a claim collides. |
| `version` | yes | The module's own stable `major.minor.patch`. |
| `core` | yes | The Core range this module declares. |
| `requires` | yes | Object that holds the module's runtime requirements. |
| `requires.php` | yes | PHP range, checked as a range and not compared with the running PHP. |
| `requires.modules` | no | Keys of the modules this one must boot after. Leave it out when there are none. |
| `owns` | yes | Object that holds the resources the module claims. |
| `owns.tables` | yes | Logical table names, with no site prefix. |
| `owns.meta` | no | Meta keys the module declares it owns, each with the object type, single/multi, and the value's JSON Schema. |
| `owns.schedules` | no | Cron intervals this module declares. Leave it out when there are none. |
| `capabilities` | yes | Capability keys in the `name@vN` form. |

`key` is a lowercase identifier. Segments may be separated by `.`, `_`, `/`, or `-`, as in `billing` or `joos/billing`. A module key equal to `CoreMigrations::OWNER` is reserved, so a module cannot present itself as Core.

`version` is three numeric components with no leading zeroes and no pre-release suffix. Each component is at most nine digits.

`requires.php` uses the same range grammar as `core`. It has to be well formed. It is not compared with the PHP that is running; `VersionGuard` owns that floor.

A capability value has to be a key `CapabilityKey::fromString()` accepts, such as `invoice.issue@v1`. A table name is the logical name Core already uses: `joos_`, then a lowercase letter, then lowercase letters, digits, or underscores. `joos_invoices` is a module table. `wp_posts` is not. The same key or the same table listed twice in one manifest is malformed.

```json
{
    "key": "billing",
    "version": "1.2.0",
    "core": "^1.2",
    "requires": {
        "php": "^8.3",
        "modules": []
    },
    "owns": {
        "tables": ["joos_invoices"],
        "schedules": [
            {"name": "every_five_minutes", "interval": 300, "display": "Every five minutes"}
        ]
    },
    "capabilities": ["invoice.issue@v1"]
}
```

## Schedules

`owns.schedules` is optional. Each entry declares one cron interval: `name` is the schedule key
`schedule.create@v1` and `schedule.list@v1` use, `interval` is the seconds WordPress waits between
runs, and `display` is the sentence the WordPress admin shows. Core adds them through the
`cron_schedules` filter, which is the only way WordPress takes an interval beyond its own hourly,
twicedaily and daily, and which needed PHP on the box before.

A name is lowercase and shaped like a schedule key: a letter, then letters, digits, and `.`, `_` or
`-` between segments. **The floor is 60 seconds.** WordPress fires cron while serving a request and
will not start another run inside its own 60 second cron lock, so a shorter interval cannot be
honoured: it would wake the scheduler on every request and still never run that often. Core refuses
such a declaration rather than accept one WordPress cannot keep, and the refusal names the floor.

A declaration never replaces a schedule that already exists, and two modules declaring the same name
is a collision like two modules claiming one table: the second is refused with both owners named.

**A declared interval becomes usable only after the module has booted.** Core keeps a declaration
once the manifest is accepted and the module's boot callback has returned, so a module that is
refused leaves no interval behind on the site, and the `cron_schedules` filter answers from what the
whole boot declared. Inside its own boot callback a module therefore cannot create an event on its
own interval yet: `schedule.create@v1` is refused there, because WordPress does not know the name.
Create scheduled events after boot, on a later hook such as `init`, not inside the boot callback.

## Dependencies

`requires.modules` is optional: a module that depends on no other module leaves it out, and a manifest
written before dependencies existed is still valid. When present it lists module keys, each shaped like
`key` and not `core`, and none twice. It says
what the module must boot after; the version of a dependency is not resolved here, so a dependency
is a key and nothing more. The field is read like the others and a wrong shape is refused as
`joos.module.malformed`.

`ModuleDependencyOrder::plan()` turns the validated manifests, in registration order, into a
`ModuleBootPlan`: the keys to boot in order and a `ModuleRefusal` for each module that cannot. It
throws nothing for a bad graph, because one module's problem must not stop the others.

- A module boots after every module it depends on.
- A dependency nothing registered refuses that module with `joos.module.dependency_missing`, naming
  the absent key. A module that depends on a refused module is refused with
  `joos.module.dependency_unavailable`, naming the dependency; modules that do not depend on it boot.
- A cycle refuses exactly the modules in it with `joos.module.dependency_cycle`, naming the path with
  `->` meaning "depends on", for example `a -> b -> c -> a`. A module that merely depends on a cycle
  member is refused as unavailable, because the module it must follow never boots.
- The order is deterministic. The module placed next is always the first in registration order whose
  dependencies are already placed, so registration order breaks every tie. A cycle path starts at its
  first member in registration order and follows dependencies in the order they are declared.

Nothing boots a module yet; JOOWP-97 consumes the plan. The three codes are declared in
`src/Error/catalogue.json`.

## Meta keys

`owns.meta` is optional: a module that owns no meta key leaves it out, and a manifest written
before meta existed is still valid. Each entry declares one key:

| Field | Required | Purpose |
| --- | --- | --- |
| `owns.meta.key` | yes | The meta key, a non-empty string. |
| `owns.meta.object_type` | yes | One of `post`, `term`, `user` or `comment`, the types the meta capabilities speak. |
| `owns.meta.single` | yes | Whether the key is single-value or multi-value. |
| `owns.meta.schema` | yes | The JSON Schema object every value must satisfy. |

```json
{
    "owns": {
        "tables": [],
        "meta": [
            {
                "key": "invoice_due",
                "object_type": "post",
                "single": true,
                "schema": { "type": "string", "format": "date" }
            }
        ]
    }
}
```

A declared key is registered with the platform and its value schema is judged in the validation
stage, so a write that does not match is refused with the field path. The same key for the same
object type cannot be declared by two owners: the second is refused with both owners named, the
same way a table or capability collision is.

**A key is registered only after the module has been accepted and recorded active**, together with
its cron intervals and for the same reason: a module that is refused, or whose state could not be
written, leaves nothing behind for a later module to collide with. A module therefore reads and
writes its own meta after boot, on a later hook, not inside its boot callback. The platform
registration goes first and the value schema is published second, so a key the platform refuses is
never one Core judges; a refusal there records the module as failed over its own active row, and the
keys registered before it in the same manifest stay registered, because WordPress has already taken
them.

**The schema is judged by the library, not by Core.** The manifest only requires `owns.meta.schema`
to be an object: whether the library can use the document is answered where it is used, because it
parses a keyword the first time that part of the schema judges a value. A document it cannot use —
`{"type": 7}`, the same inside a subschema, or a `$ref` that resolves to nothing — makes every write
of that key answer `joos.meta.schema_unusable` (500). That is not a refusal of the caller's value,
which was never judged: it says the declaration on the site has to be corrected.

## Core range

The range is compared with the running Core version.

- `*` matches any stable Core version.
- `1.2.3` and `=1.2.3` match that version only.
- `>=`, `>`, `<=`, `<`, and `!=` compare a full `major.minor.patch`.
- `^1.2.3` allows changes that do not modify the left-most non-zero component. `^1.2.3` means `>=1.2.3 <2.0.0`. `^0.1` and `^0.1.2` mean `>=0.1.0 <0.2.0` and `>=0.1.2 <0.2.0`. `^0.0.3` means `>=0.0.3 <0.0.4`. `^0` means `>=0.0.0 <1.0.0`. `^0.0` means `>=0.0.0 <0.1.0`.
- `~1.2.3` means `>=1.2.3 <1.3.0`. `~1.2` means `>=1.2.0 <2.0.0`. `~1` means `>=1.0.0 <2.0.0`.
- `1.*` and `1.2.*` match within that major or minor. `x` and `X` are the same wildcard.
- A space or a comma joins constraints that must all match. `||` joins alternatives.
- A partial version is valid only after `^` or `~`, or as a wildcard. Pre-release versions, build metadata, `v` prefixes, hyphen ranges, and `==` are not accepted.

## Collisions

`ClaimLedger::core()` records every table from `CoreTables::all()` as owned by `core`. `withModule()` records the capability keys and tables of a manifest that has already been accepted, under that manifest's `key`.

A capability is also owned when `CapabilityRegistry::resolve()` returns it. The validator asks the registry and does not change it. When the registry returns a key that no accepted module has claimed, the holder is `core`, because Core is what registered it. When an accepted module listed the key, that module is the holder even if the registry does not have it yet. The refusal names the holder and the module that is asking.

A table is owned when the ledger has it. That is every Core table, and every table an accepted module claimed. The refusal names the holder and the module that is asking.

## Refusals

`errorCode()` returns the code. These codes are not entries in `src/Error/catalogue.json`: a manifest is refused before a request exists, so there is no problem response to render.

| Cause | Code | Message |
| --- | --- | --- |
| `core range` | `joos.module.core_range` | `Core range "%s" does not match the running Core %s.` |
| `capability collision` | `joos.module.capability_collision` | `Capability "%s" is already owned by "%s"; "%s" cannot claim it.` |
| `table collision` | `joos.module.table_collision` | `Table "%s" is already owned by "%s"; "%s" cannot claim it.` |
| `meta collision` | `joos.module.meta_collision` | `Meta key "%s" for "%s" is already owned by "%s"; "%s" cannot claim it.` |
| `schedule collision` | `joos.module.schedule_collision` | `Schedule "%s" is already owned by "%s"; "%s" cannot claim it.` |
| `required field` | `joos.module.malformed` | `Manifest field "%s" is required.` |
| `wrong type` | `joos.module.malformed` | `Manifest field "%s" has the wrong type.` |
| `empty field` | `joos.module.malformed` | `Manifest field "%s" is empty.` |
| `unknown field` | `joos.module.malformed` | `Manifest field "%s" is not a manifest field.` |
| `invalid field` | `joos.module.malformed` | `Manifest field "%s" is not valid.` |
| `duplicate value` | `joos.module.malformed` | `Manifest field "%s" lists "%s" more than once.` |
| `not json` | `joos.module.malformed` | `Manifest field "manifest" is not valid JSON.` |
| `unreadable manifest` | `joos.module.malformed` | `Manifest field "manifest" could not be read from "%s".` |
| `running core` | `joos.module.malformed` | `Running Core version "%s" is not a stable version.` |

## Why the version range is parsed here rather than by a library

`composer/semver` is the reference implementation and would have been the reuse, but Core ships
every runtime dependency into a site and prefixes it, so each one is a decision about the shipped
artifact and not only about this file. The range support here is therefore a documented subset —
caret, tilde, comparators, `*`, a wildcard patch, `||`, and comma or space as AND — and anything
outside it, a pre-release, build metadata or `==` among them, is **refused rather than guessed**,
which is the property that makes a small implementation safe in a gate that decides whether a
module may load. The subset was measured against sixteen range-and-version pairs including the
caret-below-1.0 rule, where a caret pins the minor rather than the major.

If a module ever needs a range this subset cannot express, add `composer/semver` and delete this
code rather than widening the parser by hand.

## Error codes

The four refusals use `joos.module.core_range`, `joos.module.capability_collision`,
`joos.module.table_collision` and `joos.module.malformed`. Each is declared in
`src/Error/catalogue.json` like every other `joos.*` code, and `make error-catalogue-check` now
fails when a code is used in `src/` without being declared there. The status on each entry is what
a transport would answer if one surfaced the refusal; the validator itself runs at module load, not
in a request.

