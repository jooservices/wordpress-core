/**
 * Which of a validator's errors the server's library would also have reported.
 *
 * The server's library does not judge every keyword of a schema together. For one schema
 * it judges the keywords that name the value's type or its allowed values first, then the
 * keywords of the value's own kind (the bounds of a string, the members of an object, the
 * items of a list), and only when neither failed the keywords that combine other schemas
 * (anyOf, oneOf, allOf, not, if). The first group that fails is the only one reported, at
 * every schema and at every value that schema judges. The browser's validator reports all
 * of them, so without this a payload with a wrong member and no member that `anyOf`
 * asks for would be refused at the member and also at the object: a second place for the
 * caller to look at that the server never names.
 */

import type { ErrorObject } from 'ajv/dist/2020.js';

/** The keywords judged first: what the value may be. */
const TYPE_AND_VALUES: ReadonlySet< string > = new Set( [
	'type',
	'enum',
	'const',
	'format',
] );

/** The keywords judged last: they combine other schemas. */
const COMBINING: ReadonlySet< string > = new Set( [
	'anyOf',
	'oneOf',
	'allOf',
	'not',
	'if',
	'then',
	'else',
] );

/** Keywords followed by a name, whose schema judges the member of that name. */
const MEMBERS: ReadonlySet< string > = new Set( [
	'properties',
	'patternProperties',
] );

/** Keywords whose schema judges every item or member and is reached without a name. */
const EACH: ReadonlySet< string > = new Set( [
	'items',
	'additionalProperties',
	'contains',
] );

/** Keywords whose schema judges the same value as the schema that holds them. */
const SAME_VALUE: ReadonlySet< string > = new Set( [
	'propertyNames',
	'not',
	'if',
	'then',
	'else',
] );

/** Keywords followed by the index of one of several schemas. */
const INDEXED: ReadonlySet< string > = new Set( [
	'anyOf',
	'oneOf',
	'allOf',
	'prefixItems',
] );

/**
 * How early the server judges a keyword: 0 first, 2 last.
 * @param keyword
 */
function stageOf( keyword: string ): number {
	if ( TYPE_AND_VALUES.has( keyword ) ) {
		return 0;
	}

	return COMBINING.has( keyword ) ? 2 : 1;
}

/** One schema's share of an error: which schema judged which value, and the stage. */
interface Step {
	readonly node: string;
	readonly stage: number;
}

/**
 * The schemas an error came through, outermost first, each with the stage of the keyword
 * the error came through at that schema.
 *
 * @param error one error of the validator
 */
function stepsOf( error: ErrorObject ): Step[] {
	const segments = error.schemaPath.replace( /^#\/?/, '' ).split( '/' );
	const instance =
		error.instancePath === ''
			? []
			: error.instancePath.split( '/' ).slice( 1 );
	const steps: Step[] = [];
	let at = 0;
	let depth = 0;

	while ( at < segments.length ) {
		const keyword = segments[ at ] as string;
		const more = at + 1 < segments.length;

		steps.push( {
			node: `${ segments.slice( 0, at ).join( '/' ) }@${ instance
				.slice( 0, depth )
				.join( '/' ) }`,
			stage: stageOf( keyword ),
		} );

		if ( MEMBERS.has( keyword ) && more ) {
			at += 2;
			depth += 1;
		} else if ( EACH.has( keyword ) && more ) {
			at += 1;
			depth += 1;
		} else if ( SAME_VALUE.has( keyword ) && more ) {
			at += 1;
		} else if ( INDEXED.has( keyword ) && more ) {
			at += 2;
			depth += keyword === 'prefixItems' ? 1 : 0;
		} else {
			break;
		}
	}

	return steps;
}

/**
 * The errors the server's library would have reported: at each schema, only those that
 * came through the earliest stage that failed there.
 *
 * @param errors every error of the validator
 */
export function reportedLikeTheServer(
	errors: readonly ErrorObject[]
): ErrorObject[] {
	const stepsByError = errors.map( stepsOf );
	const earliest = new Map< string, number >();

	for ( const steps of stepsByError ) {
		for ( const { node, stage } of steps ) {
			earliest.set(
				node,
				Math.min( earliest.get( node ) ?? stage, stage )
			);
		}
	}

	return errors.filter( ( _, position ) =>
		( stepsByError[ position ] as Step[] ).every(
			( { node, stage } ) => stage === earliest.get( node )
		)
	);
}
