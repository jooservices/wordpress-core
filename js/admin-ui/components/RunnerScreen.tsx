import { useMemo, useState } from '@wordpress/element';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	Button,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { payloadOf } from '../form/schema.ts';
import {
	STORE_NAME,
	type CapabilityRow,
	type ExecuteRequest,
	type Execution,
	type Loadable,
} from '../store.ts';
import type { Availability } from '../availability.ts';
import { riskOf, withDryRun, withoutDryRun } from '../risk.ts';
import { ConfirmCall } from './ConfirmCall.tsx';
import { LoadedView } from './LoadedView.tsx';
import { useAvailability } from './useAvailability.ts';
import { ExecutionResult } from './ExecutionResult.tsx';
import {
	FieldErrorsProvider,
	type FieldErrorMap,
} from './form/fieldErrors.tsx';
import { SchemaField } from './form/SchemaField.tsx';
import { ViolationList } from './ViolationList.tsx';
import { sendIfAcceptable, verdictOf } from '../validation/bridge.ts';
import { compileJudge } from '../validation/validator.ts';

/**
 * A key that makes a retry of a write recognisable: random, so two attempts that are not
 * the same one never share it.
 */
function newIdempotencyKey(): string {
	const { crypto } = globalThis;

	// randomUUID exists only in a secure context, and the application also runs on a site
	// served over plain HTTP, where getRandomValues is still there and just as strong.
	if ( typeof crypto.randomUUID === 'function' ) {
		return crypto.randomUUID();
	}

	const bytes = crypto.getRandomValues( new Uint8Array( 16 ) );
	// Version 4, variant 10: the two fields a UUID fixes, the rest is random.
	bytes[ 6 ] = ( ( bytes[ 6 ] as number ) % 16 ) + 0x40;
	bytes[ 8 ] = ( ( bytes[ 8 ] as number ) % 64 ) + 0x80;
	const hex = [ ...bytes ].map( ( byte ) =>
		byte.toString( 16 ).padStart( 2, '0' )
	);

	return [
		hex.slice( 0, 4 ).join( '' ),
		hex.slice( 4, 6 ).join( '' ),
		hex.slice( 6, 8 ).join( '' ),
		hex.slice( 8, 10 ).join( '' ),
		hex.slice( 10 ).join( '' ),
	].join( '-' );
}

/**
 * What is wrong, grouped by the pointer of the place it is wrong at.
 *
 * @param places each a pointer and a message
 */
function byPointer(
	places: readonly { pointer: string; message: string }[]
): FieldErrorMap {
	const grouped: Record< string, string[] > = {};

	for ( const place of places ) {
		( grouped[ place.pointer ] ??= [] ).push( place.message );
	}

	return grouped;
}

/** What the Runner asks the store to do. */
interface RunnerActions {
	execute: ( call: ExecuteRequest ) => Promise< Execution >;
}

/** What the last call was, so its result is read as what it was. */
interface Run {
	readonly execution: Execution;
	/** The form as it was when the call was made, to know whether it still holds it. */
	readonly form: string;
	readonly dryRun: boolean;
	readonly ifMatch: string;
	readonly idempotencyKey: string;
}

/**
 * The form of one capability, the payload it would send, and what it does when it is run.
 * The form is made from the input schema the capability registered, so a new capability
 * needs no screen of its own.
 *
 * A read runs when asked. A write asks first, naming the capability and showing the payload
 * and what it changes, and one that can report what it would do is asked to do that before
 * the real call is offered. A capability the caller may not run offers no way to run it.
 * A payload the validator refuses is never sent.
 *
 * @param props
 * @param props.capability   the capability whose input is being filled in
 * @param props.availability whether the caller may run it, and if not why
 * @param props.etag         the validator the last call reported, which a conditional write
 *                           may be made against
 * @param props.onExecuted   told what a call came to
 */
