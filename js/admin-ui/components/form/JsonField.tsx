import { useState } from '@wordpress/element';
import { TextareaControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { descriptionOf, type FieldProps } from './SchemaField.tsx';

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

				try {
					onChange( JSON.parse( typed ) );
					setError( null );
				} catch {
					setError( __( 'This is not valid JSON.', 'joos' ) );
					onChange( undefined );
				}
			} }
		/>
	);
}
