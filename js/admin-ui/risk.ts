/**
 * What running a capability does, said from what its contract states and nothing else.
 *
 * The contract declares a side-effect class and the members of its input, and those are
 * enough to tell a read from a write, to tell a write that can first be asked what it
 * would do from one that cannot, and to say in a sentence what the call will change. No
 * list of names is kept here, so a capability added tomorrow is treated by what it
 * declares and not by what somebody remembered to list.
 */

import { __ } from '@wordpress/i18n';
import type { Schema } from './form/schema.ts';
import type { CapabilityRow } from './store.ts';

/** What the Runner knows about running one capability. */
export interface Risk {
	/** A read changes nothing and is run without asking. */
	readonly write: boolean;
	/** Whether the input has a `dry_run` the call can first be made with. */
	readonly dryRun: boolean;
	/** What the call will change, for the confirmation to state. */
	readonly effect: string;
}

/**
 * The members of an input schema, or none when it names none.
 *
 * @param schema the input schema of a capability
 */
function membersOf( schema: Schema ): Record< string, unknown > {
	if ( typeof schema !== 'object' || schema === null ) {
		return {};
	}

	const { properties } = schema;

	return properties !== null && typeof properties === 'object'
		? ( properties as Record< string, unknown > )
		: {};
}

/**
 * Whether the input takes a `dry_run` that is a boolean, which is how a capability offers
 * to report what it would do without doing it.
 *
 * @param schema the input schema of a capability
 */
export function takesDryRun( schema: Schema ): boolean {
	const member = membersOf( schema ).dry_run;

	return (
		member !== null &&
		typeof member === 'object' &&
		( member as { type?: unknown } ).type === 'boolean'
	);
}

/**
 * The input a form should offer: the same schema without `dry_run`, because the Runner
 * sets it itself, true for the dry run and false for the real call, and a control for it
 * would be one more way to run the call for real by accident.
 *
 * @param schema the input schema of a capability
 */
export function withoutDryRun( schema: Schema ): Schema {
	if ( ! takesDryRun( schema ) || typeof schema !== 'object' ) {
		return schema;
	}

	const { dry_run: _removed, ...kept } = membersOf( schema );
	const required = Array.isArray( schema.required )
		? schema.required.filter( ( name ) => name !== 'dry_run' )
		: [];

	return { ...schema, properties: kept, required };
}

/**
 * The input of a call with `dry_run` set, when the capability takes one.
 *
 * @param input  what the form holds
 * @param dryRun whether the call is the dry run
 */
export function withDryRun( input: unknown, dryRun: boolean ): unknown {
	const members =
		input !== null && typeof input === 'object' && ! Array.isArray( input )
			? input
			: {};

	return { ...members, dry_run: dryRun };
}

/**
 * The sentence that says what a call changes, from the side-effect class of its contract.
 *
 * @param sideEffect the class the contract declares
 */
function effectOf( sideEffect: string ): string {
	switch ( sideEffect ) {
		case 'local_write':
			return __( 'It changes data on this site.', 'joos' );
		case 'external':
			return __(
				'It has an effect outside this site, which cannot be undone from here.',
				'joos'
			);
		default:
			return __(
				'It changes data on this site and has an effect outside it, which cannot be undone from here.',
				'joos'
			);
	}
}

/**
 * What running a capability does.
 *
 * @param capability a registered capability, as `capability.list` describes it
 */
export function riskOf( capability: CapabilityRow ): Risk {
	return {
		write: capability.side_effect !== 'pure',
		dryRun: takesDryRun( capability.input_schema ),
		effect: effectOf( capability.side_effect ),
	};
}
