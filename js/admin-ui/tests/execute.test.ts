import { describe, expect, test } from 'vitest';
import { readFileSync } from 'node:fs';
import { CAPABILITY_METHODS, type CoreClient } from '@jooservices/core-client';
import { executeWith } from '../execute.ts';

describe( 'running a capability by its key', () => {
	test( 'every registered capability has an entry in the map, and its method exists', () => {
		const fixture = JSON.parse(
			readFileSync(
				new URL( './fixtures/validation-parity.json', import.meta.url ),
				'utf8'
			)
		) as Record< string, unknown >;

		expect( Object.keys( fixture ).sort() ).toEqual(
			Object.keys( CAPABILITY_METHODS ).sort()
		);
	} );

	test( 'calls the method of the exact key with the input and the request, as the client', async () => {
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

	test( 'a key that differs from a capability only in its punctuation is refused, not run as that capability', async () => {
		let calls = 0;
		const client = {
			settingsGetV1() {
				calls += 1;

				return Promise.resolve( 'wrong' );
			},
		} as unknown as CoreClient;

		for ( const key of [
			'settings_get@v1',
			'settings-get@v1',
			'Settings.get@v1',
			'toString',
			'__proto__',
		] ) {
			await expect(
				executeWith( client )( key, {}, {} )
			).rejects.toThrow( `This client has no capability ${ key }.` );
		}

		expect( calls ).toBe( 0 );
	} );
} );
