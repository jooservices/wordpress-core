import { describe, expect, test } from 'vitest';
import { readFileSync } from 'node:fs';
import Ajv2020 from 'ajv/dist/2020.js';
import { compileJudge } from '../validation/validator.ts';
import type { Schema } from '../form/schema.ts';

const root = new URL( '../../../', import.meta.url );
const read = ( file: string ) =>
	JSON.parse( readFileSync( new URL( file, root ), 'utf8' ) ) as Record<
		string,
		unknown
	>;
const pointers = ( schema: Schema, payload: unknown, paged = false ) =>
	( compileJudge( schema, paged )?.( payload ) ?? [] ).map(
		( one ) => one.pointer
	);

describe( 'the browser validator', () => {
	test( 'accepts what the schema allows and says nothing', () => {
		expect( pointers( { type: 'string' }, 'a' ) ).toEqual( [] );
	} );

	test( 'reports a violation once, at the pointer, with a message', () => {
		const judge = compileJudge(
			{
				type: 'object',
				properties: { a: { type: 'integer', minimum: 5 } },
			},
			false
		);
		const violations = judge?.( { a: 1 } ) ?? [];

		expect( violations ).toHaveLength( 1 );
		expect( violations[ 0 ]?.pointer ).toBe( '/a' );
		expect( violations[ 0 ]?.message ).toContain( '>= 5' );
	} );

	test( 'names an undeclared member at the member, escaping the pointer syntax', () => {
		expect(
			pointers(
				{ type: 'object', additionalProperties: false },
				{ 'a/b': 1, 'c~d': 2 }
			).sort()
		).toEqual( [ '/a~1b', '/c~0d' ] );
	} );

	test( 'reports a missing member at the object, as the server does', () => {
		expect(
			pointers(
				{
					type: 'object',
					properties: { a: { type: 'string' } },
					required: [ 'a' ],
				},
				{}
			)
		).toEqual( [ '' ] );
	} );

	test( 'does not judge the paging members of a paginated capability', () => {
		const schema = { type: 'object', additionalProperties: false };

		expect(
			pointers( schema, { cursor: 'x', pageSize: 5 }, true )
		).toEqual( [] );
		expect( pointers( schema, { cursor: 'x' }, false ) ).toEqual( [
			'/cursor',
		] );
	} );

	test( 'keeps the paging members out of a payload that is not an object', () => {
		expect( pointers( { type: 'object' }, [ 1 ], true ) ).toEqual( [ '' ] );
		expect( pointers( { type: 'object' }, null, true ) ).toEqual( [ '' ] );
	} );

	test( 'sees an empty object as the empty list the server sees, and an empty list at the root as the empty object', () => {
		const list: Schema = {
			type: 'object',
			properties: { args: { type: 'array' }, map: { type: 'object' } },
		};

		expect( pointers( list, { args: {} } ) ).toEqual( [] );
		expect( pointers( list, { map: {} } ) ).toEqual( [ '/map' ] );
		expect( pointers( { type: 'object' }, [] ) ).toEqual( [] );
		expect(
			pointers( { type: 'object' }, { '0': 'a', '1': 'b' } )
		).toEqual( [ '' ] );
		expect( pointers( list, { args: { '0': 'a' } } ) ).toEqual( [] );
		expect( pointers( list, { map: { '1': 'a' } } ) ).toEqual( [] );
		expect( pointers( { type: 'array' }, { a: { b: [ {} ] } } ) ).toEqual( [
			'',
		] );
	} );

	test( 'reports the branches of an anyOf and not the anyOf itself', () => {
		expect(
			pointers(
				{
					anyOf: [
						{ type: 'object', required: [ 'a' ] },
						{ type: 'string' },
					],
				},
				1
			)
		).toEqual( [ '' ] );
	} );

	test( 'answers null for a schema it cannot build, leaving the verdict to the server', () => {
		expect( compileJudge( { type: 'not-a-type' }, false ) ).toBeNull();
		expect( compileJudge( { notAKeyword: 1 }, false ) ).toBeNull();
	} );

	test( 'AC4 is pinned to an exact version, the installed one, of the draft the schemas declare', () => {
		const manifest = read( 'package.json' ) as {
			devDependencies: Record< string, string >;
		};
		const pinned = manifest.devDependencies.ajv as string;
		const installed = read( 'node_modules/ajv/package.json' ) as {
			version: string;
		};
		const lock = read( 'package-lock.json' ) as {
			packages: Record< string, { version: string } >;
		};

		expect( pinned ).toMatch( /^\d+\.\d+\.\d+$/ );
		expect( installed.version ).toBe( pinned );
		expect( lock.packages[ 'node_modules/ajv' ]?.version ).toBe( pinned );
		expect( new Ajv2020().defaultMeta() ).toBe(
			'https://json-schema.org/draft/2020-12/schema'
		);
	} );
} );
