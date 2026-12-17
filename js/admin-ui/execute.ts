/**
 * Runs any registered capability through the generated client.
 *
 * The client has one method per capability and nothing that takes a key, because the
 * path, the method and whether the input travels in the query are decisions the generator
 * took once from the contract. The method of a key is read from the exact map the
 * generator writes beside the client, never rebuilt from the key: a method name folds the
 * key's punctuation away, so a module's `settings_get@v1` would otherwise run Core's
 * `settings.get@v1`. A key the map does not list is refused, and nothing is sent.
 */

import {
	CAPABILITY_METHODS,
	type CoreClient,
	type CoreRequest,
} from '@jooservices/core-client';

/** Runs the capability a key names with an input, and answers what it answered. */
export type Execute = (
	key: string,
	input: unknown,
	request: CoreRequest
) => Promise< unknown >;

/**
 * Builds the function that runs a capability by its key on a client.
 *
 * @param client the generated client
 */
export function executeWith( client: CoreClient ): Execute {
	return ( key, input, request ) => {
		const method = Object.hasOwn( CAPABILITY_METHODS, key )
			? CAPABILITY_METHODS[ key as keyof typeof CAPABILITY_METHODS ]
			: null;

		if ( method === null ) {
			return Promise.reject(
				new Error( `This client has no capability ${ key }.` )
			);
		}

		return client[ method ]( input as never, request );
	};
}
