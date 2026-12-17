import { describe, expect, test } from 'vitest';
import { readFileSync } from 'node:fs';
import { CoreClient } from '@jooservices/core-client';
import { executeWith, methodNameOf } from '../execute.ts';

describe( 'running a capability by its key', () => {
	test.each( [
		[ 'settings.get@v1', 'settingsGetV1' ],
		[ 'capability.effective@v1', 'capabilityEffectiveV1' ],
		[ 'audit.list@v1', 'auditListV1' ],
	] )( 'names the method of %s %s', ( key, method ) => {
		expect( methodNameOf( key ) ).toBe( method );
	} );

	test( 'every registered capability has the method its key names', () => {
		const fixture = JSON.parse(
			readFileSync(
				new URL( './fixtures/validation-parity.json', import.meta.url ),
				'utf8'
			)
		) as Record< string, unknown >;
		const missing = Object.keys( fixture ).filter(
			( key ) =>
				typeof (
					CoreClient.prototype as unknown as Record< string, unknown >
				 )[ methodNameOf( key ) ] !== 'function'
		);

		expect( Object.keys( fixture ).length ).toBeGreaterThanOrEqual( 34 );
		expect( missing ).toEqual( [] );
	} );

	test( 'calls the method of the client with the input and the request, as itself', async () => {
		const seen: unknown[] = [];
		const client = {
			settingsGetV1( this: unknown, ...args: unknown[] ) {
				seen.push( this, ...args );

				return Promise.resolve( 'answer' );
			},
		} as unknown as CoreClient;
		const request = { ifMatch: '"a"' };

		await expect(
			executeWith( client )( 'settings.get@v1', { key: 'k' }, request )
		).resolves.toBe( 'answer' );
		expect( seen ).toEqual( [ client, { key: 'k' }, request ] );
	} );

	test( 'a key the client has no method for is refused and nothing is called', async () => {
		await expect(
			executeWith( {} as CoreClient )( 'no.such@v1', {}, {} )
		).rejects.toThrow( 'This client has no capability no.such@v1.' );
	} );
} );
