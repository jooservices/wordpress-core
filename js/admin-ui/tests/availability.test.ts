import { describe, expect, test } from 'vitest';
import {
	availability,
	policyOf,
	unavailable,
	CAPABILITY_POLICIES,
} from '../availability.ts';

const holds =
	( ...policies: string[] ) =>
	( policy: string ) =>
		policies.includes( policy );

describe( 'the right a capability asks for', () => {
	test( 'is the policy its contract declares, by its versioned key', () => {
		expect( policyOf( 'status.get@v1' ) ).toBe( 'manage_options' );
		expect( policyOf( 'module.list@v1' ) ).toBe( 'activate_plugins' );
		expect( policyOf( 'token.list@v1' ) ).toBe( 'read' );
	} );

	test( 'is never guessed for a capability the application does not know', () => {
		expect( () => policyOf( 'nothing.here@v1' as never ) ).toThrow(
			/does not know/
		);
	} );
} );

describe( 'whether a caller may run a capability', () => {
	test( 'is yes when the caller holds the policy the capability asks for', () => {
		expect(
			availability( 'status.get@v1', holds( 'manage_options' ), null )
		).toEqual( { available: true } );
	} );

	test( 'is no, with the reason the server would give, when the caller lacks it', () => {
		const result = availability( 'status.get@v1', holds( 'read' ), null );

		expect( result ).toEqual( {
			available: false,
			reason: 'joos.forbidden',
			detail: 'Your account does not hold the right this needs: manage_options.',
		} );
	} );

	test( 'is no, as out of scope, when a scoped token was not issued for the capability', () => {
		// The account behind the token holds the right, which is exactly why this case
		// needs its own reason: the refusal is the token's, not the account's.
		const result = availability(
			'status.get@v1',
			holds( 'manage_options', 'read' ),
			[ 'token.list@v1' ]
		);

		expect( result ).toEqual( {
			available: false,
			reason: 'joos.token.out_of_scope',
			detail: 'The token in use was not issued for this capability.',
		} );
	} );

	test( 'is yes when a scoped token names the capability and the account holds the right', () => {
		expect(
			availability( 'status.get@v1', holds( 'manage_options' ), [
				'status.get@v1',
			] )
		).toEqual( { available: true } );
	} );

	test( 'is still no when a scoped token names the capability but the account lacks the right', () => {
		// A token narrows access and can never widen it.
		const result = availability( 'status.get@v1', holds( 'read' ), [
			'status.get@v1',
		] );

		expect( result ).toMatchObject( {
			available: false,
			reason: 'joos.forbidden',
		} );
	} );
} );

describe( 'the capabilities listed as unavailable', () => {
	test( 'are none for a caller who holds every right', () => {
		const everything = () => true;

		expect( unavailable( everything, null ) ).toEqual( [] );
	} );

	test( 'are each capability the caller cannot run, with its reason, in key order', () => {
		const list = unavailable( holds( 'read' ), null );

		expect( list.map( ( one ) => one.key ) ).toEqual(
			Object.keys( CAPABILITY_POLICIES )
				.filter(
					( key ) => CAPABILITY_POLICIES[ key as never ] !== 'read'
				)
				.sort()
		);
		expect( new Set( list.map( ( one ) => one.reason ) ) ).toEqual(
			new Set( [ 'joos.forbidden' ] )
		);
	} );

	test( 'are every capability outside the scope of a token, whatever the account holds', () => {
		const list = unavailable( () => true, [ 'token.list@v1' ] );

		expect( list.map( ( one ) => one.key ) ).not.toContain(
			'token.list@v1'
		);
		expect( list.length ).toBe(
			Object.keys( CAPABILITY_POLICIES ).length - 1
		);
		expect( new Set( list.map( ( one ) => one.reason ) ) ).toEqual(
			new Set( [ 'joos.token.out_of_scope' ] )
		);
	} );
} );
