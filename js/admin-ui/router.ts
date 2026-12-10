/**
 * Which screen an address asks for, and which screens a caller is offered.
 *
 * The page itself is refused to anyone who may not read the installation, so what is
 * decided here is the finer question. A screen names the policy its data needs, which is
 * the WordPress capability the contract of the operation behind it requires. A caller who
 * lacks it neither sees the link nor reaches the screen by typing its address, because a
 * control the caller cannot use would be a request that is refused.
 */

/** One place in the application. */
export interface Screen {
	/** The path segment that addresses it. */
	readonly id: string;
	readonly title: string;
	/** The policy a caller must hold to see it, or null when every caller who got here may. */
	readonly requires: string | null;
}

/** Whether the caller holds a policy, as the site reported it. */
export type MayUse = ( policy: string ) => boolean;

/**
 * The screens this caller is offered, in the order they were declared.
 * @param screens
 * @param mayUse
 */
export function visibleScreens(
	screens: readonly Screen[],
	mayUse: MayUse
): readonly Screen[] {
	return screens.filter(
		( screen ) => screen.requires === null || mayUse( screen.requires )
	);
}

/**
 * The screen an address asks for. An address that names nothing, or names a screen the
 * caller may not use, opens the first screen the caller may: the application never
 * opens empty and never says which screens exist.
 *
 * @param address the hash of the page, with or without the leading hash and slash
 * @param screens every screen, the first of which needs nothing
 * @param mayUse
 */
export function resolveScreen(
	address: string,
	screens: readonly Screen[],
	mayUse: MayUse
): Screen {
	const offered = visibleScreens( screens, mayUse );
	const wanted = address.replace( /^#?\/?/, '' );
	const first = offered[ 0 ];

	if ( first === undefined ) {
		throw new Error( 'The application has no screen that needs nothing.' );
	}

	return offered.find( ( screen ) => screen.id === wanted ) ?? first;
}
