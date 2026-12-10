// @vitest-environment jsdom

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { act } from 'react';
import { start } from '../start.tsx';
import { settle } from './render.tsx';

const valid = { restUrl: 'https://example.test/wp-json/', nonce: 'abc123' };

/** What the page looks like when the PHP side prepared it. */
function preparePage(): HTMLElement {
	const mount = document.createElement( 'div' );
	mount.id = 'joos-core-admin';
	document.body.append( mount );

	return mount;
}

describe( 'starting the application on a page', () => {
	beforeEach( () => {
		globalThis.IS_REACT_ACT_ENVIRONMENT = true;
		window.location.hash = '';
	} );

	afterEach( () => {
		document.body.replaceChildren();
		vi.restoreAllMocks();
		vi.unstubAllGlobals();
	} );

	test( 'does nothing on a page that has no element for it', () => {
		const before = document.body.innerHTML;

		expect( () => start( valid ) ).not.toThrow();
		// Nothing was drawn anywhere on the page.
		expect( document.body.innerHTML ).toBe( before );
	} );

	test( 'reaches Core through the client with the session cookie, the nonce and the REST root it was given', async () => {
		const seen: { url: string; init: RequestInit }[] = [];
		vi.stubGlobal( 'fetch', async ( url: string, init: RequestInit ) => {
			seen.push( { url, init } );
			const body = url.includes( 'status/get' )
				? { data: { core: { version: '0.1.0' } } }
				: {
						data: {
							user: 7,
							capabilities: {
								read: 'role',
								manage_options: 'role',
							},
						},
					};

			return new Response( JSON.stringify( body ), {
				status: 200,
				headers: { 'Content-Type': 'application/json' },
			} );
		} );
		const mount = preparePage();

		await act( async () => start( valid ) );
		await settle();

		expect( mount.querySelector( 'nav a' )?.textContent ).toBe(
			'Overview'
		);
		expect( mount.querySelector( 'h1' )?.textContent ).toContain( '0.1.0' );
		expect( seen.length ).toBeGreaterThan( 0 );

		for ( const call of seen ) {
			expect(
				call.url.startsWith(
					'https://example.test/wp-json/joos/v1/capabilities/'
				)
			).toBe( true );
			expect(
				( call.init.headers as Record< string, string > )[
					'X-WP-Nonce'
				]
			).toBe( 'abc123' );
			expect( call.init.credentials ).toBe( 'same-origin' );
		}
	} );

	test( 'shows a page assembled without its configuration instead of starting a client', async () => {
		const fetchSpy = vi.fn();
		vi.stubGlobal( 'fetch', fetchSpy );
		const mount = preparePage();

		await act( async () => start( undefined ) );
		await settle();

		expect( mount.textContent ).toContain(
			'The admin application could not start'
		);
		expect( mount.textContent ).toContain( 'configuration' );
		expect( fetchSpy ).not.toHaveBeenCalled();
	} );

	test( 'a fault that is not about the configuration is not hidden behind a notice', () => {
		preparePage();
		// The transport reads fetch when it is built, so a global that throws on access is
		// a failure of the application itself and not of the page.
		vi.stubGlobal( 'location', undefined );
		vi.spyOn( URL, 'canParse' ).mockImplementation( () => {
			throw new RangeError( 'broken' );
		} );

		expect( () => start( valid ) ).toThrow( RangeError );
	} );
} );
