/**
 * The package as a consumer meets it: what it loads, what it exports, and that the
 * compiler refuses a call the contract does not allow.
 *
 * These tests need no site. They hold the two claims a generated client lives or dies
 * by: the published module can be imported by Node, and a wrong call does not compile.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');

test('the built package is a module Node can import', async () => {
    // An extensionless relative import compiles and then fails to resolve at runtime,
    // which is a package that passes every check and that nobody can install.
    const loaded = (await import('../dist/index.js')) as Record<string, unknown>;

    assert.equal(typeof loaded['CoreClient'], 'function');
    assert.equal(typeof loaded['CoreTransport'], 'function');
    assert.equal(typeof loaded['CoreError'], 'function');
});

test('every relative import of the published module carries its extension', () => {
    for (const file of ['dist/index.js', 'dist/generated.js', 'dist/transport.js']) {
        const source = readFileSync(resolve(root, file), 'utf8');
        const specifiers = [...source.matchAll(/from '(\.[^']*)'/g)].map((match) => match[1] ?? '');

        for (const specifier of specifiers) {
            assert.ok(specifier.endsWith('.js'), file + ' imports ' + specifier + ' with no extension.');
        }
    }
});

test('a call the contract does not allow does not compile', () => {
    const compiler = spawnSync(
        process.execPath,
        [resolve(root, 'node_modules/typescript/bin/tsc'), '--project', 'tsconfig.type-error.json'],
        { cwd: root, encoding: 'utf8' },
    );

    assert.notEqual(compiler.status, 0, 'The compiler accepted a key of the wrong type.');
    assert.match(compiler.stdout, /error TS2322|error TS2345/);
    assert.match(compiler.stdout, /type-error\.ts/);
});
