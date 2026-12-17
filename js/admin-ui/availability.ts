import { __, sprintf } from '@wordpress/i18n';

/**
 * Whether the caller may run a capability, decided the way the server decides it, and why
 * not when they may not.
 *
 * Each capability the application uses is listed with the policy its contract declares,
 * and a test of the PHP side compares the list with the contracts, so the application and
 * the API cannot disagree about who may do what. A control the caller cannot use would be a
 * request the server refuses, so it is not drawn, and the capability it belongs to is
 * listed as unavailable with the reason the server would have given.
 */

/** The policy each capability the application uses asks for, by its versioned key. */
export const CAPABILITY_POLICIES = {
	'audit.list@v1': 'manage_options',
	'capability.effective@v1': 'read',
	'capability.list@v1': 'manage_options',
	'module.list@v1': 'activate_plugins',
	'status.get@v1': 'manage_options',
	'token.issue@v1': 'manage_options',
	'token.list@v1': 'read',
	'token.revoke@v1': 'manage_options',
} as const;

/** The versioned key of a capability the application uses. */
export type CapabilityKey = keyof typeof CAPABILITY_POLICIES;

/** Whether the caller holds a policy, as the site reported it. */
export type MayUse = ( policy: string ) => boolean;

/** Why a capability cannot be run: the code the server answers with, and a sentence for a person. */
export interface Unavailable {
	readonly available: false;
	readonly reason: 'joos.forbidden' | 'joos.token.out_of_scope';
	readonly detail: string;
}

/** Whether a capability can be run. */
export type Availability = { readonly available: true } | Unavailable;

/**
 * The policy a capability asks for.
 *
 * @param key the versioned key of a capability the application uses
 */
export function policyOf( key: CapabilityKey ): string {
	const policy = CAPABILITY_POLICIES[ key ] as string | undefined;

	if ( policy === undefined ) {
		throw new Error(
			`The application does not know the capability ${ key }.`
		);
	}

	return policy;
}

/**
 * Whether a capability can be run by this caller.
 *
 * A token is asked about first, as the server asks: a token holds only the capabilities it
 * was issued for, and one outside that scope is refused as out of scope whatever the
 * account behind it may do. The account is asked second, because a token narrows access
 * and can never widen it.
 *
 * @param key    the capability
 * @param mayUse whether the account holds a policy
 * @param scope  the capabilities a token was issued for, or null when the caller is not a token
 */
export function availability(
	key: CapabilityKey,
	mayUse: MayUse,
	scope: readonly string[] | null
): Availability {
	return availabilityFor( key, policyOf( key ), mayUse, scope );
}

/**
 * Whether the caller can run a capability whose policy is known, as a capability the Runner
 * lists is: its contract says what it asks for, so no list in this file is needed.
 *
 * @param key    the capability
 * @param policy the policy its contract declares
 * @param mayUse whether the account holds a policy
 * @param scope  the capabilities a token was issued for, or null when the caller is not a token
 */
export function availabilityFor(
	key: string,
	policy: string,
	mayUse: MayUse,
	scope: readonly string[] | null
): Availability {
	if ( scope !== null && ! scope.includes( key ) ) {
		return {
			available: false,
			reason: 'joos.token.out_of_scope',
			detail: __(
				'The token in use was not issued for this capability.',
				'joos'
			),
		};
	}

	return mayUse( policy )
		? { available: true }
		: {
				available: false,
				reason: 'joos.forbidden',
				detail: sprintf(
					/* translators: %s: the WordPress capability the operation requires. */
					__(
						'Your account does not hold the right this needs: %s.',
						'joos'
					),
					policy
				),
			};
}

/** One capability the caller cannot run, with why. */
export interface UnavailableCapability extends Unavailable {
	readonly key: CapabilityKey;
}

/**
 * Every capability the application uses that this caller cannot run, in key order.
 *
 * @param mayUse whether the account holds a policy
 * @param scope  the capabilities a token was issued for, or null when the caller is not a token
 */
export function unavailable(
	mayUse: MayUse,
	scope: readonly string[] | null
): readonly UnavailableCapability[] {
	return ( Object.keys( CAPABILITY_POLICIES ) as CapabilityKey[] )
		.sort()
		.flatMap( ( key ) => {
			const result = availability( key, mayUse, scope );

			return result.available ? [] : [ { key, ...result } ];
		} );
}
