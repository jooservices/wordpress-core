// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { CoreError, type CoreRequest } from '@jooservices/core-client';
import { RunnerScreen } from '../components/RunnerScreen.tsx';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import { createAdminStore } from '../store.ts';
import { choose, click, draw, type, type Drawn } from './render.tsx';
import { api, drawWithStore, forbidden } from './support.tsx';

const registered = [
	{
		key: 'settings.get@v1',
		side_effect: 'pure',
		policy: 'manage_options',
		paginated: false,
		input_schema: {
			type: 'object',
			properties: { key: { type: 'string', minLength: 1 } },
			required: [ 'key' ],
			additionalProperties: false,
		},
	},
	{
		key: 'settings.set@v1',
		side_effect: 'local_write',
		policy: 'manage_options',
		paginated: false,
		input_schema: {
			type: 'object',
			properties: {
				key: { type: 'string', minLength: 1 },
				value: true,
			},
			required: [ 'key', 'value' ],
			additionalProperties: false,
		},
	},
	{
		key: 'cache.flush@v1',
		side_effect: 'local_write',
		policy: 'manage_options',
		paginated: false,
		input_schema: {
			type: 'object',
			properties: {
				group: { type: 'string', minLength: 1 },
				dry_run: { type: 'boolean' },
			},
			required: [ 'group', 'dry_run' ],
			additionalProperties: false,
		},
	},
	{
		key: 'mail.send@v1',
		side_effect: 'external',
		policy: 'manage_options',
		paginated: false,
		input_schema: { type: 'object', additionalProperties: false },
	},
	{
		key: 'user.erase@v1',
		side_effect: 'mixed',
		policy: 'edit_users',
		paginated: false,
		input_schema: { type: 'object', additionalProperties: false },
	},
];

interface Run {
	key: string;
	input: unknown;
	request: CoreRequest;
}

function client(
	runs: Run[],
	answer: ( run: Run ) => Promise< unknown > = async () => ( { done: true } )
) {
	return api( {
		capabilityListV1: async () =>
			( { items: registered, next: null } ) as never,
		execute: async ( key, input, request ) => {
			const one = { key, input, request };
			runs.push( one );
			Object.assign( request.meta ?? {}, {
				status: 200,
				requestId: `req-${ runs.length }`,
			} );

			return answer( one );
		},
	} );
}

const buttons = ( page: HTMLElement ) =>
	[ ...page.querySelectorAll( 'button' ) ].map( ( one ) => one.textContent );
const button = ( page: HTMLElement, label: string ) =>
	[ ...page.querySelectorAll( 'button' ) ].find(
		( one ) => one.textContent === label
	) as HTMLButtonElement;
const confirm = ( page: HTMLElement ) =>
	page.querySelector( '.joos-core-confirm' );
const pick = async ( page: HTMLElement, key: string ) =>
	choose( page.querySelector( 'select' ) as HTMLSelectElement, key );

