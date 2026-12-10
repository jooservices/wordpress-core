// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { CoreError } from '@jooservices/core-client';
import { AuditScreen } from '../components/AuditScreen.tsx';
import { click, type, type Drawn } from './render.tsx';
import { api, drawWithStore, forbidden } from './support.tsx';

const row = ( id: number, overrides: Record< string, unknown > = {} ) => ( {
	id,
	actor: 'cookie:7',
	capability: 'settings.get@v1',
	result: 'ok',
	request_id: `req-${ id }`,
	duration_ms: 12,
	context: { key: 'blogname' },
	created_at: '2026-12-10 09:00:00',
	...overrides,
} );

describe( 'the audit screen', () => {
	let drawn: Drawn | null = null;

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	const cells = () =>
		[ ...( drawn?.container.querySelectorAll( 'tbody tr' ) ?? [] ) ].map(
			( tr ) =>
				[ ...tr.querySelectorAll( 'td' ) ].map(
					( cell ) => cell.textContent
				)
		);

	const field = ( label: string ) =>
		[ ...( drawn?.container.querySelectorAll( 'label' ) ?? [] ) ]
			.find( ( one ) => one.textContent === label )
			?.parentElement?.querySelector( 'input' ) as HTMLInputElement;

	test( 'lists the newest rows with who, what, how it ended, which request and how long', async () => {
		drawn = await drawWithStore(
			api( {
				auditListV1: async () =>
					( {
						items: [
							row( 2, {
								result: 'joos.forbidden',
								duration_ms: 3,
							} ),
							row( 1 ),
						],
						next: null,
					} ) as never,
			} ),
			<AuditScreen />
		);

		expect( cells().map( ( one ) => one.slice( 0, 6 ) ) ).toEqual( [
			[
				'2026-12-10 09:00:00',
				'cookie:7',
				'settings.get@v1',
				'joos.forbidden',
				'req-2',
				'3',
			],
			[
				'2026-12-10 09:00:00',
				'cookie:7',
				'settings.get@v1',
				'ok',
				'req-1',
				'12',
			],
		] );
	} );

	test( 'shows what was asked, as the recorded JSON, only when a row recorded one', async () => {
		drawn = await drawWithStore(
			api( {
				auditListV1: async () =>
					( {
						items: [ row( 2, { context: null } ), row( 1 ) ],
						next: null,
					} ) as never,
			} ),
			<AuditScreen />
		);

		const rows = [ ...drawn.container.querySelectorAll( 'tbody tr' ) ];
		expect( rows[ 0 ]?.querySelector( 'pre' ) ).toBeNull();
		expect( rows[ 1 ]?.querySelector( 'pre' )?.textContent ).toBe(
			JSON.stringify( { key: 'blogname' }, null, 2 )
		);
	} );

	test( 'says no row matches when the trail has none for the filters in force', async () => {
		drawn = await drawWithStore( api(), <AuditScreen /> );

		expect( drawn.container.textContent ).toContain( 'No row matches.' );
		expect( drawn.container.querySelector( 'table' ) ).toBeNull();
	} );

	test( 'searches with the filters typed, which combine, and trims what was typed', async () => {
		const asked: unknown[] = [];
		drawn = await drawWithStore(
			api( {
				auditListV1: async ( input ) => {
					asked.push( input );

					return { items: [], next: null } as never;
				},
			} ),
			<AuditScreen />
		);

		await type( field( 'Actor' ), ' cookie:7 ' );
		await type( field( 'Capability' ), 'settings.set@v1' );
		await type( field( 'Request id' ), 'req-9' );
		await click(
			[ ...drawn.container.querySelectorAll( 'button' ) ].find(
				( button ) => button.textContent === 'Search'
			) ?? null
		);

		expect( asked.at( -1 ) ).toEqual( {
			pageSize: 50,
			actor: 'cookie:7',
			capability: 'settings.set@v1',
			request_id: 'req-9',
		} );
	} );

	test( 'clearing the filters empties the fields and searches again with none', async () => {
		const asked: unknown[] = [];
		drawn = await drawWithStore(
			api( {
				auditListV1: async ( input ) => {
					asked.push( input );

					return { items: [], next: null } as never;
				},
			} ),
			<AuditScreen />
		);
		await type( field( 'Actor' ), 'cookie:7' );

		await click(
			[ ...drawn.container.querySelectorAll( 'button' ) ].find(
				( button ) => button.textContent === 'Clear'
			) ?? null
		);

		expect( field( 'Actor' ).value ).toBe( '' );
		expect( asked.at( -1 ) ).toEqual( { pageSize: 50 } );
	} );

	test( 'offers the next page only when there is one and appends it', async () => {
		let calls = 0;
		drawn = await drawWithStore(
			api( {
				auditListV1: async () => {
					calls += 1;

					return (
						calls === 1
							? { items: [ row( 2 ) ], next: 'c1' }
							: { items: [ row( 1 ) ], next: null }
					) as never;
				},
			} ),
			<AuditScreen />
		);
		const more = () =>
			[ ...( drawn?.container.querySelectorAll( 'button' ) ?? [] ) ].find(
				( button ) => button.textContent === 'Load more'
			) ?? null;
		expect( more() ).not.toBeNull();

		await click( more() );

		expect( cells().map( ( one ) => one[ 4 ] ) ).toEqual( [
			'req-2',
			'req-1',
		] );
		expect( more() ).toBeNull();
	} );

	test( 'renders the problem document of a refused read rather than an empty screen', async () => {
		drawn = await drawWithStore(
			api( {
				auditListV1: async () => {
					throw new CoreError( forbidden, 403, 'req-5' );
				},
			} ),
			<AuditScreen />
		);

		expect( drawn.container.textContent ).toContain( 'joos.forbidden' );
		expect( drawn.container.textContent ).toContain(
			'The caller may not run this capability.'
		);
		expect( drawn.container.querySelector( 'table' ) ).toBeNull();
	} );

	test( 'keeps the rows already read above the problem when a later page is refused', async () => {
		let calls = 0;
		drawn = await drawWithStore(
			api( {
				auditListV1: async () => {
					calls += 1;

					if ( calls === 2 ) {
						throw new CoreError( forbidden, 403, 'req-6' );
					}

					return { items: [ row( 1 ) ], next: 'c1' } as never;
				},
			} ),
			<AuditScreen />
		);

		await click(
			[ ...drawn.container.querySelectorAll( 'button' ) ].find(
				( button ) => button.textContent === 'Load more'
			) ?? null
		);

		expect( drawn.container.textContent ).toContain( 'joos.forbidden' );
		expect( cells() ).toHaveLength( 1 );
	} );
} );
