// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import type { Schema } from '../form/schema.ts';
import { choose, click, draw, type, type Drawn } from './render.tsx';
import { Harness, payload } from './form-harness.tsx';

let drawn: Drawn | null = null;

const show = async (
	schema: Schema,
	initial?: unknown,
	required = true
): Promise< HTMLElement > => {
	drawn = await draw(
		<Harness schema={ schema } initial={ initial } required={ required } />
	);

	return drawn.container;
};

const input = ( container: HTMLElement, at = 0 ) =>
	container.querySelectorAll( 'input' )[ at ] as HTMLInputElement;
const select = ( container: HTMLElement, at = 0 ) =>
	container.querySelectorAll( 'select' )[ at ] as HTMLSelectElement;
const button = ( container: HTMLElement, label: string, at = 0 ) =>
	[ ...container.querySelectorAll( 'button' ) ].filter(
		( one ) => one.textContent === label
	)[ at ] as HTMLButtonElement;

afterEach( async () => {
	await drawn?.unmount();
	drawn = null;
} );

describe( 'a string field', () => {
	test( 'sends what is typed and nothing when it is cleared', async () => {
		const page = await show( { type: 'string', description: 'A key' } );

		expect( page.textContent ).toContain( 'A key' );
		await type( input( page ), 'abc' );
		expect( payload( page ) ).toBe( 'abc' );
		await type( input( page ), '' );
		expect( payload( page ) ).toBeNull();
	} );
} );

describe( 'a number field', () => {
	test( 'sends a whole number and refuses a fraction', async () => {
		const page = await show( { type: 'integer' } );

		await type( input( page ), '12' );
		expect( payload( page ) ).toBe( 12 );
		await type( input( page ), '1.5' );
		expect( page.textContent ).toContain( 'Enter a whole number.' );
		expect( payload( page ) ).toBeNull();
		await type( input( page ), '' );
		expect( page.textContent ).not.toContain( 'Enter a whole number.' );
	} );

	test( 'sends a fraction when the schema is a number', async () => {
		const page = await show( { type: 'number' } );

		await type( input( page ), '1.5' );
		expect( payload( page ) ).toBe( 1.5 );
		await type( input( page ), 'x' );
		expect( page.textContent ).toContain( 'Enter a number.' );
	} );
} );

describe( 'a boolean field', () => {
	test( 'is unset, yes or no', async () => {
		const page = await show( { type: 'boolean' } );

		await choose( select( page ), 'true' );
		expect( payload( page ) ).toBe( true );
		await choose( select( page ), 'false' );
		expect( payload( page ) ).toBe( false );
		await choose( select( page ), '' );
		expect( payload( page ) ).toBeNull();
	} );
} );

describe( 'an enum field', () => {
	test( 'sends the option picked, whatever its type', async () => {
		const page = await show( { enum: [ 'post', 3, null ] } );

		await choose( select( page ), '1' );
		expect( payload( page ) ).toBe( 3 );
		await choose( select( page ), '0' );
		expect( payload( page ) ).toBe( 'post' );
	} );
} );

describe( 'a null field', () => {
	test( 'sends null', async () => {
		const page = await show( { type: 'null' } );

		expect( payload( page ) ).toBeNull();
		expect( page.textContent ).toContain( 'value' );
	} );
} );

describe( 'a field that takes any JSON', () => {
	test( 'reads JSON and says when it is not', async () => {
		const page = await show( true );
		const area = page.querySelector( 'textarea' ) as HTMLTextAreaElement;

		await type( area, '{"a":[1,2]}' );
		expect( payload( page ) ).toEqual( { a: [ 1, 2 ] } );
		await type( area, '{' );
		expect( page.textContent ).toContain( 'This is not valid JSON.' );
		expect( payload( page ) ).toBeNull();
		await type( area, '' );
		expect( payload( page ) ).toBeNull();
	} );
} );

