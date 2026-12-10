/**
 * A refusal, written for a person from the document Core answered.
 *
 * The client throws a CoreError carrying that document. It already says what happened,
 * which field and which request, so this reads it and adds nothing of its own: a table
 * from status codes to sentences here would be a second opinion about what Core meant.
 * Only a failure that never reached Core has no document, and says so.
 */

import { CoreError } from '@jooservices/core-client';

/** One field Core refused, with the reason it gave. */
export interface FieldView {
	readonly path: string;
	readonly message: string;
}

/** What a screen shows for a failure. */
export interface ProblemView {
	readonly title: string;
	readonly detail: string;
	/** The stable code of the problem, for a person to quote and a test to match. */
	readonly code: string;
	/** The HTTP status, or null when no answer arrived at all. */
	readonly status: number | null;
	/** The id Core gave the request, which is what support asks for. */
	readonly requestId: string | null;
	readonly fields: readonly FieldView[];
}

/**
 * The view of whatever a call to Core threw.
 * @param failure
 */
export function describeProblem( failure: unknown ): ProblemView {
	if ( failure instanceof CoreError ) {
		return fromDocument( failure );
	}

	return {
		title: 'Core could not be reached',
		detail:
			failure instanceof Error
				? failure.message
				: 'An unexpected failure.',
		code: 'unreachable',
		status: null,
		requestId: null,
		fields: [],
	};
}

function fromDocument( failure: CoreError ): ProblemView {
	const document = failure.problem;
	// A gateway in front of the site answers HTML, and the parsed body then has none of
	// the members of a problem document. The status is still real, so it is reported.
	const isDocument =
		typeof document.code === 'string' && typeof document.title === 'string';

	return {
		title: isDocument ? document.title : 'Core answered with an error',
		detail: isDocument
			? document.detail
			: `The answer was not a problem document (HTTP ${ failure.status }).`,
		code: isDocument ? document.code : 'unknown',
		status: failure.status,
		requestId: failure.requestId,
		fields: ( document.errors ?? [] ).map( ( error ) => ( {
			path: error.path,
			message: error.message,
		} ) ),
	};
}
