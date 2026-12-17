/**
 * Judges a payload against a capability's input schema in the browser, the way the
 * server judges it, so a form refuses what the server would refuse and nothing else.
 *
 * The schema is the one `capability.list` serves, which is the one the server validates
 * with, and the draft is 2020-12 on both sides. What is compared with the server is the
 * pointer a violation is reported at: it is the field a person has to fix, and it must
 * mean the same thing on both sides. `tests/validation-parity.test.ts` proves that for
 * every registered capability against what the production validation stage answered.
 */

import Ajv2020, { type ErrorObject } from 'ajv/dist/2020.js';
import type { Schema } from '../form/schema.ts';
import { reportedLikeTheServer } from './staging.ts';

/** One refused place in a payload: an RFC 6901 pointer, and what is wrong there. */
export interface Violation {
	readonly pointer: string;
	readonly message: string;
}

/** What a compiled schema answers for a payload: nothing when it is acceptable. */
export type Judge = ( payload: unknown ) => readonly Violation[];

/**
 * The members the paging layer reads and no input schema declares, so the server never
 * judges them and the browser must not either.
 */
const PAGING_MEMBERS: readonly string[] = [ 'cursor', 'pageSize' ];

/**
 * An RFC 6901 token: the two characters the pointer syntax reserves are escaped.
 *
 * @param name a property name
 */
function token( name: string ): string {
	return name.replaceAll( '~', '~0' ).replaceAll( '/', '~1' );
}

/**
 * A value as the server sees it after decoding the request body. PHP reads a JSON object
 * as an array, and an array whose keys are 0, 1, 2 and so on is a list, so the schema
 * library judges such an object as a list. The empty object is the first case of that, and
 * an object whose keys are "0" to "n-1" is the rest. The browser takes the same view, so
 * it refuses and accepts what the server does, including that such an object satisfies a
 * list and not an object. A script object enumerates integer keys in ascending order
 * whatever order they were written in, so `{"1":…,"0":…}`, which PHP keeps as an object, is
 * read as a list here: the one case the browser cannot tell apart.
 *
 * @param value a decoded JSON value
 */
function asDecoded( value: unknown ): unknown {
	if ( Array.isArray( value ) ) {
		return value.map( asDecoded );
	}

	if ( value === null || typeof value !== 'object' ) {
		return value;
	}

	const entries = Object.entries( value );

	return entries.every(
		( [ name ], position ) => name === String( position )
	)
		? entries.map( ( [ , member ] ) => asDecoded( member ) )
		: Object.fromEntries(
				entries.map( ( [ name, member ] ) => [
					name,
					asDecoded( member ),
				] )
			);
}

/**
 * The input as the server judges it. The paging members are left out of a paginated
 * capability's input, because the paging layer reads them and no input schema declares
 * them, and an empty request is the empty object: every input schema describes an object,
 * and an empty list at the root is what a request that carried nothing decodes to.
 *
 * @param payload   what the form holds
 * @param paginated whether the capability is paged
 */
function asJudged( payload: unknown, paginated: boolean ): unknown {
	const input =
		paginated &&
		payload !== null &&
		typeof payload === 'object' &&
		! Array.isArray( payload )
			? Object.fromEntries(
					Object.entries( payload ).filter(
						( [ name ] ) => ! PAGING_MEMBERS.includes( name )
					)
				)
			: payload;
	const decoded = asDecoded( input );

	return Array.isArray( decoded ) && decoded.length === 0 ? {} : decoded;
}

/**
 * Where the server reports a violation. A property the schema does not allow is reported
 * at the property, and every other keyword at the value it judged.
 *
 * @param error one error of the validator
 */
function pointerOf( error: ErrorObject ): string {
	if ( error.keyword === 'additionalProperties' ) {
		return `${ error.instancePath }/${ token(
			String( error.params.additionalProperty )
		) }`;
	}

	return error.instancePath;
}

/**
 * The errors that name a place. A keyword that only gathers the failures of its branches
 * says nothing the branches did not, and the server reports the branches' own places.
 */
const GATHERING: readonly string[] = [ 'anyOf', 'oneOf' ];

/**
 * Compiles a capability's input schema, or answers null when this page cannot: the
 * validator builds its checks as code, which a page that forbids that cannot run, and a
 * schema it does not understand is not a reason to refuse a caller. A null means the
 * browser does not judge and the server does, which is always safe.
 *
 * @param schema    the input schema the capability registered
 * @param paginated whether the capability is paged
 */
export function compileJudge(
	schema: Schema,
	paginated: boolean
): Judge | null {
	let check;

	try {
		check = new Ajv2020( {
			allErrors: true,
			strictSchema: true,
			strictTuples: true,
			// The server's library judges a union of types and a required member the
			// schema does not declare without comment, so refusing to compile them would
			// leave those capabilities to the server alone.
			strictTypes: false,
			strictRequired: false,
			allowUnionTypes: true,
		} ).compile( schema );
	} catch {
		return null;
	}

	return ( payload ) => {
		if ( check( asJudged( payload, paginated ) ) ) {
			return [];
		}

		const seen = new Set< string >();
		const violations: Violation[] = [];

		for ( const error of reportedLikeTheServer(
			check.errors as ErrorObject[]
		) ) {
			const pointer = pointerOf( error );

			if (
				! GATHERING.includes( error.keyword ) &&
				! seen.has( pointer )
			) {
				seen.add( pointer );
				violations.push( {
					pointer,
					message: String( error.message ),
				} );
			}
		}

		return violations;
	};
}