describe( 'an object field', () => {
	const schema: Schema = {
		type: 'object',
		properties: {
			key: { type: 'string' },
			count: { type: 'integer' },
		},
		required: [ 'key' ],
		additionalProperties: false,
	};

	test( 'marks what is required and leaves unset members out', async () => {
		const page = await show( schema );

		expect( page.textContent ).toContain( 'key *' );
		await type( input( page, 0 ), 'k' );
		expect( payload( page ) ).toEqual( { key: 'k' } );
		await type( input( page, 1 ), '3' );
		expect( payload( page ) ).toEqual( { key: 'k', count: 3 } );
		await type( input( page, 1 ), '' );
		expect( payload( page ) ).toEqual( { key: 'k' } );
	} );

	test( 'an optional object nobody filled in is absent', async () => {
		const page = await show( schema, undefined, false );

		await type( input( page, 0 ), 'k' );
		await type( input( page, 0 ), '' );
		expect( payload( page ) ).toBeNull();
	} );
} );

describe( 'a list field', () => {
	const schema: Schema = { type: 'array', items: { type: 'string' } };

	test( 'adds, edits, reorders and removes items', async () => {
		const page = await show( schema, undefined, false );

		await click( button( page, 'Add item' ) );
		await click( button( page, 'Add item' ) );
		await type( input( page, 0 ), 'a' );
		await type( input( page, 1 ), 'b' );
		expect( payload( page ) ).toEqual( [ 'a', 'b' ] );

		await click( button( page, 'Move down', 0 ) );
		expect( payload( page ) ).toEqual( [ 'b', 'a' ] );
		expect( input( page, 0 ).value ).toBe( 'b' );

		await click( button( page, 'Move up', 1 ) );
		expect( payload( page ) ).toEqual( [ 'a', 'b' ] );

		await click( button( page, 'Remove', 0 ) );
		expect( payload( page ) ).toEqual( [ 'b' ] );
		await click( button( page, 'Remove', 0 ) );
		expect( payload( page ) ).toBeNull();
	} );

	test( 'moving one item leaves the others where they are', async () => {
		const page = await show( schema, [ 'a', 'b', 'c' ] );

		await click( button( page, 'Move down', 0 ) );
		expect( payload( page ) ).toEqual( [ 'b', 'a', 'c' ] );
	} );

	test( 'an item nobody filled in is sent as null', async () => {
		const page = await show( schema );

		await click( button( page, 'Add item' ) );
		expect( payload( page ) ).toEqual( [ null ] );
	} );

	test( 'a required list that was emptied is an empty list', async () => {
		const page = await show( schema, [ 'a' ] );

		await click( button( page, 'Remove' ) );
		expect( payload( page ) ).toEqual( [] );
	} );

	test( 'keeps to the number of items the schema allows', async () => {
		const page = await show(
			{
				type: 'array',
				items: { type: 'string' },
				minItems: 1,
				maxItems: 2,
			},
			[ 'a', 'b' ]
		);

		expect( button( page, 'Add item' ).disabled ).toBe( true );
		await click( button( page, 'Remove', 0 ) );
		expect( button( page, 'Remove' ).disabled ).toBe( true );
		expect( button( page, 'Add item' ).disabled ).toBe( false );
	} );

	test( 'an array with no items schema holds any JSON', async () => {
		const page = await show( { type: 'array' } );

		await click( button( page, 'Add item' ) );
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'{"x":1}'
		);
		expect( payload( page ) ).toEqual( [ { x: 1 } ] );
	} );
} );

