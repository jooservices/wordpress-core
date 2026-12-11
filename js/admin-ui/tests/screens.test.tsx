// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { SCREENS } from '../screens.tsx';
import { type Drawn } from './render.tsx';
import { api, drawWithStore } from './support.tsx';

describe( 'the screens the application ships', () => {
	let drawn: Drawn | null = null;

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	test( 'are the overview every caller lands on, then status, modules, audit, tokens and the runner', () => {
		expect( SCREENS.map( ( screen ) => screen.id ) ).toEqual( [
			'overview',
			'status',
			'modules',
			'audit',
			'tokens',
			'runner',
		] );
		// The first needs nothing, because it is where a caller with no other right lands.
		expect( SCREENS[ 0 ]?.requires ).toBeNull();
	} );

	test( 'each ask for the right of the API they read and none for one that reads nothing', () => {
		expect(
			SCREENS.map( ( screen ) => [
				screen.id,
				screen.requires,
				screen.reads,
			] )
		).toEqual( [
			[ 'overview', null, null ],
			[ 'status', 'manage_options', 'status.get@v1' ],
			[ 'modules', 'activate_plugins', 'module.list@v1' ],
			[ 'audit', 'manage_options', 'audit.list@v1' ],
			[ 'tokens', 'read', 'token.list@v1' ],
			[ 'runner', 'manage_options', 'capability.list@v1' ],
		] );
	} );

	test.each( [
		[ 'overview', 'JOOservices Core is running' ],
		[ 'status', 'The schema is up to date.' ],
		[ 'modules', 'No module is installed.' ],
		[ 'audit', 'No row matches.' ],
		[ 'tokens', 'No token has been issued.' ],
		[ 'runner', 'Capability' ],
	] )( 'the %s screen draws what it is for', async ( id, text ) => {
		const screen = SCREENS.find( ( one ) => one.id === id );

		drawn = await drawWithStore( api(), <>{ screen?.render() }</> );

		expect( drawn.container.textContent ).toContain( text );
	} );
} );
