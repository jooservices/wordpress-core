// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { CoreError } from '@jooservices/core-client';
import { ModulesScreen } from '../components/ModulesScreen.tsx';
import { type Drawn } from './render.tsx';
import { api, drawWithStore, forbidden } from './support.tsx';

const modules = [
	{
		module: 'orders',
		state: 'active',
		version: '1.2.0',
		message: null,
		updated_at: '2026-12-10 09:00:00',
	},
	{
		module: 'billing',
		state: 'failed',
		version: '2.0.1',
		message: 'Its manifest names a Core range this site is outside of.',
		updated_at: '2026-12-10 09:05:00',
	},
];

describe( 'the modules screen', () => {
	let drawn: Drawn | null = null;

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	test( 'lists every module with its version and state', async () => {
		drawn = await drawWithStore(
			api( {
				moduleListV1: async () => ( { items: modules, next: null } ),
			} ),
			<ModulesScreen />
		);

		const rows = [ ...drawn.container.querySelectorAll( 'tbody tr' ) ].map(
			( row ) =>
				[ ...row.querySelectorAll( 'td' ) ].map(
					( cell ) => cell.textContent
				)
		);
		expect( rows.map( ( row ) => row.slice( 0, 3 ) ) ).toEqual( [
			[ 'orders', '1.2.0', 'active' ],
			[ 'billing', '2.0.1', 'failed' ],
		] );
	} );

	test( 'shows the reason a failed module recorded, and none for a module that did not fail', async () => {
		drawn = await drawWithStore(
			api( {
				moduleListV1: async () => ( { items: modules, next: null } ),
			} ),
			<ModulesScreen />
		);

		const rows = [ ...drawn.container.querySelectorAll( 'tbody tr' ) ];
		expect( rows[ 1 ]?.textContent ).toContain(
			'Its manifest names a Core range this site is outside of.'
		);
		expect(
			rows[ 1 ]?.classList.contains( 'joos-core-module--failed' )
		).toBe( true );
		expect(
			rows[ 0 ]?.classList.contains( 'joos-core-module--failed' )
		).toBe( false );
		expect( rows[ 0 ]?.querySelectorAll( 'td' )[ 3 ]?.textContent ).toBe(
			''
		);
	} );

	test( 'says so when no module is installed instead of drawing an empty table', async () => {
		drawn = await drawWithStore( api(), <ModulesScreen /> );

		expect( drawn.container.textContent ).toContain(
			'No module is installed.'
		);
		expect( drawn.container.querySelector( 'table' ) ).toBeNull();
	} );

	test( 'renders the problem document of a refused read rather than an empty screen', async () => {
		drawn = await drawWithStore(
			api( {
				moduleListV1: async () => {
					throw new CoreError( forbidden, 403, 'req-5' );
				},
			} ),
			<ModulesScreen />
		);

		const text = drawn.container.textContent ?? '';
		expect( text ).toContain( 'joos.forbidden' );
		expect( text ).toContain( 'The caller may not run this capability.' );
		expect( drawn.container.querySelector( 'table' ) ).toBeNull();
	} );
} );