describe( 'a map field', () => {
	const schema: Schema = {
		type: 'object',
		additionalProperties: { type: 'integer' },
	};

	test( 'edits entries by key and skips an entry with no key', async () => {
		const page = await show( schema, undefined, false );

		await click( button( page, 'Add entry' ) );
		await type( input( page, 1 ), '4' );
		expect( payload( page ) ).toBeNull();
		await type( input( page, 0 ), 'one' );
		expect( payload( page ) ).toEqual( { one: 4 } );

		await click( button( page, 'Remove' ) );
		expect( payload( page ) ).toBeNull();
	} );

	test( 'says when a key is used twice and keeps the first', async () => {
		const page = await show( schema, { a: 1 } );

		await click( button( page, 'Add entry' ) );
		await type( input( page, 2 ), 'a' );
		await type( input( page, 3 ), '2' );
		expect( page.textContent ).toContain(
			'This key is already used above.'
		);
		expect( payload( page ) ).toEqual( { a: 1 } );
	} );

	test( 'a required map nobody filled in is an empty object', async () => {
		const page = await show( schema, { a: 1 } );

		await click( button( page, 'Remove' ) );
		expect( payload( page ) ).toEqual( {} );
	} );

	test( 'an optional map nobody filled in is absent', async () => {
		const page = await show( schema, { a: 1 }, false );

		await click( button( page, 'Remove' ) );
		expect( payload( page ) ).toBeNull();
	} );

	test( 'a map whose values may be anything takes JSON', async () => {
		const page = await show( { type: 'object' } );

		await click( button( page, 'Add entry' ) );
		await type( input( page, 0 ), 'k' );
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'[1]'
		);
		expect( payload( page ) ).toEqual( { k: [ 1 ] } );
	} );
} );

describe( 'a variant field', () => {
	const schema: Schema = {
		anyOf: [ { type: 'integer' }, { type: 'string', title: 'Name' } ],
	};

	test( 'draws the alternative chosen and empties the value on a switch', async () => {
		const page = await show( schema );

		await type( input( page ), '5' );
		expect( payload( page ) ).toBe( 5 );
		await choose( select( page ), '1' );
		expect( payload( page ) ).toBeNull();
		await type( input( page ), 'five' );
		expect( payload( page ) ).toBe( 'five' );
		expect( page.textContent ).toContain( 'Name' );
	} );

	test( 'starts on the alternative the value already fits', async () => {
		const page = await show( schema, 'text' );

		expect( select( page ).value ).toBe( '1' );
	} );

	test( 'a type list with null offers null', async () => {
		const page = await show( { type: [ 'string', 'null' ] } );

		await choose( select( page ), '1' );
		expect( payload( page ) ).toBeNull();
		await choose( select( page ), '0' );
		await type( input( page ), 'x' );
		expect( payload( page ) ).toBe( 'x' );
	} );

	test( 'names alternatives without a title or type by what they draw', async () => {
		const page = await show( { anyOf: [ true, { enum: [ 1 ] } ] } );

		expect( page.textContent ).toContain( 'json' );
		expect( page.textContent ).toContain( 'enum' );
	} );

	test( 'recognises a list, an object and a number among alternatives', async () => {
		const alternatives: Schema = {
			anyOf: [
				{ type: 'string' },
				{ type: 'array', items: { type: 'string' } },
				{ type: 'object', additionalProperties: { type: 'string' } },
				{ type: 'number' },
			],
		};

		expect( select( await show( alternatives, [ 'a' ] ) ).value ).toBe(
			'1'
		);
		await drawn?.unmount();
		expect( select( await show( alternatives, { a: 'b' } ) ).value ).toBe(
			'2'
		);
		await drawn?.unmount();
		expect( select( await show( alternatives, 1.5 ) ).value ).toBe( '3' );
	} );
} );