function CapabilityForm( {
	capability,
	availability,
	etag,
	onExecuted,
}: {
	capability: CapabilityRow;
	availability: Availability;
	etag: string | null;
	onExecuted: ( execution: Execution ) => void;
} ) {
	const { execute } = useDispatch( STORE_NAME ) as unknown as RunnerActions;
	const risk = riskOf( capability );
	const [ value, setValue ] = useState< unknown >( undefined );
	const [ ifMatch, setIfMatch ] = useState( '' );
	const [ idempotencyKey, setIdempotencyKey ] = useState( '' );
	const [ attempted, setAttempted ] = useState( false );
	const [ running, setRunning ] = useState( false );
	const [ run, setRun ] = useState< Run | null >( null );
	// The form the person is confirming, so a change to it withdraws the question.
	const [ confirming, setConfirming ] = useState< string | null >( null );
	// The form a dry run has been made for and was not refused.
	const [ dryRunFor, setDryRunFor ] = useState< string | null >( null );
	// An explicit null is a payload; only a form nobody touched is the empty object.
	const entered = payloadOf( value );
	const form = entered === undefined ? {} : entered;
	const formText = JSON.stringify( form );
	// What is sent: the form, and for a capability that takes a dry run the flag the Runner
	// sets itself, so there is no control that could run the call for real by accident.
	const sending = ( dryRun: boolean ) =>
		risk.dryRun ? withDryRun( form, dryRun ) : form;
	const judge = useMemo(
		() => compileJudge( capability.input_schema, capability.paginated ),
		[ capability ]
	);
	const preview = sending( true );
	const verdict = verdictOf( judge, preview );
	// Where Core refused the payload it was given stays against the controls only while the
	// form still holds that payload: once it changes, those messages are about something else.
	const refusedFields =
		run !== null && ! run.execution.outcome.ok && run.form === formText
			? run.execution.outcome.problem.fields.map( ( field ) => ( {
					pointer: field.path,
					message: field.message,
				} ) )
			: [];
	const errors = byPointer( [
		...( attempted && verdict.kind === 'refused'
			? verdict.violations
			: [] ),
		...refusedFields,
	] );
	const confirmOpen = confirming === formText;

	const call = async ( dryRun: boolean ) => {
		setAttempted( true );
		setConfirming( null );
		setRunning( true );

		// The two phases are different requests, and the server holds a key to the input it
		// first saw, so the dry run is sent under a key of its own: the person's key with a
		// suffix, stable for a retry of the dry run and never the key of the real call.
		const key =
			dryRun && idempotencyKey !== ''
				? `${ idempotencyKey }:dry-run`
				: idempotencyKey;
		// A dry run in progress is not approval of anything: what an earlier one said does
		// not stand while a new one is asked, whatever the new one says.
		if ( dryRun ) {
			setDryRunFor( null );
		}

		const sent = await sendIfAcceptable( judge, sending( dryRun ), () =>
			execute( {
				key: capability.key,
				input: sending( dryRun ),
				ifMatch,
				idempotencyKey: key,
				write: risk.write,
			} )
		);

		setRunning( false );

		if ( sent.sent ) {
			setRun( {
				execution: sent.answer,
				form: formText,
				dryRun,
				ifMatch,
				idempotencyKey: key,
			} );
			// Only a dry run that was answered approves the real call, and only for the form
			// it was made for.
			if ( dryRun && sent.answer.outcome.ok ) {
				setDryRunFor( formText );
			}

			onExecuted( sent.answer );
		}
	};

	return (
		<>
			<FieldErrorsProvider value={ errors }>
				<SchemaField
					name={ capability.key }
					schema={ withoutDryRun( capability.input_schema ) }
					value={ value }
					required
					onChange={ setValue }
				/>
			</FieldErrorsProvider>
			<h3>{ __( 'Payload', 'joos' ) }</h3>
			<pre className="joos-core-payload">
				{ JSON.stringify( preview, null, 2 ) }
			</pre>
			<ViolationList verdict={ verdict } />
			{ ! availability.available && (
				<Notice
					status="warning"
					isDismissible={ false }
					className="joos-core-unavailable-capability"
				>
					<p>
						<strong>
							{ __( 'You cannot run this capability.', 'joos' ) }
						</strong>
					</p>
					<p>{ availability.detail }</p>
					<code>{ availability.reason }</code>
				</Notice>
			) }
			{ availability.available && (
				<fieldset className="joos-core-request-headers">
					<legend>{ __( 'Sent with the call', 'joos' ) }</legend>
					<TextControl
						__nextHasNoMarginBottom
						label="If-Match"
						value={ ifMatch }
						onChange={ setIfMatch }
					/>
					{ etag === null ? (
						<p className="joos-core-no-validator">
							{ __( 'No validator from a read yet.', 'joos' ) }
						</p>
					) : (
						<Button
							variant="tertiary"
							onClick={ () => setIfMatch( etag ) }
						>
							{ __(
								'Use the validator of the last call',
								'joos'
							) }
						</Button>
					) }
					<TextControl
						__nextHasNoMarginBottom
						label="Idempotency-Key"
						value={ idempotencyKey }
						onChange={ setIdempotencyKey }
					/>
					<Button
						variant="tertiary"
						onClick={ () =>
							setIdempotencyKey( newIdempotencyKey() )
						}
					>
						{ __( 'Generate a key', 'joos' ) }
					</Button>
				</fieldset>
			) }
			{ availability.available && ! risk.write && (
				<Button
					variant="primary"
					isBusy={ running }
					disabled={ running }
					onClick={ () => void call( false ) }
				>
					{ __( 'Execute', 'joos' ) }
				</Button>
			) }
			{ availability.available && risk.write && risk.dryRun && (
				<>
					<Button
						variant="secondary"
						isBusy={ running }
						disabled={ running }
						onClick={ () => void call( true ) }
					>
						{ __( 'Dry run', 'joos' ) }
					</Button>
					<Button
						variant="primary"
						disabled={ running || dryRunFor !== formText }
						onClick={ () => setConfirming( formText ) }
					>
						{ __( 'Run for real…', 'joos' ) }
					</Button>
					{ dryRunFor !== formText && (
						<p className="joos-core-dry-run-first">
							{ __(
								'Make a dry run first: the real call is offered once it has said what it would do.',
								'joos'
							) }
						</p>
					) }
				</>
			) }
			{ availability.available && risk.write && ! risk.dryRun && (
				<Button
					variant="primary"
					isBusy={ running }
					disabled={ running }
					onClick={ () => setConfirming( formText ) }
				>
					{ __( 'Execute…', 'joos' ) }
				</Button>
			) }
			{ confirmOpen && availability.available && (
				<ConfirmCall
					capability={ capability.key }
					payload={ JSON.stringify( sending( false ), null, 2 ) }
					effect={ risk.effect }
					dryRun={
						run !== null && run.dryRun
							? __(
									'The dry run above was made for this payload.',
									'joos'
								)
							: null
					}
					onConfirm={ () => void call( false ) }
					onCancel={ () => setConfirming( null ) }
				/>
			) }
			{ run !== null && (
				<ExecutionResult
					execution={ run.execution }
					title={
						run.dryRun
							? __( 'Dry run result', 'joos' )
							: __( 'Result', 'joos' )
					}
					sent={ {
						ifMatch: run.ifMatch,
						idempotencyKey: run.idempotencyKey,
					} }
				/>
			) }
		</>
	);
}

