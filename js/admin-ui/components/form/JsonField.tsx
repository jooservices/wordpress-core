import { useState } from '@wordpress/element';
import { TextareaControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { descriptionOf, type FieldProps } from './SchemaField.tsx';

/**
 * Whether every number in a parsed value is one JSON can carry. `1e309` parses to
 * Infinity, which serialises as null, so the payload would say something the person did
 * not write.
 *
 * @param value a parsed JSON value
 */
function finite( value: unknown ): boolean {
	if ( typeof value === 'number' ) {
		return Number.isFinite( value );
	}

	return value !== null && typeof value === 'object'
		? Object.values( value ).every( finite )
		: true;
}

/**
 * A member the schema does not constrain: any JSON value, written as JSON. Empty is no
 * value, text that is not JSON is no value either and says why, and what parses is the
 * value, whatever its type.
 *
 * @param props
 * @param props.name
 * @param props.schema
 * @param props.value
 * @param props.onChange
 * @param props.required
 */
export function JsonField( {
	name,
	schema,
	value,
	onChange,
	required,
}: FieldProps ) {
	const [ text, setText ] = useState(
		value === undefined ? '' : JSON.stringify( value )
	);
	const [ error, setError ] = useState< string | null >( null );

	return (
		<TextareaControl
			__nextHasNoMarginBottom
			label={ `${ name }${ required ? ' *' : '' } (JSON)` }
			help={ error ?? descriptionOf( schema ) }
			value={ text }
			aria-invalid={ error !== null }
			onChange={ ( typed: string ) => {
				setText( typed );

				if ( typed.trim() === '' ) {
					setError( null );
					onChange( undefined );

					return;
				}

				const fail = ( message: string ) => {
					setError( message );
					onChange( undefined );
				};
				let parsed: unknown;

				try {
					parsed = JSON.parse( typed );
				} catch {
					fail( __( 'This is not valid JSON.', 'joos' ) );

					return;
				}

				if ( ! finite( parsed ) ) {
					fail(
						__(
							'A number in this JSON is too large to send.',
							'joos'
						)
					);

					return;
				}

				setError( null );
				onChange( parsed );
			} }
		/>
	);
}
