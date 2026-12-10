// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { CoreError } from '@jooservices/core-client';
import { TokensScreen } from '../components/TokensScreen.tsx';
import type { AdminApi } from '../store.ts';
import { click, type, type Drawn } from './render.tsx';
import { api, drawWithStore, forbidden, issued } from './support.tsx';

const token = ( id: number, overrides: Record< string, unknown > = {} ) => ( {
	id,
	label: `Token ${ id }`,
	account_id: 7,
	capabilities: [ 'settings.get@v1', 'settings.list@v1' ],
	expires_at: null,
	last_used_at: null,
	created_at: '2026-12-01 08:00:00',
	revoked_at: null,
	revoked: false,
	...overrides,
} );

const keys = [ 'settings.get@v1', 'settings.set@v1' ];

const withKeys = ( overrides: Partial< AdminApi > = {} ) =>
	api( {
		capabilityListV1: async () =>
			( {
				items: keys.map( ( key ) => ( { key } ) ),
				next: null,
			} ) as never,
		...overrides,
	} );

describe( 'the tokens screen', () => {
	let drawn: Drawn | null = null;

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
		document.body.replaceChildren();
	} );

	const text = () => drawn?.container.textContent ?? '';
	const button = ( label: string, root: ParentNode = document ) =>
		[ ...root.querySelectorAll( 'button' ) ].find(
			( one ) => one.textContent === label
		) ?? null;
	const fieldOf = ( label: string ) =>
		[ ...( drawn?.container.querySelectorAll( 'label' ) ?? [] ) ]
			.find( ( one ) => one.textContent === label )
			?.parentElement?.querySelector( 'input' ) as HTMLInputElement;
	const rows = () =>
		[
			...( drawn?.container.querySelectorAll(
				'.joos-core-tokens tbody tr'
			) ?? [] ),
		].map( ( tr ) =>
			[ ...tr.querySelectorAll( 'td' ) ].map(
				( cell ) => cell.textContent
			)
		);

	test( 'lists every token with its label, scope, last use, expiry and state', async () => {
		drawn = await drawWithStore(
			withKeys( {
				tokenListV1: async () =>
					( {
						items: [
							token( 2, {
								last_used_at: '2026-12-09 10:00:00',
								expires_at: '2027-01-01 00:00:00',
							} ),
							token( 1, {
								revoked: true,
								revoked_at: '2026-12-09 12:00:00',
							} ),
						],
						next: null,
					} ) as never,
			} ),
			<TokensScreen />
		);

		expect( rows().map( ( row ) => row.slice( 0, 5 ) ) ).toEqual( [
			[
				'Token 2',
				'settings.get@v1, settings.list@v1',
				'2026-12-09 10:00:00',
				'2027-01-01 00:00:00',
				'Active',
			],
			[
				'Token 1',
				'settings.get@v1, settings.list@v1',
				'Never',
				'Never',
				'Revoked 2026-12-09 12:00:00',
			],
		] );
	} );

	test( 'says a scope it could not read is unreadable rather than empty', async () => {
		drawn = await drawWithStore(
			withKeys( {
				tokenListV1: async () =>
					( {
						items: [ token( 1, { capabilities: null } ) ],
						next: null,
					} ) as never,
			} ),
			<TokensScreen />
		);

		expect( rows()[ 0 ]?.[ 1 ] ).toBe( 'Unreadable' );
	} );

	test( 'says no token has been issued when there is none', async () => {
		drawn = await drawWithStore( withKeys(), <TokensScreen /> );

		expect( text() ).toContain( 'No token has been issued.' );
		expect(
			drawn.container.querySelector( '.joos-core-tokens' )
		).toBeNull();
	} );

	test( 'chooses the scope from the registered capabilities, one box each', async () => {
		drawn = await drawWithStore( withKeys(), <TokensScreen /> );

		const boxes = [
			...drawn.container.querySelectorAll( '.joos-core-scope label' ),
		].map( ( label ) => label.textContent );
		expect( boxes ).toEqual( keys );
	} );

	test( 'will not issue without a label and at least one capability', async () => {
		drawn = await drawWithStore( withKeys(), <TokensScreen /> );
		const issue = () => button( 'Issue token', drawn?.container );

		expect( issue()?.disabled ).toBe( true );
		await type( fieldOf( 'Label' ), 'Build bot' );
		expect( issue()?.disabled ).toBe( true );
		await click(
			drawn.container.querySelector( '.joos-core-scope input' )
		);
		expect( issue()?.disabled ).toBe( false );
	} );

	test( 'does not announce the value to a screen reader, whose live region would keep it', async () => {
		// WordPress prints this region on every admin page, and a notice speaks its text
		// into it. A token spoken there would outlive the notice that showed it.
		const region = document.createElement( 'div' );
		region.id = 'a11y-speak-polite';
		document.body.append( region );
		drawn = await drawWithStore( withKeys(), <TokensScreen /> );
		await type( fieldOf( 'Label' ), 'Build bot' );
		await click(
			drawn.container.querySelector( '.joos-core-scope input' )
		);

		await click( button( 'Issue token', drawn.container ) );

		expect( text() ).toContain( issued.token );
		expect( region.textContent ).not.toContain( issued.token );
	} );

	test( 'issues with the label, the chosen scope and the expiry, and shows the value once', async () => {
		const sent: unknown[] = [];
		let lists = 0;
		drawn = await drawWithStore(
			withKeys( {
				tokenListV1: async () => {
					lists += 1;

					return { items: [ token( 9 ) ], next: null } as never;
				},
				tokenIssueV1: async ( input ) => {
					sent.push( input );

					return issued;
				},
			} ),
			<TokensScreen />
		);
		await type( fieldOf( 'Label' ), 'Build bot' );
		await type( fieldOf( 'Expires in days (optional)' ), '30' );
		await click(
			drawn.container.querySelector( '.joos-core-scope input' )
		);

		await click( button( 'Issue token', drawn.container ) );

		expect( sent ).toEqual( [
			{
				label: 'Build bot',
				capabilities: [ 'settings.get@v1' ],
				expires_in_days: 30,
			},
		] );
		expect( text() ).toContain( issued.token );
		expect( text() ).toContain( 'It will not be shown again.' );
		expect( lists ).toBe( 2 );
		// The form is empty again, ready for the next token.
		expect( fieldOf( 'Label' ).value ).toBe( '' );

		await click( button( 'Done', drawn.container ) );

		expect( text() ).not.toContain( issued.token );
		expect( text() ).not.toContain( 'It will not be shown again.' );
		// Nowhere on the page, the hidden live region a screen reader is told through
		// included: a value announced there would outlive the notice that showed it.
		expect( document.body.innerHTML ).not.toContain( issued.token );
	} );

	test( 'sends no expiry when none was typed, and ignores one that is not a whole number of days', async () => {
		const sent: Record< string, unknown >[] = [];
		drawn = await drawWithStore(
			withKeys( {
				tokenIssueV1: async ( input ) => {
					sent.push( input );

					return issued;
				},
			} ),
			<TokensScreen />
		);

		for ( const days of [ '', 'soon', '0', '1.5' ] ) {
			await type( fieldOf( 'Label' ), 'Build bot' );
			await type( fieldOf( 'Expires in days (optional)' ), days );
			await click(
				drawn.container.querySelector( '.joos-core-scope input' )
			);
			await click( button( 'Issue token', drawn.container ) );
			await click( button( 'Done', drawn.container ) );
		}

		expect( sent.map( ( one ) => 'expires_in_days' in one ) ).toEqual( [
			false,
			false,
			false,
			false,
		] );
	} );

	test( 'renders the problem document when issuing is refused, and shows no token', async () => {
		drawn = await drawWithStore(
			withKeys( {
				tokenIssueV1: async () => {
					throw new CoreError( forbidden, 403, 'req-4' );
				},
			} ),
			<TokensScreen />
		);
		await type( fieldOf( 'Label' ), 'Build bot' );
		await click(
			drawn.container.querySelector( '.joos-core-scope input' )
		);

		await click( button( 'Issue token', drawn.container ) );

		expect( text() ).toContain( 'joos.forbidden' );
		expect( text() ).not.toContain( 'It will not be shown again.' );
	} );

	test( 'asks for a confirmation that names the token before revoking, and revokes only when confirmed', async () => {
		const revoked: unknown[] = [];
		drawn = await drawWithStore(
			withKeys( {
				tokenListV1: async () =>
					( {
						items: [ token( 9, { label: 'Build bot' } ) ],
						next: null,
					} ) as never,
				tokenRevokeV1: async ( input ) => {
					revoked.push( input );

					return { id: input.id, revoked: true };
				},
			} ),
			<TokensScreen />
		);

		await click( button( 'Revoke', drawn.container ) );
		const dialog = document.querySelector( '.components-modal__content' );
		expect( dialog?.textContent ).toContain( 'Build bot' );
		expect( dialog?.textContent ).toContain( '#9' );
		expect( revoked ).toEqual( [] );

		await click( button( 'Cancel' ) );
		expect(
			document.querySelector( '.components-modal__content' )
		).toBeNull();
		expect( revoked ).toEqual( [] );

		await click( button( 'Revoke', drawn.container ) );
		await click( button( 'Revoke token' ) );

		expect( revoked ).toEqual( [ { id: 9 } ] );
		expect(
			document.querySelector( '.components-modal__content' )
		).toBeNull();
	} );

	test( 'closing the confirmation by its own close control revokes nothing', async () => {
		const revoked: unknown[] = [];
		drawn = await drawWithStore(
			withKeys( {
				tokenListV1: async () =>
					( { items: [ token( 9 ) ], next: null } ) as never,
				tokenRevokeV1: async ( given ) => {
					revoked.push( given );

					return { id: given.id, revoked: true };
				},
			} ),
			<TokensScreen />
		);
		await click( button( 'Revoke', drawn.container ) );

		await click( document.querySelector( 'button[aria-label="Close"]' ) );

		expect(
			document.querySelector( '.components-modal__content' )
		).toBeNull();
		expect( revoked ).toEqual( [] );
	} );

	test( 'taking a capability out of the scope again leaves the form unable to issue', async () => {
		drawn = await drawWithStore( withKeys(), <TokensScreen /> );
		await type( fieldOf( 'Label' ), 'Build bot' );
		const box = () =>
			drawn?.container.querySelector( '.joos-core-scope input' ) ?? null;

		await click( box() );
		expect( button( 'Issue token', drawn.container )?.disabled ).toBe(
			false
		);
		await click( box() );

		expect( button( 'Issue token', drawn.container )?.disabled ).toBe(
			true
		);
	} );

	test( 'a token that was revoked is not offered for revocation again', async () => {
		drawn = await drawWithStore(
			withKeys( {
				tokenListV1: async () =>
					( {
						items: [
							token( 1, {
								revoked: true,
								revoked_at: '2026-12-09 12:00:00',
							} ),
						],
						next: null,
					} ) as never,
			} ),
			<TokensScreen />
		);

		expect( button( 'Revoke', drawn.container ) ).toBeNull();
	} );

	test( 'renders the problem document when revoking is refused', async () => {
		drawn = await drawWithStore(
			withKeys( {
				tokenListV1: async () =>
					( { items: [ token( 9 ) ], next: null } ) as never,
				tokenRevokeV1: async () => {
					throw new CoreError( forbidden, 403, 'req-7' );
				},
			} ),
			<TokensScreen />
		);

		await click( button( 'Revoke', drawn.container ) );
		await click( button( 'Revoke token' ) );

		expect( text() ).toContain( 'joos.forbidden' );
		expect(
			document.querySelector( '.components-modal__content' )
		).toBeNull();
	} );

	test( 'offers neither the form nor a revoke button to a caller who may not manage the site', async () => {
		drawn = await drawWithStore(
			withKeys( {
				capabilityEffectiveV1: async () => ( {
					user: 7,
					capabilities: { read: 'role' },
				} ),
				tokenListV1: async () =>
					( { items: [ token( 9 ) ], next: null } ) as never,
			} ),
			<TokensScreen />
		);

		expect( rows() ).toHaveLength( 1 );
		expect( button( 'Issue token', drawn.container ) ).toBeNull();
		expect( button( 'Revoke', drawn.container ) ).toBeNull();
	} );

	test( 'never shows a token value that is on the list', async () => {
		drawn = await drawWithStore(
			withKeys( {
				tokenListV1: async () =>
					( { items: [ token( 9 ) ], next: null } ) as never,
			} ),
			<TokensScreen />
		);

		expect( text() ).not.toMatch( /[0-9a-f]{64}/ );
	} );

	test( 'renders the problem document of a refused list rather than an empty screen', async () => {
		drawn = await drawWithStore(
			withKeys( {
				tokenListV1: async () => {
					throw new CoreError( forbidden, 403, 'req-1' );
				},
			} ),
			<TokensScreen />
		);

		expect( text() ).toContain( 'joos.forbidden' );
		expect(
			drawn.container.querySelector( '.joos-core-tokens' )
		).toBeNull();
	} );

	test( 'renders the problem document when the registered capabilities cannot be read', async () => {
		drawn = await drawWithStore(
			api( {
				capabilityListV1: async () => {
					throw new CoreError( forbidden, 403, 'req-2' );
				},
			} ),
			<TokensScreen />
		);

		expect( text() ).toContain( 'joos.forbidden' );
		expect( button( 'Issue token', drawn.container ) ).toBeNull();
	} );
} );
