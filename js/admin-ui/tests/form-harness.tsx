import { useState } from '@wordpress/element';
import {
	FieldErrorsProvider,
	type FieldErrorMap,
} from '../components/form/fieldErrors.tsx';
import { SchemaField } from '../components/form/SchemaField.tsx';
import { payloadOf, type Schema } from '../form/schema.ts';

/**
 * Holds the value of a form the way a screen does, and prints what it would answer, so a
 * test types into the fields and reads the payload back as a person would send it.
 *
 * @param props
 * @param props.schema   the schema of the whole value
 * @param props.initial  the value the form starts with
 * @param props.required whether the value is required
 * @param props.errors   what is wrong, by pointer, shown against the controls
 */
export function Harness( {
	schema,
	initial = undefined,
	required = true,
	errors = {},
}: {
	schema: Schema;
	initial?: unknown;
	required?: boolean;
	errors?: FieldErrorMap;
} ) {
	const [ value, setValue ] = useState< unknown >( initial );

	return (
		<>
			<FieldErrorsProvider value={ errors }>
				<SchemaField
					name="value"
					schema={ schema }
					value={ value }
					onChange={ setValue }
					required={ required }
				/>
			</FieldErrorsProvider>
			<pre id="payload">
				{ JSON.stringify( payloadOf( value ) ?? null ) }
			</pre>
		</>
	);
}

/**
 * What the form answers right now.
 *
 * @param container the element the harness was drawn into
 */
export function payload( container: HTMLElement ): unknown {
	return JSON.parse(
		container.querySelector( '#payload' )?.textContent ?? 'null'
	);
}
