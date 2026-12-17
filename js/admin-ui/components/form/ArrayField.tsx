import { useState } from '@wordpress/element';
import { Button } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import type { Field } from '../../form/schema.ts';
import { Under } from './fieldErrors.tsx';
import { descriptionOf, SchemaField, type FieldProps } from './SchemaField.tsx';

/** One item of the list and the key that tells it apart from the others as they move. */
interface Item {
	readonly id: number;
	readonly value: unknown;
}

let lastId = 0;
const nextId = () => ++lastId;

type ListField = Extract< Field, { kind: 'array' } >;

/**
 * A list, drawn as its items with a way to add one, to move one up or down, and to remove
 * one. An item keeps its own key when it moves, so what has been typed into it moves with
 * it. An optional list with no items is absent and not an empty list.
 *
 * @param props
 * @param props.name
 * @param props.schema
 * @param props.value
 * @param props.onChange
 * @param props.required
 * @param props.field    the classified schema of the list
 */
export function ArrayField( {
	name,
	schema,
	value,
	onChange,
	required,
	field,
}: FieldProps & { field: ListField } ) {
	const [ items, setItems ] = useState< readonly Item[] >( () =>
		( Array.isArray( value ) ? value : [] ).map( ( held ) => ( {
			id: nextId(),
			value: held,
		} ) )
	);
	const help = descriptionOf( schema );

	const update = ( next: readonly Item[] ) => {
		setItems( next );
		onChange(
			next.length === 0 && ! required
				? undefined
				: next.map( ( one ) => one.value )
		);
	};

	// Two neighbours trade places; the keys go with the items.
	const swap = ( at: number, other: number ) =>
		update(
			items.map( ( one, index ) => {
				if ( index === at ) {
					return items[ other ] as Item;
				}

				return index === other ? ( items[ at ] as Item ) : one;
			} )
		);

	const canAdd = field.maxItems === null || items.length < field.maxItems;

	return (
		<fieldset className="joos-core-list">
			<legend>{ required ? `${ name } *` : name }</legend>
			{ help !== undefined && <p>{ help }</p> }
			{ items.map( ( item, index ) => (
				<div className="joos-core-list__item" key={ item.id }>
					<Under segment={ String( index ) }>
						<SchemaField
							name={ sprintf(
								/* translators: %d: the position of an item in a list, from one. */
								__( 'item %d', 'joos' ),
								index + 1
							) }
							schema={ field.itemSchema }
							value={ item.value }
							required
							onChange={ ( held ) =>
								update(
									items.map( ( one ) =>
										one.id === item.id
											? { ...one, value: held }
											: one
									)
								)
							}
						/>
					</Under>
					<Button
						variant="tertiary"
						disabled={ index === 0 }
						onClick={ () => swap( index, index - 1 ) }
					>
						{ __( 'Move up', 'joos' ) }
					</Button>
					<Button
						variant="tertiary"
						disabled={ index === items.length - 1 }
						onClick={ () => swap( index, index + 1 ) }
					>
						{ __( 'Move down', 'joos' ) }
					</Button>
					<Button
						variant="tertiary"
						isDestructive
						disabled={ items.length <= field.minItems }
						onClick={ () =>
							update(
								items.filter( ( one ) => one.id !== item.id )
							)
						}
					>
						{ __( 'Remove', 'joos' ) }
					</Button>
				</div>
			) ) }
			<Button
				variant="secondary"
				disabled={ ! canAdd }
				onClick={ () =>
					update( [ ...items, { id: nextId(), value: undefined } ] )
				}
			>
				{ __( 'Add item', 'joos' ) }
			</Button>
		</fieldset>
	);
}