describe( 'confirming a write and asking a dry run first', () => {
	let drawn: Drawn | null = null;

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	test( 'AC1 a read executes without a confirmation', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore( client( runs ), <RunnerScreen /> );
		const page = drawn.container;

		await pick( page, 'settings.get@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await click( button( page, 'Execute' ) );

		expect( confirm( page ) ).toBeNull();
		expect( runs ).toHaveLength( 1 );
	} );

	test( 'AC1 a write asks first, naming the capability and showing the payload and what it changes, and sends nothing until confirmed', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore( client( runs ), <RunnerScreen /> );
		const page = drawn.container;

		await pick( page, 'settings.set@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'"Site"'
		);
		await click( button( page, 'Execute…' ) );

		expect( runs ).toHaveLength( 0 );
		expect(
			page.querySelector( '.joos-core-confirm h3' )?.textContent
		).toBe( 'Run settings.set@v1?' );
		expect(
			page.querySelector( '.joos-core-confirm__payload' )?.textContent
		).toBe( JSON.stringify( { key: 'blogname', value: 'Site' }, null, 2 ) );
		expect(
			page.querySelector( '.joos-core-confirm__effect' )?.textContent
		).toBe( 'It changes data on this site.' );

		await click( button( page, 'Run settings.set@v1' ) );

		expect( runs ).toHaveLength( 1 );
		expect( runs[ 0 ]?.input ).toEqual( {
			key: 'blogname',
			value: 'Site',
		} );
		expect( confirm( page ) ).toBeNull();
	} );

	test( 'cancelling sends nothing', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore( client( runs ), <RunnerScreen /> );
		const page = drawn.container;

		await pick( page, 'settings.set@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'1'
		);
		await click( button( page, 'Execute…' ) );
		await click( button( page, 'Cancel' ) );

		expect( runs ).toHaveLength( 0 );
		expect( confirm( page ) ).toBeNull();
	} );

	test( 'changing the form withdraws the question, so what is confirmed is what is sent', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore( client( runs ), <RunnerScreen /> );
		const page = drawn.container;

		await pick( page, 'settings.set@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'1'
		);
		await click( button( page, 'Execute…' ) );
		expect( confirm( page ) ).not.toBeNull();

		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'2'
		);

		expect( confirm( page ) ).toBeNull();
		expect( runs ).toHaveLength( 0 );
	} );

	test( 'AC3 a capability with an effect outside the site is confirmed with its payload and says it cannot be undone from here', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore( client( runs ), <RunnerScreen /> );
		const page = drawn.container;

		await pick( page, 'mail.send@v1' );
		await click( button( page, 'Execute…' ) );

		expect(
			page.querySelector( '.joos-core-confirm__effect' )?.textContent
		).toBe(
			'It has an effect outside this site, which cannot be undone from here.'
		);
		expect(
			page.querySelector( '.joos-core-confirm__payload' )?.textContent
		).toBe( '{}' );
		expect( runs ).toHaveLength( 0 );
	} );

	test( 'AC2 a capability that takes a dry run shows its outcome before the real call can be made', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore(
			client( runs, async ( one ) => ( {
				would_flush: ( one.input as { dry_run: boolean } ).dry_run
					? 12
					: 0,
			} ) ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await pick( page, 'cache.flush@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'posts'
		);

		// The form has no control for dry_run: the Runner sets it.
		expect( page.textContent ).not.toContain( 'dry_run' + ' *' );
		expect( button( page, 'Run for real…' ).disabled ).toBe( true );
		expect(
			page.querySelector( '.joos-core-dry-run-first' )
		).not.toBeNull();

		await click( button( page, 'Dry run' ) );

		expect( runs.map( ( one ) => one.input ) ).toEqual( [
			{ group: 'posts', dry_run: true },
		] );
		expect(
			page.querySelector( '.joos-core-result h3' )?.textContent
		).toBe( 'Dry run result' );
		expect(
			page.querySelector( '.joos-core-answer' )?.textContent
		).toContain( '"would_flush": 12' );
		expect( button( page, 'Run for real…' ).disabled ).toBe( false );
		expect( page.querySelector( '.joos-core-dry-run-first' ) ).toBeNull();

		await click( button( page, 'Run for real…' ) );

		expect( runs ).toHaveLength( 1 );
		expect(
			page.querySelector( '.joos-core-confirm__payload' )?.textContent
		).toBe( JSON.stringify( { group: 'posts', dry_run: false }, null, 2 ) );
		expect(
			page.querySelector( '.joos-core-confirm__dry-run' )?.textContent
		).toContain( 'The dry run above was made for this payload.' );

		await click( button( page, 'Run cache.flush@v1' ) );

		expect( runs.map( ( one ) => one.input ) ).toEqual( [
			{ group: 'posts', dry_run: true },
			{ group: 'posts', dry_run: false },
		] );
		expect(
			page.querySelector( '.joos-core-result h3' )?.textContent
		).toBe( 'Result' );
	} );

	test( 'a dry run that was refused does not offer the real call', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore(
			client( runs, async () => {
				throw new CoreError(
					{
						...forbidden,
						status: 422,
						code: 'joos.validation_failed',
					},
					422,
					'req-5'
				);
			} ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await pick( page, 'cache.flush@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'posts'
		);
		await click( button( page, 'Dry run' ) );

		expect( page.querySelector( '.joos-core-problem' ) ).not.toBeNull();
		expect( button( page, 'Run for real…' ).disabled ).toBe( true );
	} );

	test( 'a dry run is for the form it was made for: changing the form asks for another', async () => {
		drawn = await drawWithStore( client( [] ), <RunnerScreen /> );
		const page = drawn.container;

		await pick( page, 'cache.flush@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'posts'
		);
		await click( button( page, 'Dry run' ) );
		expect( button( page, 'Run for real…' ).disabled ).toBe( false );

		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'options'
		);

		expect( button( page, 'Run for real…' ).disabled ).toBe( true );
	} );

	test( 'AC4 a capability the caller may not run is marked unavailable with the reason and offers no execute control', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore( client( runs ), <RunnerScreen /> );
		const page = drawn.container;
		const labels = [ ...page.querySelectorAll( 'option' ) ].map(
			( one ) => one.textContent
		);

		expect( labels ).toContain( 'user.erase@v1 (unavailable)' );
		expect( labels ).toContain( 'settings.set@v1' );

		await pick( page, 'user.erase@v1' );

		expect(
			page.querySelector( '.joos-core-unavailable-capability' )
				?.textContent
		).toContain(
			'Your account does not hold the right this needs: edit_users.'
		);
		expect(
			page.querySelector( '.joos-core-unavailable-capability' )
				?.textContent
		).toContain( 'joos.forbidden' );
		expect(
			buttons( page ).filter( ( label ) =>
				/Execute|Dry run|Run for real/.test( label ?? '' )
			)
		).toEqual( [] );
		expect( page.querySelector( '.joos-core-request-headers' ) ).toBeNull();
		expect( runs ).toHaveLength( 0 );
	} );

	test( 'focus moves into the question when it opens and goes back to the button that opened it when it closes', async () => {
		drawn = await drawWithStore( client( [] ), <RunnerScreen /> );
		const page = drawn.container;

		await pick( page, 'settings.set@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'1'
		);
		const opener = button( page, 'Execute…' );
		opener.focus();
		await click( opener );

		expect( page.ownerDocument.activeElement ).toBe( confirm( page ) );

		await click( button( page, 'Cancel' ) );

		expect( page.ownerDocument.activeElement ).toBe( opener );
	} );

	test( 'the dry run and the real call are sent under different idempotency keys, each stable for a retry', async () => {
		const runs: Run[] = [];
		drawn = await drawWithStore( client( runs ), <RunnerScreen /> );
		const page = drawn.container;

		await pick( page, 'cache.flush@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'posts'
		);
		await type(
			page.querySelectorAll( 'input' )[ 2 ] as HTMLInputElement,
			'once'
		);
		await click( button( page, 'Dry run' ) );
		await click( button( page, 'Dry run' ) );
		await click( button( page, 'Run for real…' ) );
		await click( button( page, 'Run cache.flush@v1' ) );

		expect( runs.map( ( one ) => one.request.idempotencyKey ) ).toEqual( [
			'once:dry-run',
			'once:dry-run',
			'once',
		] );
	} );

	test( 'a dry run that is refused after one that was answered withdraws the approval', async () => {
		let calls = 0;
		drawn = await drawWithStore(
			client( [], async () => {
				calls += 1;

				if ( calls === 2 ) {
					throw new CoreError(
						{
							...forbidden,
							status: 422,
							code: 'joos.validation_failed',
						},
						422,
						'req-8'
					);
				}

				return { dry_run: true };
			} ),
			<RunnerScreen />
		);
		const page = drawn.container;

		await pick( page, 'cache.flush@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'posts'
		);
		await click( button( page, 'Dry run' ) );
		expect( button( page, 'Run for real…' ).disabled ).toBe( false );

		await click( button( page, 'Dry run' ) );

		expect( page.querySelector( '.joos-core-problem' ) ).not.toBeNull();
		expect( button( page, 'Run for real…' ).disabled ).toBe( true );
	} );

	test( 'a question that is open when the caller loses the right to run the capability is withdrawn with its buttons', async () => {
		let rights: Record< string, string > = {
			read: 'role',
			manage_options: 'role',
		};
		const runs: Run[] = [];
		const base = client( runs );
		const registry = createRegistry();
		const store = createAdminStore( {
			...base,
			capabilityEffectiveV1: async () => ( {
				user: 7,
				capabilities: rights,
			} ),
		} );
		registry.register( store );
		drawn = await draw(
			<RegistryProvider value={ registry }>
				<RunnerScreen />
			</RegistryProvider>
		);
		const page = drawn.container;

		await pick( page, 'settings.set@v1' );
		await type(
			page.querySelector( 'input' ) as HTMLInputElement,
			'blogname'
		);
		await type(
			page.querySelector( 'textarea' ) as HTMLTextAreaElement,
			'1'
		);
		await click( button( page, 'Execute…' ) );
		expect( confirm( page ) ).not.toBeNull();

		// Something else makes the site take the right away, and the rights are read again.
		rights = { read: 'role' };
		await (
			registry.dispatch( store ) as unknown as {
				execute: ( call: unknown ) => Promise< unknown >;
			}
		 ).execute( { key: 'capability.revoke@v1', input: {}, write: true } );
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

		expect( confirm( page ) ).toBeNull();
		expect(
			page.querySelector( '.joos-core-unavailable-capability' )
		).not.toBeNull();
		expect( runs ).toHaveLength( 1 );
	} );
} );
