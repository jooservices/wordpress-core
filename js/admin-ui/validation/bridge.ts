/**
 * The line between a form and the server: a payload goes through it, and one the
 * validator refuses is not sent.
 *
 * A refusal here is the server's own refusal, reached without the round trip, at the same
 * pointers. When the validator could not be built there is no verdict to give, and the
 * payload goes through: refusing what the server would accept is worse than sending what
 * it will refuse, because the server's answer is the one that counts.
 */

import type { Judge, Violation } from './validator.ts';

/**
 * What the validator says of a payload: that the server would accept it, that it would
 * refuse it and where, or nothing at all because no validator could be built. The last is
 * not the first: a payload nobody checked is not one the server was found to accept.
 */
export type Verdict =
	| { readonly kind: 'accepted' }
	| { readonly kind: 'refused'; readonly violations: readonly Violation[] }
	| { readonly kind: 'unchecked' };

/** What came of asking to send: the answer, or the places the payload was refused. */
export type Sent< T > =
	| { readonly sent: true; readonly answer: T }
	| { readonly sent: false; readonly violations: readonly Violation[] };

/**
 * Judges a payload.
 *
 * @param judge   the compiled schema of the capability, or null when none could be built
 * @param payload what the form holds
 */
export function verdictOf( judge: Judge | null, payload: unknown ): Verdict {
	if ( judge === null ) {
		return { kind: 'unchecked' };
	}

	const violations = judge( payload );

	return violations.length === 0
		? { kind: 'accepted' }
		: { kind: 'refused', violations };
}

/**
 * Sends a payload unless the validator refuses it.
 *
 * @param judge   the compiled schema of the capability, or null when none could be built
 * @param payload what the form holds
 * @param send    the call that carries the payload to the server
 */
export async function sendIfAcceptable< T >(
	judge: Judge | null,
	payload: unknown,
	send: () => Promise< T >
): Promise< Sent< T > > {
	const verdict = verdictOf( judge, payload );

	if ( verdict.kind === 'refused' ) {
		return { sent: false, violations: verdict.violations };
	}

	return { sent: true, answer: await send() };
}
