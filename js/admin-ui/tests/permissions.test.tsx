// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test } from 'vitest';
import { RegistryProvider, createRegistry } from '@wordpress/data';
import { App } from '../components/App.tsx';
import { createAdminStore, type AdminApi } from '../store.ts';
import { SCREENS } from '../screens.tsx';
import { draw, settle, type Drawn } from './render.tsx';
import { api, recorded } from './support.tsx';

const everything = {
	read: 'role',
	manage_options: 'role',
	activate_plugins: 'role',
	promote_users: 'role',
};

const caller = ( capabilities: Record< string, string > ) => async () => ( {
	user: 7,
	capabilities,
} );

async function open( client: AdminApi ): Promise< Drawn > {
	const registry = createRegistry();
	registry.register( createAdminStore( client ) );

	return draw(
		<RegistryProvider value={ registry }>
			<App />
		</RegistryProvider>
	);
}

describe( 'what the application offers a caller', () => {
	let drawn: Drawn | null = null;

	beforeEach( () => {
		window.location.hash = '';
	} );

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	const text = () => drawn?.container.textContent ?? '';
	const links = () =>
		[ ...( drawn?.container.querySelectorAll( 'nav a' ) ?? [] ) ].map(
			( link ) => link.textContent
		);

	test( 'lists nothing as unavailable to a caller who may run everything', async () => {
		drawn = await open(
			api( { capabilityEffectiveV1: caller( everything ) } )
		);

		expect( links() ).toEqual( [
			'Overview',
			'Status',
			'Modules',
			'Audit',
			'Tokens',
			'Runner',
		] );
		expect( text() ).not.toContain( 'Unavailable to you' );
	} );

	test( 'lists as unavailable, with the reason, a capability the caller may not run, and offers no screen for it', async () => {
		drawn = await open(
			api( {
				capabilityEffectiveV1: caller( {
					read: 'role',
					manage_options: 'role',
				} ),
			} )
		);

		expect( links() ).toEqual( [
			'Overview',
			'Status',
			'Audit',
			'Tokens',
			'Runner',
		] );
		const items = [
			...drawn.container.querySelectorAll( '.joos-core-unavailable li' ),
		].map( ( item ) => item.textContent );
		expect( items ).toEqual( [
			'module.list@v1joos.forbiddenYour account does not hold the right this needs: activate_plugins.',
		] );
		expect( text() ).toContain( 'Unavailable to you' );
	} );

	test( 'does not open a screen whose capability the caller may not run, by typing its address', async () => {
		window.location.hash = '#/modules';
		drawn = await open(
			api( {
				capabilityEffectiveV1: caller( {
					read: 'role',
					manage_options: 'role',
				} ),
			} )
		);

		expect(
			drawn.container.querySelector( '.joos-core-modules' )
		).toBeNull();
		expect(
			drawn.container.querySelector( 'nav a[aria-current="page"]' )
				?.textContent
		).toBe( 'Overview' );
	} );

	test( 'asks the site for nothing a subscriber may not read, whichever screen is opened', async () => {
		// A subscriber cannot reach the page at all, so this is the application's own line
		// of defence: every address is tried, and what the site was asked for is read back.
		const { client, calls } = recorded( {
			capabilityEffectiveV1: caller( { read: 'role' } ),
		} );
		drawn = await open( client );

		for ( const screen of SCREENS ) {
			window.location.hash = '#/' + screen.id;
			window.dispatchEvent( new HashChangeEvent( 'hashchange' ) );
			await settle();
		}

		expect( links() ).toEqual( [ 'Overview', 'Tokens' ] );
		expect( [ ...new Set( calls ) ].sort() ).toEqual( [
			'capabilityEffectiveV1',
			'tokenListV1',
		] );
	} );

	test( 'draws neither the issue form nor a revoke button for a caller who may not issue or revoke', async () => {
		window.location.hash = '#/tokens';
		drawn = await open(
			api( {
				capabilityEffectiveV1: caller( { read: 'role' } ),
				tokenListV1: async () =>
					( {
						items: [
							{
								id: 1,
								label: 'Mine',
								account_id: 7,
								capabilities: [ 'settings.get@v1' ],
								expires_at: null,
								last_used_at: null,
								created_at: '2026-12-01 08:00:00',
								revoked_at: null,
								revoked: false,
							},
						],
						next: null,
					} ) as never,
			} )
		);

		expect( text() ).toContain( 'Mine' );
		expect(
			drawn.container.querySelector( '.joos-core-issue' )
		).toBeNull();
		expect(
			[ ...drawn.container.querySelectorAll( 'button' ) ].some(
				( button ) => button.textContent === 'Revoke'
			)
		).toBe( false );
	} );

	test( 'does not read the version for a caller who may not read the status', async () => {
		const { client, calls } = recorded( {
			capabilityEffectiveV1: caller( { read: 'role' } ),
		} );
		drawn = await open( client );

		expect( calls ).not.toContain( 'statusGetV1' );
		expect( drawn.container.querySelector( 'h1' )?.textContent ).toBe(
			'JOOcore'
		);
	} );
} );
