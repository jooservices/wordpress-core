import { describe, expect, test } from 'vitest';
import { classify, payloadOf } from '../form/schema.ts';

describe( 'what a schema asks the form to draw', () => {
	test( 'a scalar is a field of its own kind, with the bounds the schema gives', () => {
		expect(
			classify( { type: 'string', minLength: 1, maxLength: 191 } )
		).toMatchObject( { kind: 'string', minLength: 1, maxLength: 191 } );
		expect( classify( { type: 'integer', minimum: 1 } ) ).toMatchObject( {
			kind: 'integer',
			minimum: 1,
		} );
		expect( classify( { type: 'number' } ) ).toMatchObject( {
			kind: 'number',
		} );
		expect( classify( { type: 'boolean' } ) ).toMatchObject( {
			kind: 'boolean',
		} );
		expect( classify( { type: 'null' } ) ).toMatchObject( {
			kind: 'null',
		} );
	} );

	test( 'an enum is a choice among the values it lists, whatever its type says', () => {
		expect(
			classify( { type: 'string', enum: [ 'post', 'term' ] } )
		).toEqual( { kind: 'enum', options: [ 'post', 'term' ] } );
		expect( classify( { enum: [ 1, 'a', null ] } ) ).toEqual( {
			kind: 'enum',
			options: [ 1, 'a', null ],
		} );
	} );

	test( 'an object with named members is a group, each member marked required or not', () => {
		const field = classify( {
			type: 'object',
			required: [ 'key' ],
			properties: {
				key: { type: 'string' },
				value: { type: 'integer' },
			},
		} );

		expect( field ).toMatchObject( { kind: 'object' } );
		expect(
			field.kind === 'object'
				? field.members.map( ( one ) => [ one.name, one.required ] )
				: null
		).toEqual( [
			[ 'key', true ],
			[ 'value', false ],
		] );
	} );

	test( 'an object with no named members is an open map of whatever additionalProperties allows', () => {
		expect( classify( { type: 'object' } ) ).toEqual( {
			kind: 'map',
			valueSchema: true,
		} );
		expect(
			classify( { type: 'object', additionalProperties: true } )
		).toEqual( {
			kind: 'map',
			valueSchema: true,
		} );
		expect(
			classify( {
				type: 'object',
				additionalProperties: { type: 'string' },
			} )
		).toEqual( { kind: 'map', valueSchema: { type: 'string' } } );
	} );

	test( 'an object that allows nothing is a group of no members', () => {
		expect(
			classify( { type: 'object', additionalProperties: false } )
		).toEqual( { kind: 'object', members: [] } );
	} );

	test( 'an array is a list of what items says, or of anything when it says nothing', () => {
		expect(
			classify( { type: 'array', items: { type: 'string' } } )
		).toEqual( {
			kind: 'array',
			itemSchema: { type: 'string' },
			minItems: 0,
			maxItems: null,
		} );
		expect(
			classify( { type: 'array', minItems: 1, maxItems: 4 } )
		).toEqual( {
			kind: 'array',
			itemSchema: true,
			minItems: 1,
			maxItems: 4,
		} );
	} );

	test( 'a schema that constrains nothing, or says true, is a JSON field', () => {
		expect( classify( {} ) ).toEqual( { kind: 'json' } );
		expect( classify( true ) ).toEqual( { kind: 'json' } );
		expect( classify( { description: 'Any JSON value.' } ) ).toEqual( {
			kind: 'json',
		} );
		expect( classify( false ) ).toEqual( { kind: 'json' } );
	} );

	test( 'anyOf is a choice among its alternatives, and several types are one alternative each', () => {
		expect(
			classify( {
				anyOf: [
					{ type: 'integer', minimum: 1 },
					{ type: 'string', pattern: '^[1-9][0-9]*$' },
				],
			} )
		).toEqual( {
			kind: 'variant',
			alternatives: [
				{ type: 'integer', minimum: 1 },
				{ type: 'string', pattern: '^[1-9][0-9]*$' },
			],
		} );
		expect( classify( { type: [ 'object', 'array' ] } ) ).toEqual( {
			kind: 'variant',
			alternatives: [ { type: 'object' }, { type: 'array' } ],
		} );
	} );

	test( 'the parts of a schema outside anyOf stay with every alternative', () => {
		const field = classify( {
			description: 'Either.',
			type: [ 'string', 'null' ],
			maxLength: 5,
		} );

		expect( field ).toEqual( {
			kind: 'variant',
			alternatives: [
				{ description: 'Either.', type: 'string', maxLength: 5 },
				{ description: 'Either.', type: 'null', maxLength: 5 },
			],
		} );
	} );

	test( 'a type the form does not know is a JSON field rather than a guess', () => {
		expect( classify( { type: 'mystery' } ) ).toEqual( { kind: 'json' } );
	} );
} );

describe( 'the payload a form answers', () => {
	test( 'leaves an optional member out rather than sending null', () => {
		expect( payloadOf( { key: 'blogname', value: undefined } ) ).toEqual( {
			key: 'blogname',
		} );
		expect(
			'value' in ( payloadOf( { value: undefined } ) as object )
		).toBe( false );
	} );

	test( 'keeps a null the person chose, because that is a value', () => {
		expect( payloadOf( { value: null } ) ).toEqual( { value: null } );
	} );

	test( 'cleans nested objects and the items of lists the same way', () => {
		expect(
			payloadOf( {
				a: { b: undefined, c: 1 },
				list: [ { x: undefined, y: 2 }, undefined, 3 ],
			} )
		).toEqual( { a: { c: 1 }, list: [ { y: 2 }, null, 3 ] } );
	} );

	test( 'answers nothing at all for nothing', () => {
		expect( payloadOf( undefined ) ).toBeUndefined();
	} );

	test( 'leaves scalars as they are', () => {
		expect( payloadOf( 'text' ) ).toBe( 'text' );
		expect( payloadOf( 0 ) ).toBe( 0 );
		expect( payloadOf( false ) ).toBe( false );
	} );
} );
