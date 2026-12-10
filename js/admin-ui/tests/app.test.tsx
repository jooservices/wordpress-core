// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test } from 'vitest';
import { RegistryProvider, createRegistry } from '@wordpress/data';
import { CoreError, type CoreProblem } from '@jooservices/core-client';
import { App } from '../components/App.tsx';
import type { AppScreen } from '../screens.tsx';
import { createAdminStore, type AdminApi } from '../store.ts';
import { draw, settle, type Drawn } from './render.tsx';

const forbidden: CoreProblem = {
	type: 'urn:joos:problem:forbidden',
	title: 'Forbidden',
	status: 403,
	detail: 'The caller may not run this capability.',
	instance: '/joos/v1/capabilities/capability/effective/v1',
	code: 'joos.forbidden',
};

const screens: readonly AppScreen[] = [
	{
		id: 'overview',
		title: 'Overview',
		requires: null,
		render: () => <p>Overview body</p>,
	},
	{
		id: 'audit',
		title: 'Audit',
		requires: 'manage_options',
		render: () => <p>Audit body</p>,
	},
	{
		id: 'tokens',
		title: 'Tokens',
		requires: 'promote_users',
		render: () => <p>Tokens body</p>,
	},
];

function api( overrides: Partial< AdminApi > = {} ): AdminApi {
	return {
		statusGetV1: async () => ( { core: { version: '0.1.0' } } ) as never,
		capabilityEffectiveV1: async () => ( {
			user: 7,
			capabilities: { read: 'role', manage_options: 'role' },
		} ),
		...overrides,
	};
}

async function open(
	client: AdminApi,
	shown: readonly AppScreen[] = screens
): Promise< Drawn > {
	const registry = createRegistry();
	registry.register( createAdminStore( client ) );

	return draw(
		<RegistryProvider value={ registry }>
			<App screens={ shown } />
		</RegistryProvider>
	);
}

describe( 'the shell', () => {
	let drawn: Drawn | null = null;

	beforeEach( () => {
		window.location.hash = '';
	} );

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	test( 'shows a spinner until the rights of the caller are known', async () => {
		const registry = createRegistry();
		registry.register(
			createAdminStore(
				api( {
					capabilityEffectiveV1: () => new Promise( () => undefined ),
				} )
			)
		);

		drawn = await draw(
			<RegistryProvider value={ registry }>
				<App screens={ screens } />
			</RegistryProvider>
		);

		expect(
			drawn.container.querySelector( '.components-spinner' )
		).not.toBeNull();
		expect( drawn.container.querySelector( 'nav' ) ).toBeNull();
	} );

	test( 'offers the screens this caller may use and draws the first one', async () => {
		drawn = await open( api() );

		const links = [ ...drawn.container.querySelectorAll( 'nav a' ) ].map(
			( link ) => link.textContent
		);
		// The caller holds manage_options, not promote_users, so Tokens is not offered.
		expect( links ).toEqual( [ 'Overview', 'Audit' ] );
		expect( drawn.container.textContent ).toContain( 'Overview body' );
		expect(
			drawn.container.querySelector( 'nav a[aria-current="page"]' )
				?.textContent
		).toBe( 'Overview' );
		expect( drawn.container.querySelector( 'h1' )?.textContent ).toContain(
			'0.1.0'
		);
	} );

	test( 'follows the address to another screen the caller may use', async () => {
		drawn = await open( api() );

		window.location.hash = '#/audit';
		window.dispatchEvent( new HashChangeEvent( 'hashchange' ) );
		await settle();

		expect( drawn.container.textContent ).toContain( 'Audit body' );
		expect(
			drawn.container.querySelector( 'nav a[aria-current="page"]' )
				?.textContent
		).toBe( 'Audit' );
	} );

	test( 'does not open a screen by its address when the caller lacks the right it needs', async () => {
		window.location.hash = '#/tokens';
		drawn = await open( api() );

		expect( drawn.container.textContent ).toContain( 'Overview body' );
		expect( drawn.container.textContent ).not.toContain( 'Tokens body' );
	} );

	test( 'shows the refusal Core answered instead of an application with no screens', async () => {
		drawn = await open(
			api( {
				capabilityEffectiveV1: async () => {
					throw new CoreError( forbidden, 403, 'req-3' );
				},
			} )
		);

		expect( drawn.container.textContent ).toContain( 'Forbidden' );
		expect( drawn.container.textContent ).toContain( 'joos.forbidden' );
		expect( drawn.container.textContent ).toContain( 'req-3' );
		expect( drawn.container.querySelector( 'nav' ) ).toBeNull();
	} );

	test( 'draws without a version when the version could not be read', async () => {
		drawn = await open(
			api( {
				statusGetV1: async () => {
					throw new CoreError( forbidden, 403, null );
				},
			} )
		);

		expect( drawn.container.querySelector( 'h1' )?.textContent ).toBe(
			'JOOS Core'
		);
		expect( drawn.container.textContent ).toContain( 'Overview body' );
	} );

	test( 'the screens it ships open on an overview any caller may see', async () => {
		const registry = createRegistry();
		registry.register( createAdminStore( api() ) );

		drawn = await draw(
			<RegistryProvider value={ registry }>
				<App />
			</RegistryProvider>
		);

		expect( drawn.container.querySelector( 'nav a' )?.textContent ).toBe(
			'Overview'
		);
		expect( drawn.container.textContent ).toContain(
			'JOOservices Core is running'
		);
	} );
} );
