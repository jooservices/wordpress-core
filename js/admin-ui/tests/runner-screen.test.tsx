// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { CoreError } from '@jooservices/core-client';
import { RunnerScreen } from '../components/RunnerScreen.tsx';
import { choose, type, type Drawn } from './render.tsx';
import { api, drawWithStore, forbidden } from './support.tsx';

const registered = [
	{
		key: 'settings.set@v1',
		input_schema: {
			type: 'object',
			properties: { key: { type: 'string' }, value: true },
			required: [ 'key', 'value' ],
			additionalProperties: false,
		},
	},
	{ key: 'anything.do@v1', input_schema: true },
	{
		key: 'status.get@v1',
		input_schema: { type: 'object', additionalProperties: false },
	},
];

const withCapabilities = () =>
	api( {
		capabilityListV1: async () =>
			( { items: registered, next: null } ) as never,
	} );

describe( 'the runner screen', () => {
	let drawn: Drawn | null = null;

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	test( 'offers every registered capability and draws nothing until one is chosen', async () => {
		drawn = await drawWithStore( withCapabilities(), <RunnerScreen /> );
		const options = [ ...drawn.container.querySelectorAll( 'option' ) ].map(
			( one ) => one.value
		);

		expect( options ).toEqual( [
			'',
			'anything.do@v1',
			'settings.set@v1',
			'status.get@v1',
		] );
		expect( drawn.container.textContent ).not.toContain( 'Payload' );
	} );

	test( 'draws the form of the capability chosen and the payload it holds', async () => {
		drawn = await drawWithStore( withCapabilities(), <RunnerScreen /> );
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.set@v1'
		);
		expect( page.textContent ).toContain( 'key *' );

		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'"Site"'
		);

		expect( page.querySelector( 'pre' )?.textContent ).toBe(
			JSON.stringify( { key: 'blogname', value: 'Site' }, null, 2 )
		);
	} );

	test( 'keeps an explicit null in the preview', async () => {
		drawn = await drawWithStore( withCapabilities(), <RunnerScreen /> );
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'anything.do@v1'
		);
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'null'
		);

		expect( page.querySelector( 'pre' )?.textContent ).toBe( 'null' );
	} );

	test( 'starts a form with nothing typed when another capability is chosen', async () => {
		drawn = await drawWithStore( withCapabilities(), <RunnerScreen /> );
		const page = drawn.container;
		const picker = page.querySelector( 'select' ) as HTMLSelectElement;

		await choose( picker, 'settings.set@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await choose( picker, 'status.get@v1' );

		expect( page.querySelector( 'pre' )?.textContent ).toBe( '{}' );
		await choose( picker, 'settings.set@v1' );
		expect(
			( page.querySelector( 'input' ) as HTMLInputElement ).value
		).toBe( '' );
	} );

	test( 'shows the problem when the capabilities cannot be read', async () => {
		drawn = await drawWithStore(
			api( {
				capabilityListV1: async () => {
					throw new CoreError( forbidden, 403, 'req-1' );
				},
			} ),
			<RunnerScreen />
		);

		expect( drawn.container.textContent ).toContain( 'joos.forbidden' );
		expect( drawn.container.querySelector( 'select' ) ).toBeNull();
	} );

	test( 'says where Core would refuse the payload, at the pointer Core reports, and when it would accept it', async () => {
		drawn = await drawWithStore( withCapabilities(), <RunnerScreen /> );
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'settings.set@v1'
		);
		expect( page.textContent ).toContain(
			'Core would refuse this payload at 1 place.'
		);
		expect(
			page.querySelector( '.joos-core-violations code' )?.textContent
		).toBe( '(whole input)' );

		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'"Site"'
		);
		expect( page.querySelector( '.joos-core-violations' ) ).toBeNull();
		expect( page.textContent ).toContain(
			'Core would accept this payload.'
		);
	} );

	test( 'names several places when several are refused', async () => {
		drawn = await drawWithStore(
			api( {
				capabilityListV1: async () =>
					( {
						items: [
							{
								key: 'two.fields@v1',
								paginated: false,
								input_schema: {
									type: 'object',
									properties: {
										a: { type: 'integer', minimum: 5 },
										b: { type: 'string', minLength: 3 },
									},
									additionalProperties: false,
								},
							},
						],
						next: null,
					} ) as never,
			} ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'two.fields@v1'
		);
		const inputs = page.querySelectorAll( 'input' );
		await type( inputs[ 0 ] as HTMLInputElement, '1' );
		await type( inputs[ 1 ] as HTMLInputElement, 'x' );

		expect( page.textContent ).toContain(
			'Core would refuse this payload at 2 places.'
		);
		expect(
			[ ...page.querySelectorAll( '.joos-core-violations code' ) ].map(
				( one ) => one.textContent
			)
		).toEqual( [ '/a', '/b' ] );
	} );

	test( 'says so when the payload could not be checked, and does not call it accepted', async () => {
		drawn = await drawWithStore(
			api( {
				capabilityListV1: async () =>
					( {
						items: [
							{
								key: 'odd.schema@v1',
								paginated: false,
								input_schema: { type: 'not-a-type' },
							},
						],
						next: null,
					} ) as never,
			} ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await choose(
			page.querySelector( 'select' ) as HTMLSelectElement,
			'odd.schema@v1'
		);

		expect( page.textContent ).toContain(
			'This page could not check the payload.'
		);
		expect( page.textContent ).not.toContain(
			'Core would accept this payload.'
		);
	} );
} );
