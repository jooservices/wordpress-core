import { useState } from '@wordpress/element';
import { SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { classify, type Schema } from '../../form/schema.ts';
import { descriptionOf, SchemaField, type FieldProps } from './SchemaField.tsx';

/**
 * The name of an alternative: its title when it has one, otherwise its type, otherwise
 * what the form would draw for it.
 *
 * @param alternative one of the schemas a value may match
 */
function describe( alternative: Schema ): string {
	if ( typeof alternative === 'object' ) {
		if ( typeof alternative.title === 'string' ) {
			return alternative.title;
		}

		if ( typeof alternative.type === 'string' ) {
			return alternative.type;
		}
	}

	return classify( alternative ).kind;
}

/**
 * Whether a value is the kind an alternative draws.
 *
 * @param alternative a schema the value may match
 * @param value       the value
 */
function fits( alternative: Schema, value: unknown ): boolean {
	const kind = classify( alternative ).kind;

	if ( value === null ) {
		return kind === 'null';
	}

	if ( Array.isArray( value ) ) {
		return kind === 'array';
	}

	switch ( typeof value ) {
		case 'number':
			return kind === 'integer' || kind === 'number';
		case 'object':
			return kind === 'object' || kind === 'map';
		default:
			return kind === typeof value;
	}
}

/**
 * A choice between the alternatives a schema allows, then the field of the one chosen.
 * Changing the alternative empties the value, because what was typed for one alternative
 * is not a value of another.
 *
 * @param props
 * @param props.name
 * @param props.schema
 * @param props.value
 * @param props.onChange
 * @param props.required
 * @param props.alternatives the schemas the value may match
 */
export function VariantField( {
	name,
	schema,
	value,
	onChange,
	required,
	alternatives,
}: FieldProps & { alternatives: readonly Schema[] } ) {
	const [ chosen, setChosen ] = useState( () =>
		Math.max(
			0,
			alternatives.findIndex( ( one ) => fits( one, value ) )
		)
	);
	const help = descriptionOf( schema );

	return (
		<fieldset className="joos-core-variant">
			<legend>{ required ? `${ name } *` : name }</legend>
			{ help !== undefined && <p>{ help }</p> }
			<SelectControl
				__nextHasNoMarginBottom
				label={ __( 'Type', 'joos' ) }
				value={ String( chosen ) }
				options={ alternatives.map( ( one, index ) => ( {
					label: describe( one ),
					value: String( index ),
				} ) ) }
				onChange={ ( picked: string ) => {
					setChosen( Number( picked ) );
					onChange( undefined );
				} }
			/>
			{ /* Keyed by the alternative, so the controls of one do not carry what was typed
			   into them over to another. A null alternative is a choice already made, so
			   it is held and not offered as one more thing to set. */ }
			<SchemaField
				key={ chosen }
				name={ name }
				schema={ alternatives[ chosen ] as Schema }
				value={ value }
				required={
					required ||
					classify( alternatives[ chosen ] as Schema ).kind === 'null'
				}
				onChange={ onChange }
			/>
		</fieldset>
	);
}
