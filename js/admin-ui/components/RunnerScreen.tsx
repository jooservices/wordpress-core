import { useMemo, useState } from '@wordpress/element';
import { useDispatch, useSelect } from '@wordpress/data';
import { Button, SelectControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { payloadOf } from '../form/schema.ts';
import {
	STORE_NAME,
	type CapabilityRow,
	type ExecuteRequest,
	type Execution,
	type Loadable,
} from '../store.ts';
import { LoadedView } from './LoadedView.tsx';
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

/**
 * The form of one capability, the payload it would send, and what it does when it is run.
 * The form is made from the input schema the capability registered, so a new capability
 * needs no screen of its own.
 *
 * A payload the validator refuses is never sent. What Core refuses is shown at the control
 * it names, and the result of a call is shown whatever it was.
 *
 * @param props
 * @param props.capability the capability whose input is being filled in
 * @param props.etag       the validator the last call reported, which a conditional write
 *                         may be made against
 * @param props.onExecuted told what a call came to
 */
function CapabilityForm( {
	capability,
	etag,
	onExecuted,
}: {
	capability: CapabilityRow;
	etag: string | null;
	onExecuted: ( execution: Execution ) => void;
} ) {
	const { execute } = useDispatch( STORE_NAME ) as unknown as RunnerActions;
	const [ value, setValue ] = useState< unknown >( undefined );
	const [ ifMatch, setIfMatch ] = useState( '' );
	const [ idempotencyKey, setIdempotencyKey ] = useState( '' );
	const [ attempted, setAttempted ] = useState( false );
	const [ running, setRunning ] = useState( false );
	const [ run, setRun ] = useState< {
		execution: Execution;
		payload: string;
		ifMatch: string;
		idempotencyKey: string;
	} | null >( null );
	// An explicit null is a payload; only a form nobody touched is the empty object.
	const entered = payloadOf( value );
	const payload = entered === undefined ? {} : entered;
	const judge = useMemo(
		() => compileJudge( capability.input_schema, capability.paginated ),
		[ capability ]
	);
	const verdict = verdictOf( judge, payload );
	const text = JSON.stringify( payload, null, 2 );
	// Where Core refused the payload it was given stays against the controls only while the
	// form still holds that payload: once it changes, those messages are about something else.
	const refusedFields =
		run !== null && ! run.execution.outcome.ok && run.payload === text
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

	const execution = async () => {
		setAttempted( true );
		setRunning( true );

		const sent = await sendIfAcceptable( judge, payload, () =>
			execute( {
				key: capability.key,
				input: payload,
				ifMatch,
				idempotencyKey,
				write: capability.side_effect !== 'pure',
			} )
		);

		setRunning( false );

		if ( sent.sent ) {
			setRun( {
				execution: sent.answer,
				payload: text,
				ifMatch,
				idempotencyKey,
			} );
			onExecuted( sent.answer );
		}
	};

	return (
		<>
			<FieldErrorsProvider value={ errors }>
				<SchemaField
					name={ capability.key }
					schema={ capability.input_schema }
					value={ value }
					required
					onChange={ setValue }
				/>
			</FieldErrorsProvider>
			<h3>{ __( 'Payload', 'joos' ) }</h3>
			<pre className="joos-core-payload">{ text }</pre>
			<ViolationList verdict={ verdict } />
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
						{ __( 'Use the validator of the last call', 'joos' ) }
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
					onClick={ () => setIdempotencyKey( newIdempotencyKey() ) }
				>
					{ __( 'Generate a key', 'joos' ) }
				</Button>
			</fieldset>
			<Button
				variant="primary"
				isBusy={ running }
				disabled={ running }
				onClick={ () => void execution() }
			>
				{ __( 'Execute', 'joos' ) }
			</Button>
			{ run !== null && (
				<ExecutionResult
					execution={ run.execution }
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
 * kept so a later write can be made against it.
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
								label: one.key,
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
