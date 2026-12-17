import { describe, expect, test } from 'vitest';
import { compileJudge } from '../validation/validator.ts';
import type { Schema } from '../form/schema.ts';

const pointers = ( schema: Schema, payload: unknown ) =>
	( compileJudge( schema, false )?.( payload ) ?? [] )
		.map( ( one ) => one.pointer )
		.sort();

describe( 'the errors the server would also have reported', () => {
	test( 'a wrong type hides every other keyword of the same schema', () => {
		expect(
			pointers(
				{ type: 'object', required: [ 'a' ], properties: {} },
				'text'
			)
		).toEqual( [ '' ] );
	} );

	test( 'a failing member hides the combining keywords beside it, but not the other members', () => {
		const schema: Schema = {
			type: 'object',
			properties: {
				a: { type: 'string' },
				b: { type: 'integer', minimum: 5 },
			},
			anyOf: [ { required: [ 'c' ] }, { required: [ 'd' ] } ],
		};

		expect( pointers( schema, { a: 1, b: 1 } ) ).toEqual( [ '/a', '/b' ] );
		expect( pointers( schema, {} ) ).toEqual( [ '' ] );
	} );

	test( 'is judged per item: one item failing its type does not hide another failing its length', () => {
		const schema: Schema = {
			type: 'array',
			items: { type: 'string', minLength: 2 },
			anyOf: [ { minItems: 9 } ],
		};

		expect( pointers( schema, [ 1, 'a', 'bb' ] ) ).toEqual( [
			'/0',
			'/1',
		] );
	} );

	test( 'holds for the positional items of a list', () => {
		const schema: Schema = {
			type: 'array',
			prefixItems: [ { type: 'string' }, { type: 'integer' } ],
			minItems: 2,
			items: false,
			anyOf: [ { minItems: 9 } ],
		};

		expect( pointers( schema, [ 1, 'x' ] ) ).toEqual( [ '/0', '/1' ] );
	} );

	test( 'holds for the names of members, and for if and then', () => {
		expect(
			pointers(
				{ propertyNames: { pattern: '^a' }, anyOf: [ true ] },
				{
					b: 1,
				}
			)
		).toEqual( [ '' ] );
		expect(
			pointers(
				{ if: { type: 'string' }, then: { minLength: 3 }, not: false },
				'ab'
			)
		).toEqual( [ '' ] );
	} );

	test( 'a keyword it does not know the shape of is reported where it is', () => {
		expect(
			pointers(
				{
					type: 'object',
					dependentRequired: { a: [ 'b' ] },
				},
				{ a: 1 }
			)
		).toEqual( [ '' ] );
	} );

	test( 'a schema that is false refuses the whole document', () => {
		expect( pointers( false, 1 ) ).toEqual( [ '' ] );
	} );
} );
