import { useEffect, useState } from '@wordpress/element';
import { SelectControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import type { Field } from '../../form/schema.ts';
import { descriptionOf, type FieldProps } from './SchemaField.tsx';

/** What the form does with the text typed into a number field. */
interface Parsed {
	readonly value: number | undefined;
	readonly error: string | null;
}

/**
 * The number a text holds. Nothing typed is no value, and text that is not a number is no
 * value either, with the reason, so the form never answers something the person did not
 * write.
 *
 * @param text    what was typed
 * @param integer whether only a whole number is a number here
 */
function parse( text: string, integer: boolean ): Parsed {
	const trimmed = text.trim();

	if ( trimmed === '' ) {
		return { value: undefined, error: null };
	}

	const pattern = integer ? /^-?\d+$/ : /^-?\d+(\.\d+)?([eE][+-]?\d+)?$/;

	const number = Number( trimmed );

	// A text of 309 digits matches the pattern and is Infinity, which cannot be sent.
	return pattern.test( trimmed ) && Number.isFinite( number )
		? { value: number, error: null }
		: {
				value: undefined,
				error: integer
					? __( 'Enter a whole number.', 'joos' )
					: __( 'Enter a number.', 'joos' ),
			};
}

/**
 * The label of a member: its name, marked when the schema requires it.
 * @param name
 * @param required
 */
function labelOf( name: string, required: boolean ): string {
	return required ? `${ name } *` : name;
}

/**
 * A number typed as text. The text is kept here, because what is typed on the way to a
 * number (a minus sign, a trailing dot) is not yet a number and must not be taken away.
 *
 * @param props
 * @param props.name
 * @param props.schema
 * @param props.value
 * @param props.onChange
 * @param props.required
 * @param props.integer
 */
function NumberField( {
	name,
	schema,
	value,
	onChange,
	required,
	integer,
}: FieldProps & { integer: boolean } ) {
	const [ text, setText ] = useState(
		typeof value === 'number' ? String( value ) : ''
	);
	const { error } = parse( text, integer );

	return (
		<TextControl
			__nextHasNoMarginBottom
			label={ labelOf( name, required ) }
			help={ error ?? descriptionOf( schema ) }
			value={ text }
			inputMode="decimal"
			aria-invalid={ error !== null }
			onChange={ ( typed: string ) => {
				setText( typed );
				onChange( parse( typed, integer ).value );
			} }
		/>
	);
}

/**
 * A null is the one value of its type, so the field says so and holds it.
 *
 * @param props
 * @param props.name
 * @param props.value
 * @param props.onChange
 * @param props.required
 */
function NullField( { name, value, onChange, required }: FieldProps ) {
	// A required null is the only value there is, so it is held from the start. An optional
	// one is held only when the person says so: mounting must not put a member into the
	// payload that nobody chose.
	useEffect( () => {
		if ( required && value !== null ) {
			onChange( null );
		}
	}, [ required, value, onChange ] );

	if ( ! required ) {
		return (
			<SelectControl
				__nextHasNoMarginBottom
				label={ labelOf( name, required ) }
				value={ value === null ? 'null' : '' }
				options={ [
					{ label: __( 'Not set', 'joos' ), value: '' },
					{ label: 'null', value: 'null' },
				] }
				onChange={ ( chosen: string ) =>
					onChange( chosen === 'null' ? null : undefined )
				}
			/>
		);
	}

	return (
		<p className="joos-core-null">
			<strong>{ labelOf( name, required ) }</strong> <code>null</code>
		</p>
	);
}

/**
 * The text of a value an enum offers.
 *
 * @param option one of the values the schema lists
 */
function optionLabel( option: unknown ): string {
	return typeof option === 'string' ? option : JSON.stringify( option );
}

/** The three answers a boolean field allows. */
const BOOLEAN_OPTIONS: { label: string; value: string }[] = [
	{ label: __( 'Not set', 'joos' ), value: '' },
	{ label: __( 'Yes', 'joos' ), value: 'true' },
	{ label: __( 'No', 'joos' ), value: 'false' },
];

/**
 * The field of a scalar, an enum or a boolean.
 *
 * @param props
 * @param props.field the classified schema
 */
export function ScalarField( props: FieldProps & { field: Field } ) {
	const { field, name, schema, value, onChange, required } = props;
	const label = labelOf( name, required );
	const help = descriptionOf( schema );

	switch ( field.kind ) {
		case 'string':
			return (
				<TextControl
					__nextHasNoMarginBottom
					label={ label }
					help={ help }
					value={ typeof value === 'string' ? value : '' }
					maxLength={ field.maxLength }
					onChange={ ( text: string ) =>
						onChange( text === '' ? undefined : text )
					}
				/>
			);
		case 'integer':
		case 'number':
			return (
				<NumberField
					{ ...props }
					integer={ field.kind === 'integer' }
				/>
			);
		case 'boolean':
			return (
				<SelectControl
					__nextHasNoMarginBottom
					label={ label }
					help={ help }
					value={ value === undefined ? '' : String( value ) }
					options={ BOOLEAN_OPTIONS }
					onChange={ ( chosen: string ) =>
						onChange(
							chosen === '' ? undefined : chosen === 'true'
						)
					}
				/>
			);
		case 'enum': {
			// The options are told apart by their position, so a number, a string and a
			// null that look alike as text stay the values the schema listed.
			const chosen = field.options.findIndex(
				( option ) =>
					JSON.stringify( option ) === JSON.stringify( value )
			);

			return (
				<SelectControl
					__nextHasNoMarginBottom
					label={ label }
					help={ help }
					value={ chosen < 0 ? '' : String( chosen ) }
					options={ [
						{ label: __( 'Not set', 'joos' ), value: '' },
						...field.options.map( ( option, index ) => ( {
							label: optionLabel( option ),
							value: String( index ),
						} ) ),
					] }
					onChange={ ( picked: string ) =>
						onChange(
							picked === ''
								? undefined
								: field.options[ Number( picked ) ]
						)
					}
				/>
			);
		}
		default:
			return <NullField { ...props } />;
	}
}
