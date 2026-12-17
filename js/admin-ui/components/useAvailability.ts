import { useSelect } from '@wordpress/data';
import {
	availability,
	availabilityFor,
	unavailable,
	type Availability,
	type CapabilityKey,
	type UnavailableCapability,
} from '../availability.ts';
import { STORE_NAME } from '../store.ts';

/** What a component asks about the caller's rights. */
export interface Rights {
	/** Whether, and if not why, the caller may run a capability. */
	readonly can: ( key: CapabilityKey ) => Availability;
	/** The same for any capability whose contract declares its policy. */
	readonly canRun: ( key: string, policy: string ) => Availability;
	/** Every capability the application uses that the caller may not run. */
	readonly unavailable: readonly UnavailableCapability[];
}

/**
 * The caller's rights, read from the store and decided the way the server decides them.
 *
 * The application authenticates with the session cookie, which carries no scope, so the
 * scope is none here. The model takes one for a caller who is a scoped token, and what it
 * says for that case is the server's: out of scope, whatever the account may do.
 */
export function useAvailability(): Rights {
	const mayUse = useSelect( ( select ) => {
		const store = select( STORE_NAME ) as unknown as {
			getEffective: () => unknown;
			mayUse: ( policy: string ) => boolean;
		};

		// Read first, so the answer is there when the rights are asked about.
		store.getEffective();

		return ( policy: string ) => store.mayUse( policy );
	}, [] );

	return {
		can: ( key ) => availability( key, mayUse, null ),
		canRun: ( key, policy ) => availabilityFor( key, policy, mayUse, null ),
		unavailable: unavailable( mayUse, null ),
	};
}
