/**
 * The line between a form and the server: a payload goes through it, and only one the
 * validator accepts is sent.
 *
 * A refusal here is the server's own refusal, reached without the round trip, at the same
 * pointers. When the validator could not be built there is no verdict to give, and the
 * payload goes through: refusing what the server would accept is worse than sending what
 * it will refuse, because the server's answer is the one that counts.
 */

import type { Judge, Violation } from './validator.ts';

/** Whether a payload may be sent, and when it may not, where it is refused. */
export type Verdict =
	| { readonly acceptable: true }
	| { readonly acceptable: false; readonly violations: readonly Violation[] };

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
	const violations = judge === null ? [] : judge( payload );

	return violations.length === 0
		? { acceptable: true }
		: { acceptable: false, violations };
}

/**
 * Sends a payload only when the validator accepts it.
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

	if ( ! verdict.acceptable ) {
		return { sent: false, violations: verdict.violations };
	}

	return { sent: true, answer: await send() };
}
