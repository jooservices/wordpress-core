import { useMemo, useState } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { payloadOf } from '../form/schema.ts';
import { STORE_NAME, type CapabilityRow, type Loadable } from '../store.ts';
import { LoadedView } from './LoadedView.tsx';
import { SchemaField } from './form/SchemaField.tsx';
import { ViolationList } from './ViolationList.tsx';
import { verdictOf } from '../validation/bridge.ts';
import { compileJudge } from '../validation/validator.ts';

/**
 * The form of one capability, and the payload it would send. The form is made from the
 * input schema the capability registered, so a new capability needs no screen of its own,
 * and the payload shown is the one the form holds now, as the request would carry it.
 *
 * @param props
 * @param props.capability the capability whose input is being filled in
 */
function CapabilityForm( { capability }: { capability: CapabilityRow } ) {
	const [ value, setValue ] = useState< unknown >( undefined );
	// An explicit null is a payload; only a form nobody touched is the empty object.
	const entered = payloadOf( value );
	const payload = entered === undefined ? {} : entered;
	const judge = useMemo(
		() => compileJudge( capability.input_schema, capability.paginated ),
		[ capability ]
	);
	const verdict = verdictOf( judge, payload );

	return (
		<>
			<SchemaField
				name={ capability.key }
				schema={ capability.input_schema }
				value={ value }
				required
				onChange={ setValue }
			/>
			<h3>{ __( 'Payload', 'joos' ) }</h3>
			<pre className="joos-core-payload">
				{ JSON.stringify( payload, null, 2 ) }
			</pre>
			<ViolationList
				violations={ verdict.acceptable ? [] : verdict.violations }
			/>
		</>
	);
}

/**
 * Picks a capability of those this installation registered and fills in its input. Nothing
 * is sent from here: the form and the payload preview are the whole of this screen.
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
							/>
						) ) }
				</>
			) }
		</LoadedView>
	);
}
