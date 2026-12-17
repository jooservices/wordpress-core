import { classify, type Schema } from '../../form/schema.ts';
import { ArrayField } from './ArrayField.tsx';
import { JsonField } from './JsonField.tsx';
import { MapField } from './MapField.tsx';
import { ObjectField } from './ObjectField.tsx';
import { ScalarField } from './ScalarField.tsx';
import { FieldErrors } from './fieldErrors.tsx';
import { VariantField } from './VariantField.tsx';

/** What every field of the form is given. */
export interface FieldProps {
	/** The name of the member, shown as its label. */
	readonly name: string;
	readonly schema: Schema;
	/** What the field holds, or undefined when it is unset. */
	readonly value: unknown;
	/** Called with the new value, or undefined when the person emptied the field. */
	readonly onChange: ( value: unknown ) => void;
	/** Whether the schema requires the member to be present. */
	readonly required: boolean;
}

/**
 * The text of the description a schema gives, shown under its field.
 *
 * @param schema the schema of the field
 */
export function descriptionOf( schema: Schema ): string | undefined {
	return typeof schema === 'object' && typeof schema.description === 'string'
		? schema.description
		: undefined;
}

/**
 * Draws the field a schema describes, whatever it is: a scalar, a choice, a group of
 * members, a list, a map, a choice between alternatives, or a JSON field for what the
 * schema does not constrain. It is the one place that decides which, so the screens that
 * use a form never do.
 *
 * @param props the field's name, schema, value and how it changes
 */
export function SchemaField( props: FieldProps ) {
	return (
		<>
			<FieldBody { ...props } />
			<FieldErrors />
		</>
	);
}

/**
 * The control of a field and nothing beside it. A choice between alternatives draws the
 * one chosen through this, because the errors of the place belong to the choice as a
 * whole and are shown once.
 *
 * @param props the field's name, schema, value and how it changes
 */
export function FieldBody( props: FieldProps ) {
	const field = classify( props.schema );

	switch ( field.kind ) {
		case 'object':
			return <ObjectField { ...props } members={ field.members } />;
		case 'array':
			return <ArrayField { ...props } field={ field } />;
		case 'map':
			return <MapField { ...props } valueSchema={ field.valueSchema } />;
		case 'variant':
			return (
				<VariantField
					{ ...props }
					alternatives={ field.alternatives }
				/>
			);
		case 'json':
			return <JsonField { ...props } />;
		default:
			return <ScalarField { ...props } field={ field } />;
	}
}