describe( 'the schemas of the real capabilities', () => {
	test( 'settings.set: a key and a value of any kind', async () => {
		const page = await show( {
			type: 'object',
			properties: { key: { type: 'string' }, value: true },
			required: [ 'key', 'value' ],
			additionalProperties: false,
		} );

		await type( input( page ), 'blogname' );
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'"Site"'
		);
		expect( payload( page ) ).toEqual( { key: 'blogname', value: 'Site' } );
	} );

	test( 'schedule.create: a list of any items, a time and a recurrence or null', async () => {
		const page = await show( {
			type: 'object',
			properties: {
				args: { type: 'array' },
				nextRun: { type: 'integer' },
				recurrence: { anyOf: [ { type: 'string' }, { type: 'null' } ] },
			},
			required: [ 'nextRun' ],
			additionalProperties: false,
		} );

		await type( input( page, 0 ), '1700000000' );
		await choose( select( page ), '1' );
		expect( payload( page ) ).toEqual( {
			nextRun: 1700000000,
			recurrence: null,
		} );
		await click( button( page, 'Add item' ) );
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'7'
		);
		expect( payload( page ) ).toEqual( {
			nextRun: 1700000000,
			recurrence: null,
			args: [ 7 ],
		} );
	} );
} );

describe( 'descriptions and edge cases', () => {
	test( 'every kind of field shows the description the schema gives', async () => {
		const page = await show( {
			type: 'object',
			properties: {
				any: { description: 'Any JSON.' },
				list: { type: 'array', description: 'A list.' },
				map: { type: 'object', description: 'A map.' },
				pick: {
					description: 'A variant.',
					anyOf: [ { type: 'string' }, { type: 'integer' } ],
				},
				group: {
					type: 'object',
					description: 'A group.',
					properties: { a: { type: 'string' } },
				},
			},
		} );

		for ( const text of [
			'Any JSON.',
			'A list.',
			'A map.',
			'A variant.',
			'A group.',
		] ) {
			expect( page.textContent ).toContain( text );
		}
	} );

	test( 'a variant that starts on null selects the null alternative', async () => {
		const page = await show( { type: [ 'string', 'null' ] }, null );

		expect( select( page ).value ).toBe( '1' );
	} );

	test( 'a type list of one type is that type', async () => {
		const page = await show( { type: [ 'integer' ] } );

		await type( input( page ), '8' );
		expect( payload( page ) ).toBe( 8 );
	} );

	test( 'a JSON field starts with the value it was given', async () => {
		const page = await show( true, { a: 1 } );

		expect(
			( page.querySelector( 'textarea' ) as HTMLTextAreaElement ).value
		).toBe( '{"a":1}' );
	} );

	test( 'an enum starts on the option the value is', async () => {
		const page = await show( { enum: [ 'a', 'b' ] }, 'b' );

		expect( select( page ).value ).toBe( '1' );
		await choose( select( page ), '' );
		expect( payload( page ) ).toBeNull();
	} );
} );

