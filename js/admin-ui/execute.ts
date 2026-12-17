/**
 * Runs any registered capability through the generated client.
 *
 * The client has one method per capability and nothing that takes a key, because the
 * path, the method and whether the input travels in the query are decisions the generator
 * took once from the contract. Calling the method by its name keeps those decisions in one
 * place: the Runner never works out a route of its own, so it cannot name one that Core
 * does not register.
 */

import type { CoreClient, CoreRequest } from '@jooservices/core-client';

/** Runs the capability a key names with an input, and answers what it answered. */
export type Execute = (
	key: string,
	input: unknown,
	request: CoreRequest
) => Promise< unknown >;

/**
 * The name the generator gives the method of a capability: `settings.get@v1` is
 * `settingsGetV1`.
 *
 * @param key a capability key
 */
export function methodNameOf( key: string ): string {
	const [ first = '', ...rest ] = key.split( /[.@_-]/ );

	return (
		first +
		rest
			.map( ( word ) => word.charAt( 0 ).toUpperCase() + word.slice( 1 ) )
			.join( '' )
	);
}

/**
 * Builds the function that runs a capability by its key on a client. A key the client has
 * no method for is a refusal to run, not a request to somewhere else.
 *
 * @param client the generated client
 */
export function executeWith( client: CoreClient ): Execute {
	return ( key, input, request ) => {
		const method = ( client as unknown as Record< string, unknown > )[
			methodNameOf( key )
		];

		if ( typeof method !== 'function' ) {
			return Promise.reject(
				new Error( `This client has no capability ${ key }.` )
			);
		}

		return method.call( client, input, request ) as Promise< unknown >;
	};
}
