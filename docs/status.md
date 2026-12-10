# The status of a Core (JOOWP-200)

`status.get@v1` answers what an operator without a shell needs to know about the Core a site is
running: the versions, whether each meets the floor the version guard enforces, the schema state
with any outstanding migration named, whether the request was served by the compiled container or
by the runtime fallback, and how many modules are in each state.

| | |
|---|---|
| Policy | `manage_options`: the answer describes the whole installation |
| Side effect | `PURE`: it reads and changes nothing |
| Input | none. The status of a site is not a question with parameters, so the input schema is a closed empty object |
| Exposure | REST, Abilities and WP-CLI, like every other read |
| Paging | none: it is one document |

## One reader, two surfaces

`src/Status/StatusReader.php` composes what already exists — `CoreVersion` from the plugin header,
`VersionGuard` for the runtime floors, `PendingMigrationReporter` for the schema, the module states
and the container's own record of how it was loaded — and measures nothing of its own.

`wp joos core doctor` reads that same reader, so the command line and the admin screen cannot
disagree about whether a migration is outstanding. The adapter builds it in one place,
`SiteSchema::status()`, because three of its five parts are facts only a site holds.

## Two shapes worth knowing

`modules.states` is a map of counts, and it is answered as an object even when it holds nothing: an
installation with no module would otherwise answer an empty PHP array, which is a JSON array and not
what the output schema describes.

The same ambiguity is why the validation stage reads an empty input as an empty object. A `GET` with
no query string hands PHP an empty array, and a capability that takes nothing — or a paginated read
called with no parameters — would otherwise be refused for sending an array where the schema asks
for an object.

## What it does not do

It runs no migration and compiles no container: both are writes, and a read that repaired a site
would be a different capability with a different policy. It also reports rather than judges — a
runtime below a floor is answered as unsupported, with the version and the floor beside it, so an
operator can see what to change.