describe( 'what the review of the form found', () => {
	test( 'a JSON number too large to send is refused with a reason, and a finite edit clears it', async () => {
		const page = await show( true );
		const area = page.querySelector( 'textarea' ) as HTMLTextAreaElement;

		await type( area, '{"n":[1e309]}' );
		expect( page.textContent ).toContain( 'too large to send' );
		expect( payload( page ) ).toBeNull();
		await type( area, '{"n":[1e308]}' );
		expect( page.textContent ).not.toContain( 'too large to send' );
		expect( payload( page ) ).toEqual( { n: [ 1e308 ] } );
	} );

	test( 'a number of 309 digits is refused', async () => {
		const page = await show( { type: 'integer' } );

		await type( input( page ), '9'.repeat( 309 ) );
		expect( page.textContent ).toContain( 'Enter a whole number.' );
		expect( payload( page ) ).toBeNull();
	} );

	test( 'a map keeps keys named like the properties of every object', async () => {
		const page = await show(
			{ type: 'object', additionalProperties: { type: 'boolean' } },
			undefined,
			false
		);

		for ( const [ at, key ] of [
			'constructor',
			'toString',
			'__proto__',
		].entries() ) {
			await click( button( page, 'Add entry' ) );
			await type( input( page, at ), key );
			await choose( select( page, at ), 'true' );
		}

		const sent = payload( page ) as Record< string, unknown >;

		expect( Object.keys( sent ) ).toEqual( [
			'constructor',
			'toString',
			'__proto__',
		] );
		expect( page.textContent ).not.toContain( 'already used' );
	} );

	test( 'an optional null member is absent until it is chosen', async () => {
		const page = await show( {
			type: 'object',
			properties: { gone: { type: 'null' } },
		} );

		expect( payload( page ) ).toBeNull();
		await choose( select( page ), 'null' );
		expect( payload( page ) ).toEqual( { gone: null } );
		await choose( select( page ), '' );
		expect( payload( page ) ).toEqual( {} );
	} );

	test( 'a required null member is held from the start', async () => {
		const page = await show( {
			type: 'object',
			properties: { gone: { type: 'null' } },
			required: [ 'gone' ],
		} );

		expect( payload( page ) ).toEqual( { gone: null } );
	} );

	test( 'switching the alternative empties the controls of the one left', async () => {
		const page = await show( { anyOf: [ true, { enum: [ 1 ] }, true ] } );
		const area = () =>
			page.querySelector( 'textarea' ) as HTMLTextAreaElement | null;

		await type( area() as HTMLTextAreaElement, '{"a":1}' );
		await choose( select( page ), '2' );
		expect( area()?.value ).toBe( '' );
		expect( payload( page ) ).toBeNull();
	} );

	test( 'an anyOf that only says what is required draws the object, not alternatives', async () => {
		const page = await show( {
			type: 'object',
			properties: {
				slug: { type: 'string' },
				name: { type: 'string' },
			},
			required: [ 'slug' ],
			anyOf: [ { required: [ 'name' ] }, { required: [ 'slug' ] } ],
		} );

		expect( page.textContent ).toContain( 'slug *' );
		expect( page.querySelectorAll( 'select' ) ).toHaveLength( 0 );
		await type( input( page, 0 ), 'editor' );
		expect( payload( page ) ).toEqual( { slug: 'editor' } );
	} );
} );

describe( 'errors shown against the controls they name', () => {
	const shown = async (
		schema: Schema,
		initial: unknown,
		errors: Record< string, string[] >
	) => {
		drawn = await draw(
			<Harness schema={ schema } initial={ initial } errors={ errors } />
		);

		return [
			...drawn.container.querySelectorAll( '.joos-core-field-error' ),
		].map( ( one ) => one.textContent );
	};

	test( 'the whole input is the empty pointer', async () => {
		expect(
			await shown(
				{ type: 'object', properties: {} },
				{},
				{ '': [ 'No.' ] }
			)
		).toEqual( [ 'No.' ] );
	} );

	test( 'a member whose name holds a slash or a tilde is found by its escaped pointer', async () => {
		const schema: Schema = {
			type: 'object',
			properties: {
				'a/b': { type: 'string' },
				'c~d': { type: 'string' },
			},
		};

		expect(
			await shown(
				schema,
				{},
				{ '/a~1b': [ 'slash' ], '/c~0d': [ 'tilde' ] }
			)
		).toEqual( [ 'slash', 'tilde' ] );
	} );

	test( 'an entry of a map is found by its key', async () => {
		expect(
			await shown(
				{ type: 'object', additionalProperties: { type: 'boolean' } },
				{ flag: true },
				{ '/flag': [ 'Not a flag.' ] }
			)
		).toEqual( [ 'Not a flag.' ] );
	} );

	test( 'a choice between alternatives shows what is wrong once, not once for the choice and once for the alternative', async () => {
		expect(
			await shown(
				{ anyOf: [ { type: 'string' }, { type: 'integer' } ] },
				'x',
				{ '': [ 'Wrong.' ] }
			)
		).toEqual( [ 'Wrong.' ] );
	} );

	test( 'nothing is drawn for a pointer no control has', async () => {
		expect(
			await shown(
				{ type: 'object', properties: {} },
				{},
				{ '/nope': [ 'Lost.' ] }
			)
		).toEqual( [] );
	} );
} );
