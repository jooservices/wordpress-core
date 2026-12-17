import { describe, expect, test } from 'vitest';
import { readFileSync } from 'node:fs';
import { compileJudge } from '../validation/validator.ts';
import type { Schema } from '../form/schema.ts';

/** One payload, and the pointers the production validation stage refused it at. */
interface Case {
	readonly payload: unknown;
	readonly pointers: readonly string[];
}

const root = new URL( '../../../', import.meta.url );

/**
 * What the server answered for a corpus of payloads of every registered capability. It is
 * built from the real input schemas by `tools/validation-parity-fixture`, and
 * `make validation-parity-check` fails when it is not what the server answers now.
 */
const fixture = JSON.parse(
	readFileSync(
		new URL( 'js/admin-ui/tests/fixtures/validation-parity.json', root ),
		'utf8'
	)
) as Record<
	string,
	{ schema: string; paginated: boolean; cases: readonly Case[] }
>;

const read = ( file: string ) =>
	JSON.parse( readFileSync( new URL( file, root ), 'utf8' ) ) as Schema;

describe( 'the browser validator against the server, for every registered capability', () => {
	test( 'the fixture covers capabilities, each with payloads the server accepts and refuses', () => {
		const keys = Object.keys( fixture );

		expect( keys.length ).toBeGreaterThanOrEqual( 34 );

		for ( const key of keys ) {
			const refused = fixture[ key ]?.cases.filter(
				( one ) => one.pointers.length > 0
			).length;
			const accepted = fixture[ key ]?.cases.filter(
				( one ) => one.pointers.length === 0
			).length;

			expect( [ key, accepted ] ).not.toEqual( [ key, 0 ] );
			expect( [ key, refused ] ).not.toEqual( [ key, 0 ] );
		}
	} );

	test( 'AC4 every input schema declares the draft the browser validator implements and the server validates with', () => {
		const declared = Object.values( fixture ).map(
			( entry ) =>
				( read( entry.schema ) as Record< string, unknown > ).$schema
		);

		expect( new Set( declared ) ).toEqual(
			new Set( [ 'https://json-schema.org/draft/2020-12/schema' ] )
		);
	} );

	describe.each( Object.entries( fixture ) )( '%s', ( key, entry ) => {
		const judge = compileJudge( read( entry.schema ), entry.paginated );

		test( 'compiles, so the browser does judge it', () => {
			expect( judge ).not.toBeNull();
		} );

		test( 'AC1 refuses each payload at the pointers the server reports', () => {
			const differences = entry.cases
				.map( ( one ) => ( {
					payload: JSON.stringify( one.payload ).slice( 0, 120 ),
					server: one.pointers,
					browser: ( judge?.( one.payload ) ?? [] )
						.map( ( violation ) => violation.pointer )
						.sort(),
				} ) )
				.filter(
					( one ) =>
						JSON.stringify( one.server ) !==
						JSON.stringify( one.browser )
				);

			expect( [ key, differences ] ).toEqual( [ key, [] ] );
		} );

		test( 'AC3 accepts a payload only if the server accepts it, and the reverse', () => {
			const disagree = entry.cases.filter(
				( one ) =>
					( judge?.( one.payload ).length === 0 ) !==
					( one.pointers.length === 0 )
			);

			expect( [ key, disagree.length ] ).toEqual( [ key, 0 ] );
		} );
	} );
} );
