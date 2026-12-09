# The published client package

What `@jooservices/core-client` holds, how it is released, and the measurements behind both. Every number
and every listing below was printed by the command above it on 2026-12-09, on the Dev Workspace VM with
PHP 8.5.13, Node v26.13.0 and the disposable WordPress 7.1.5.

## What a publish ships

```
$ tools/client-pack <directory>
<directory>/jooservices-core-client-0.1.0.tgz
```

The files npm reported in that tarball, with their sizes in bytes:

| File | Bytes |
|---|---|
| `README.md` | 1631 |
| `dist/generated.d.ts` | 12491 |
| `dist/generated.js` | 9813 |
| `dist/index.d.ts` | 475 |
| `dist/index.js` | 352 |
| `dist/transport.d.ts` | 3607 |
| `dist/transport.js` | 4161 |
| `dist/version.d.ts` | 266 |
| `dist/version.js` | 258 |
| `package.json` | 937 |

Ten files: the built client, the type declarations a consumer installs it for, the readme and the manifest.
No source map, nothing of `src/`, no test, no `tsconfig`, and no tool of this repository — the generator
included. `clients/typescript/tests/package.test.ts` asserts that exact list, so the contents are a gate and
not a description: a file added to the package fails the client job.

## The version says which Core it was generated from

`@jooservices/core-client@X.Y.Z` is generated from Core X.Y.Z. The two are one number, written by
`tools/client-version --write` from the plugin header — the same header WordPress reads — and checked by
`php tools/client-version`, which `make client-check` runs:

```
$ php tools/client-version
client-version: PASS (0.1.0)
```

A consumer can read it at runtime too, because the client exports it:

```
$ cd clients/typescript && node -e "import('./dist/index.js').then(m => console.log(m.CORE_VERSION))"
0.1.0
```

## A clean consumer installs the tarball and calls a capability

`tools/client-consumer-smoke` packs the client, installs that tarball in an empty project outside this
checkout, and runs a script that imports the package **by name** and reads one setting from the disposable
site. Nothing of this repository is on that project's path.

```
$ tools/with-disposable-site tools/client-consumer-smoke
WordPress version: 7.1.5
HTTP status of site root: 200
Site URL: http://127.0.0.1:18487/
added 1 package in 452ms
{"coreVersion":"0.1.0","key":"blogname","value":"Core Integration Test"}
client-consumer-smoke: PASS (jooservices-core-client-0.1.0.tgz)
```

The check also fails when the installed package holds a `.map` file.

The release workflow runs this same command on a GitHub runner, which is a clean machine: that run, not this
one, is the clean-machine proof the ticket asks for. On this VM the scratch project is clean but the machine
is not, and that limit is stated rather than papered over.

## Publishing is a deliberate step

`.github/workflows/release-client.yml` runs only on `workflow_dispatch`, never on a merge, and its `publish`
input is off by default, so the ordinary run is a rehearsal that proves everything except the publish. In
order it checks the version link and the generated client, requires a `## <version>` section in
`clients/typescript/CHANGELOG.md`, proves the tarball in a clean consumer against a disposable site, writes
the release notes into the run summary, and only then publishes with `npm publish --provenance --access
public`.

The release notes are read from the two generated modules rather than written by hand. The baseline is the
newest `client-v*` tag, which is what was published; this repository has none yet, so the tool says what
that means rather than listing every operation as new against some branch:

```
$ php tools/client-release-notes
This is the first release of the client: every operation of it is new, and the list is in
clients/typescript/CHANGELOG.md.

$ php tools/client-release-notes origin/develop~1
### Operations added

- token.issue@v1
- token.revoke@v1

$ php tools/client-release-notes nope@@@ ; echo "exit $?"
client-release-notes: nope@@@ is not a revision of this repository.
exit 1
```

A ref that does not exist is an error rather than an empty baseline: reported as a first release it would
list every operation as new and a reader would believe it.

`src/Client/ClientReleaseNotes.php` holds that comparison, with per-file 100 percent line and branch
coverage measured in the PHP 8.3 image.

## What is not done, and why

The publish itself has not run: the repository holds no `NPM_TOKEN`, and the npm account is the owner's.
`gh api repos/jooservices/wordpress-core/actions/secrets` lists no secret this session can read, and the
workflow fails with a named error rather than silently skipping when the token is absent. Everything up to
that one step is proved above; the registry step waits for the credential.
