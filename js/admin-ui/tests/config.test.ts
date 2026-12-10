/**
 * What the page hands the application, read once and refused when it is wrong.
 *
 * The PHP side prints this object, so a page that was built without it, or with a value
 * of the wrong kind, is a fault of the page and not something the application should
 * try to work around with a default: a default REST root would send a request to a site
 * that never said it was there.
 */

import { test } from 'vitest';
import assert from 'node:assert/strict';
import { ConfigError, readConfig } from '../config.ts';

const valid = { restUrl: 'https://example.test/wp-json/', nonce: 'abc123' };

test( 'a page that handed over a REST root and a nonce is read as it was given', () => {
	assert.deepEqual( readConfig( valid ), valid );
} );

test( 'anything else the page carried is not part of the configuration', () => {
	assert.deepEqual( readConfig( { ...valid, stray: 'x' } ), valid );
} );

test( 'a page that handed over nothing is refused by name, not defaulted', () => {
	for ( const given of [ undefined, null, 'text', 7, [] ] ) {
		assert.throws( () => readConfig( given ), ConfigError );
	}
} );

test( 'a member that is missing or empty is named in the refusal', () => {
	for ( const member of [ 'restUrl', 'nonce' ] as const ) {
		for ( const value of [ undefined, '', 7, null ] ) {
			const given = { ...valid, [ member ]: value };

			assert.throws(
				() => readConfig( given ),
				( error: unknown ) =>
					error instanceof ConfigError &&
					error.message.includes( member ),
				`${ member } = ${ String( value ) }`
			);
		}
	}
} );

test( 'a REST root that is not an absolute URL is refused', () => {
	assert.throws(
		() => readConfig( { ...valid, restUrl: '/wp-json/' } ),
		ConfigError
	);
} );
