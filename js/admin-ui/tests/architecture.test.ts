/**
 * The application reaches Core only through the generated client.
 *
 * A screen that called fetch itself, or built a URL to /wp-json, would be a second
 * client that nothing keeps in step with the contract: the first time the API changed it
 * would fail in a browser instead of in the compiler. The rule is read from the source,
 * so adding a call of that kind fails here and not in review.
 */

import { test } from 'vitest';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join( dirname( fileURLToPath( import.meta.url ) ), '..' );

/**
 * Every source file of the application: the tests describe the rule and are not bound by it.
 * @param directory
 */
function sources( directory: string ): string[] {
	return readdirSync( directory, { withFileTypes: true } ).flatMap(
		( entry ) => {
			const path = join( directory, entry.name );

			if ( entry.isDirectory() ) {
				return entry.name === 'tests' ? [] : sources( path );
			}

			return /\.(ts|tsx)$/.test( entry.name ) ? [ path ] : [];
		}
	);
}

const FORBIDDEN: readonly {
	readonly rule: string;
	readonly pattern: RegExp;
}[] = [
	{ rule: 'a direct fetch', pattern: /\bfetch\s*\(/ },
	{ rule: 'the apiFetch package', pattern: /apiFetch|@wordpress\/api-fetch/ },
	{ rule: 'a hand-built REST address', pattern: /wp-json|rest_route/ },
	{ rule: 'an XMLHttpRequest', pattern: /XMLHttpRequest/ },
];

test( 'the application has sources to check', () => {
	assert.ok( sources( root ).length >= 8 );
} );

for ( const { rule, pattern } of FORBIDDEN ) {
	test( `no source of the application uses ${ rule }`, () => {
		const offenders = sources( root )
			.filter( ( file ) => pattern.test( readFileSync( file, 'utf8' ) ) )
			.map( ( file ) => relative( root, file ) );

		assert.deepEqual( offenders, [] );
	} );
}

test( 'the one place that builds a client builds it from the generated package', () => {
	const entry = readFileSync( join( root, 'start.tsx' ), 'utf8' );

	assert.match( entry, /from '@jooservices\/core-client'/ );
} );