/**
 * Picks a capability of those this installation registered, fills in its input and runs
 * it. What a call came to is shown whatever it was, and the validator a call reported is
 * kept so a later write can be made against it. A capability the caller may not run is
 * marked as such where it is listed and offers no way to run it.
 */
export function RunnerScreen() {
	const read = useSelect(
		( select ) =>
			(
				select( STORE_NAME ) as unknown as {
					getCapabilities: () => Loadable< readonly CapabilityRow[] >;
				}
			 ).getCapabilities(),
		[]
	);
	const rights = useAvailability();
	const [ key, setKey ] = useState( '' );
	const [ etag, setEtag ] = useState< string | null >( null );

	return (
		<LoadedView read={ read }>
			{ ( capabilities ) => (
				<>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Capability', 'joos' ) }
						value={ key }
						options={ [
							{ label: __( 'Choose one', 'joos' ), value: '' },
							...capabilities.map( ( one ) => ( {
								label: rights.canRun( one.key, one.policy )
									.available
									? one.key
									: sprintf(
											/* translators: %s: the key of a capability. */
											__( '%s (unavailable)', 'joos' ),
											one.key
										),
								value: one.key,
							} ) ),
						] }
						onChange={ setKey }
					/>
					{ capabilities
						.filter( ( one ) => one.key === key )
						.map( ( one ) => (
							// Keyed by the capability, so choosing another starts a form
							// with nothing typed into it.
							<CapabilityForm
								key={ one.key }
								capability={ one }
								availability={ rights.canRun(
									one.key,
									one.policy
								) }
								etag={ etag }
								onExecuted={ ( execution ) =>
									setEtag(
										( held ) => execution.etag ?? held
									)
								}
							/>
						) ) }
				</>
			) }
		</LoadedView>
	);
}
