// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { CoreError } from '@jooservices/core-client';
import { StatusScreen } from '../components/StatusScreen.tsx';
import { type Drawn } from './render.tsx';
import { api, drawWithStore, forbidden, healthy } from './support.tsx';

describe( 'the status screen', () => {
	let drawn: Drawn | null = null;

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	const text = () => drawn?.container.textContent ?? '';

	test( 'shows the Core, PHP and WordPress versions against their floors', async () => {
		drawn = await drawWithStore( api(), <StatusScreen /> );

		const rows = [
			...drawn.container.querySelectorAll(
				'.joos-core-versions tbody tr'
			),
		].map( ( row ) =>
			[ ...row.querySelectorAll( 'th, td' ) ].map(
				( cell ) => cell.textContent
			)
		);
		expect( rows ).toEqual( [
			[ 'JOOservices Core', '0.1.0', '', '' ],
			[ 'PHP', '8.3.12', '8.3.0', 'Supported' ],
			[ 'WordPress', '7.1.5', '6.9.0', 'Supported' ],
		] );
	} );

	test( 'says plainly when a runtime is below its floor, and says something else when its version could not be read', async () => {
		drawn = await drawWithStore(
			api( {
				statusGetV1: async () => ( {
					...healthy,
					php: {
						version: '8.2.0',
						minimum: '8.3.0',
						supported: false,
					},
					wordpress: {
						version: null,
						minimum: '6.9.0',
						supported: false,
					},
				} ),
			} ),
			<StatusScreen />
		);

		const rows = [
			...drawn.container.querySelectorAll(
				'.joos-core-versions tbody tr'
			),
		].map( ( row ) =>
			[ ...row.querySelectorAll( 'th, td' ) ].map(
				( cell ) => cell.textContent
			)
		);
		// A version below the floor is a finding. A version nobody could read is not the
		// same finding: saying it is below the minimum would claim what was not measured.
		expect( rows[ 1 ] ).toEqual( [
			'PHP',
			'8.2.0',
			'8.3.0',
			'Below the minimum',
		] );
		expect( rows[ 2 ] ).toEqual( [
			'WordPress',
			'Unknown',
			'6.9.0',
			'Could not be checked',
		] );
	} );

	test( 'says the schema is up to date when nothing is pending', async () => {
		drawn = await drawWithStore( api(), <StatusScreen /> );

		expect( text() ).toContain( 'The schema is up to date.' );
		expect(
			drawn.container.querySelector( '.joos-core-pending' )
		).toBeNull();
	} );

	test( 'names every pending migration under the owner that declared it', async () => {
		drawn = await drawWithStore(
			api( {
				statusGetV1: async () => ( {
					...healthy,
					schema: {
						up_to_date: false,
						pending: [
							{
								owner: 'core',
								ids: [ '0003-add-index', '0004-add-column' ],
							},
							{ owner: 'orders', ids: [ '0001-create-table' ] },
						],
					},
				} ),
			} ),
			<StatusScreen />
		);

		expect( text() ).not.toContain( 'The schema is up to date.' );
		const owners = [
			...drawn.container.querySelectorAll( '.joos-core-pending > li' ),
		].map( ( owner ) => owner.firstChild?.textContent );
		expect( owners ).toEqual( [ 'core', 'orders' ] );
		const ids = [
			...drawn.container.querySelectorAll( '.joos-core-pending li li' ),
		].map( ( id ) => id.textContent );
		expect( ids ).toEqual( [
			'0003-add-index',
			'0004-add-column',
			'0001-create-table',
		] );
	} );

	test( 'tells whether the container was compiled', async () => {
		drawn = await drawWithStore( api(), <StatusScreen /> );
		expect( text() ).toContain( 'The container is compiled.' );
		await drawn.unmount();

		drawn = await drawWithStore(
			api( {
				statusGetV1: async () => ( {
					...healthy,
					container: { compiled: false },
				} ),
			} ),
			<StatusScreen />
		);
		expect( text() ).toContain(
			'The container is not compiled; Core is using its runtime fallback.'
		);
	} );

	test( 'counts the modules by state', async () => {
		drawn = await drawWithStore(
			api( {
				statusGetV1: async () => ( {
					...healthy,
					modules: { total: 3, states: { active: 2, failed: 1 } },
				} ),
			} ),
			<StatusScreen />
		);

		expect( text() ).toContain( '3 modules' );
		const counts = [
			...drawn.container.querySelectorAll(
				'.joos-core-module-counts li'
			),
		].map( ( item ) => item.textContent );
		expect( counts ).toEqual( [ 'active: 2', 'failed: 1' ] );
	} );

	test( 'says no module is recorded when there is none', async () => {
		drawn = await drawWithStore( api(), <StatusScreen /> );

		expect( text() ).toContain( 'No module is recorded.' );
		expect(
			drawn.container.querySelector( '.joos-core-module-counts' )
		).toBeNull();
	} );

	test( 'renders the problem document of a refused read rather than an empty screen', async () => {
		drawn = await drawWithStore(
			api( {
				statusGetV1: async () => {
					throw new CoreError( forbidden, 403, 'req-6' );
				},
			} ),
			<StatusScreen />
		);

		expect( text() ).toContain( 'joos.forbidden' );
		expect( text() ).toContain( 'The caller may not run this capability.' );
		expect(
			drawn.container.querySelector( '.joos-core-versions' )
		).toBeNull();
	} );
} );
