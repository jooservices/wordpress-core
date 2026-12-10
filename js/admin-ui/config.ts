/**
 * What the PHP side prints for the page: where the REST API is and the nonce of the
 * session that is asking.
 *
 * It is read once, here, and refused when it is wrong. A default would hide a page that
 * was assembled without its configuration, and the next thing the application did would
 * be a request to a site that never said it was there.
 */

/** What the application needs from the page, and nothing else. */
export interface AdminConfig {
	/** The REST root exactly as WordPress reports it, the address a REST client is given */
	readonly restUrl: string;
	/** The nonce of the logged-in session, which WordPress asks for with the cookie. */
	readonly nonce: string;
}

/** The page was assembled without what the application needs to start. */
export class ConfigError extends Error {
	constructor( message: string ) {
		super( message );
		this.name = 'ConfigError';
	}
}

/**
 * The configuration of a page, or a refusal that names the member that is wrong.
 *
 * @param given whatever the page left in its global, which is not trusted to be anything
 */
export function readConfig( given: unknown ): AdminConfig {
	if (
		given === null ||
		typeof given !== 'object' ||
		Array.isArray( given )
	) {
		throw new ConfigError(
			'The page did not hand the admin application its configuration.'
		);
	}

	const members = given as Record< string, unknown >;
	const restUrl = text( members, 'restUrl' );
	const nonce = text( members, 'nonce' );

	if ( ! URL.canParse( restUrl ) ) {
		throw new ConfigError(
			'The configuration member restUrl is not an absolute URL.'
		);
	}

	return { restUrl, nonce };
}

function text( members: Record< string, unknown >, name: string ): string {
	const value = members[ name ];

	if ( typeof value !== 'string' || value === '' ) {
		throw new ConfigError(
			`The configuration member ${ name } is missing or empty.`
		);
	}

	return value;
}
