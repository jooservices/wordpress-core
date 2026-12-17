import { createRoot } from '@wordpress/element';
import { register } from '@wordpress/data';
import { CoreClient, CoreTransport } from '@jooservices/core-client';
import { App } from './components/App.tsx';
import { ProblemNotice } from './components/ProblemNotice.tsx';
import { ConfigError, readConfig } from './config.ts';
import { executeWith } from './execute.ts';
import { createAdminStore } from './store.ts';

/** The element the PHP side leaves for the application. */
export const MOUNT = 'joos-core-admin';

/**
 * Starts the application on the page the PHP side prepared.
 *
 * The only way it reaches Core is the generated client, with the nonce of the session
 * the person is logged in with. A page that was assembled without its configuration shows
 * that, and does not start a client that would send requests to nowhere.
 *
 * @param given whatever the page left for the application, which is not trusted
 */
export function start( given: unknown ): void {
	const mount = document.getElementById( MOUNT );

	if ( mount === null ) {
		return;
	}

	const root = createRoot( mount );

	try {
		const config = readConfig( given );
		const client = new CoreClient(
			new CoreTransport( {
				baseUrl: new URL( config.restUrl ).origin,
				restUrl: config.restUrl,
				credentials: { kind: 'cookie', nonce: config.nonce },
			} )
		);

		register(
			createAdminStore(
				Object.assign( client, { execute: executeWith( client ) } )
			)
		);
		root.render( <App /> );
	} catch ( failure ) {
		if ( ! ( failure instanceof ConfigError ) ) {
			throw failure;
		}

		root.render(
			<ProblemNotice
				problem={ {
					title: 'The admin application could not start',
					detail: failure.message,
					code: 'configuration',
					status: null,
					requestId: null,
					fields: [],
				} }
			/>
		);
	}
}
