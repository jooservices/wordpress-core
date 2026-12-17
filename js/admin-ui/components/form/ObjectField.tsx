import type { Member } from '../../form/schema.ts';
import { Under } from './fieldErrors.tsx';
import { descriptionOf, SchemaField, type FieldProps } from './SchemaField.tsx';

/**
 * An object whose members the schema names, drawn as a group with a field for each.
 *
 * A member left unset is absent from the object and not null, and an optional object whose
 * members are all unset is absent too: sending `{}` for a group nobody filled in would say
 * something the person did not.
 *
 * @param props
 * @param props.name
 * @param props.schema
 * @param props.value
 * @param props.onChange
 * @param props.required
 * @param props.members  the members the schema names
 */
export function ObjectField( {
	name,
	schema,
	value,
	onChange,
	required,
	members,
}: FieldProps & { members: readonly Member[] } ) {
	const current =
		value !== null && typeof value === 'object' && ! Array.isArray( value )
			? ( value as Record< string, unknown > )
			: {};
	const help = descriptionOf( schema );

	const change = ( member: string, next: unknown ) => {
		const updated = { ...current, [ member ]: next };

		if ( next === undefined ) {
			delete updated[ member ];
		}

		onChange(
			Object.keys( updated ).length === 0 && ! required
				? undefined
				: updated
		);
	};

	return (
		<fieldset className="joos-core-group">
			<legend>{ required ? `${ name } *` : name }</legend>
			{ help !== undefined && <p>{ help }</p> }
			{ members.map( ( member ) => (
				<Under key={ member.name } segment={ member.name }>
					<SchemaField
						name={ member.name }
						schema={ member.schema }
						value={ current[ member.name ] }
						required={ member.required }
						onChange={ ( next ) => change( member.name, next ) }
					/>
				</Under>
			) ) }
		</fieldset>
	);
}
