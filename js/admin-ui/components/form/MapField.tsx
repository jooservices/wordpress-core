import { useState } from '@wordpress/element';
import { Button, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import type { Schema } from '../../form/schema.ts';
import { Under } from './fieldErrors.tsx';
import { descriptionOf, SchemaField, type FieldProps } from './SchemaField.tsx';

/** One row of the editor: a key, the value under it, and a key of its own for React. */
interface Row {
	readonly id: number;
	readonly key: string;
	readonly value: unknown;
}

let lastId = 0;
const nextId = () => ++lastId;

/**
 * The object the rows make. A row with no key holds nothing yet, and when a key is used
 * twice the first row speaks for it, so what is answered is what the editor shows first.
 *
 * @param rows what the editor holds
 */
function objectOf(
	rows: readonly Row[]
): Record< string, unknown > | undefined {
	// No prototype, so a key such as constructor or __proto__ is an ordinary key.
	const object: Record< string, unknown > = Object.create( null );

	for ( const row of rows ) {
		if (
			row.key !== '' &&
			! ( row.key in object ) &&
			row.value !== undefined
		) {
			object[ row.key ] = row.value;
		}
	}

	return Object.keys( object ).length === 0 ? undefined : object;
}

/**
 * An open map: an object whose keys the schema does not name, edited as rows of a key and
 * a value. The value of a row follows what the schema allows under additionalProperties,
 * and is a JSON field when it allows anything.
 *
 * @param props
 * @param props.name
 * @param props.schema
 * @param props.value
 * @param props.onChange
 * @param props.required
 * @param props.valueSchema what a value of the map may be
 */
export function MapField( {
	name,
	schema,
	value,
	onChange,
	required,
	valueSchema,
}: FieldProps & { valueSchema: Schema } ) {
	const [ rows, setRows ] = useState< readonly Row[] >( () =>
		value !== null && typeof value === 'object' && ! Array.isArray( value )
			? Object.entries( value ).map( ( [ key, held ] ) => ( {
					id: nextId(),
					key,
					value: held,
				} ) )
			: []
	);
	const help = descriptionOf( schema );

	const update = ( next: readonly Row[] ) => {
		setRows( next );
		const object = objectOf( next );
		onChange( object === undefined && required ? {} : object );
	};

	return (
		<fieldset className="joos-core-map">
			<legend>{ required ? `${ name } *` : name }</legend>
			{ help !== undefined && <p>{ help }</p> }
			{ rows.map( ( row, index ) => {
				const repeated =
					rows.findIndex( ( one ) => one.key === row.key ) < index;

				return (
					<div className="joos-core-map__row" key={ row.id }>
						<TextControl
							__nextHasNoMarginBottom
							label={ __( 'Key', 'joos' ) }
							value={ row.key }
							help={
								repeated && row.key !== ''
									? __(
											'This key is already used above.',
											'joos'
										)
									: undefined
							}
							onChange={ ( key: string ) =>
								update(
									rows.map( ( one ) =>
										one.id === row.id
											? { ...one, key }
											: one
									)
								)
							}
						/>
						<Under segment={ row.key }>
							<SchemaField
								name={ __( 'Value', 'joos' ) }
								schema={ valueSchema }
								value={ row.value }
								required
								onChange={ ( held ) =>
									update(
										rows.map( ( one ) =>
											one.id === row.id
												? { ...one, value: held }
												: one
										)
									)
								}
							/>
						</Under>
						<Button
							variant="tertiary"
							isDestructive
							onClick={ () =>
								update(
									rows.filter( ( one ) => one.id !== row.id )
								)
							}
						>
							{ __( 'Remove', 'joos' ) }
						</Button>
					</div>
				);
			} ) }
			<Button
				variant="secondary"
				onClick={ () =>
					update( [
						...rows,
						{ id: nextId(), key: '', value: undefined },
					] )
				}
			>
				{ __( 'Add entry', 'joos' ) }
			</Button>
		</fieldset>
	);
}
