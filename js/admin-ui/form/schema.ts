/**
 * What a JSON Schema asks a form to draw, and the payload the form answers.
 *
 * Every capability carries the schema of its input, so a form is read off that schema and a
 * capability becomes runnable the moment it is registered. Only what the schemas Core ships
 * actually use is understood, which is a deliberate limit: a keyword the form does not know
 * is left to the validator, and a type it does not know is a JSON field, where the person
 * writes the value, and never a guess at what was meant.
 */

/** A JSON Schema: an object of keywords, or a boolean. */
export type Schema = boolean | { readonly [ keyword: string ]: unknown };

/** One named member of an object, with whether the schema requires it. */
export interface Member {
	readonly name: string;
	readonly schema: Schema;
	readonly required: boolean;
}

/** What to draw for a schema. */
export type Field =
	| {
			readonly kind: 'string';
			readonly minLength?: number;
			readonly maxLength?: number;
			readonly pattern?: string;
	  }
	| {
			readonly kind: 'integer' | 'number';
			readonly minimum?: number;
			readonly maximum?: number;
	  }
	| { readonly kind: 'boolean' }
	| { readonly kind: 'null' }
	| { readonly kind: 'enum'; readonly options: readonly unknown[] }
	| { readonly kind: 'object'; readonly members: readonly Member[] }
	| { readonly kind: 'map'; readonly valueSchema: Schema }
	| {
			readonly kind: 'array';
			readonly itemSchema: Schema;
			readonly minItems: number;
			readonly maxItems: number | null;
	  }
	| { readonly kind: 'variant'; readonly alternatives: readonly Schema[] }
	| { readonly kind: 'json' };

type Keywords = { readonly [ keyword: string ]: unknown };

/**
 * The number a keyword holds, or nothing when it holds anything else.
 * @param keywords
 * @param name
 */
function numberOf( keywords: Keywords, name: string ): number | undefined {
	const value = keywords[ name ];

	return typeof value === 'number' ? value : undefined;
}

/**
 * The keywords of a bound, each present only when the schema gives it.
 * @param keywords
 * @param names
 */
function bounds( keywords: Keywords, names: readonly string[] ) {
	return Object.fromEntries(
		names.flatMap( ( name ) => {
			const value = keywords[ name ];

			return value === undefined ? [] : [ [ name, value ] ];
		} )
	);
}

/**
 * The schema a keyword holds, or true when it holds none: anything goes.
 * @param value
 */
function schemaOf( value: unknown ): Schema {
	return typeof value === 'boolean' ||
		( value !== null &&
			typeof value === 'object' &&
			! Array.isArray( value ) )
		? ( value as Schema )
		: true;
}

/**
 * The members of an object schema, in the order the schema lists them.
 * @param keywords
 */
function membersOf( keywords: Keywords ): readonly Member[] {
	const properties = keywords.properties;
	const required = Array.isArray( keywords.required )
		? keywords.required
		: [];

	if ( properties === null || typeof properties !== 'object' ) {
		return [];
	}

	return Object.entries( properties ).map( ( [ name, schema ] ) => ( {
		name,
		schema: schemaOf( schema ),
		required: required.includes( name ),
	} ) );
}

/**
 * Whether a branch of anyOf constrains nothing but which members are required.
 *
 * @param branch one entry of an anyOf
 */
function onlyRequires( branch: unknown ): boolean {
	return (
		branch !== null &&
		typeof branch === 'object' &&
		Object.keys( branch ).every( ( key ) =>
			[ 'required', 'title', 'description' ].includes( key )
		)
	);
}

/**
 * What to draw for a schema.
 *
 * @param schema the schema of a value
 */
export function classify( schema: Schema ): Field {
	if ( typeof schema === 'boolean' ) {
		return { kind: 'json' };
	}

	if ( Array.isArray( schema.anyOf ) && schema.anyOf.length > 0 ) {
		// A branch that only says which members must be present is no alternative to
		// draw: the object is the same object whichever branch holds. Those schemas are
		// drawn from the rest of the schema, and the branches are for the validator.
		if ( schema.anyOf.every( onlyRequires ) ) {
			const { anyOf: _branches, ...rest } = schema;

			return classify( rest );
		}

		return {
			kind: 'variant',
			alternatives: schema.anyOf.map( schemaOf ),
		};
	}

	if ( Array.isArray( schema.type ) ) {
		// Several types are several alternatives, each the same schema with one type, so the
		// bounds and the description that sit beside them stay with every one.
		return schema.type.length === 1
			? classify( { ...schema, type: schema.type[ 0 ] } )
			: {
					kind: 'variant',
					alternatives: schema.type.map( ( type ) => ( {
						...schema,
						type,
					} ) ),
				};
	}

	if ( Array.isArray( schema.enum ) ) {
		return { kind: 'enum', options: schema.enum };
	}

	switch ( schema.type ) {
		case 'string':
			return {
				kind: 'string',
				...bounds( schema, [ 'minLength', 'maxLength', 'pattern' ] ),
			};
		case 'integer':
		case 'number':
			return {
				kind: schema.type,
				...bounds( schema, [ 'minimum', 'maximum' ] ),
			};
		case 'boolean':
		case 'null':
			return { kind: schema.type };
		case 'object':
			return classifyObject( schema );
		case 'array':
			return {
				kind: 'array',
				itemSchema: schemaOf( schema.items ),
				minItems: numberOf( schema, 'minItems' ) ?? 0,
				maxItems: numberOf( schema, 'maxItems' ) ?? null,
			};
		default:
			return { kind: 'json' };
	}
}

/**
 * An object is a group when the schema names its members and a map when it does not.
 * @param schema
 */
function classifyObject( schema: Keywords ): Field {
	const members = membersOf( schema );

	if ( members.length > 0 || schema.additionalProperties === false ) {
		return { kind: 'object', members };
	}

	return {
		kind: 'map',
		valueSchema: schemaOf( schema.additionalProperties ),
	};
}

/**
 * The value a form answers, as it would be sent.
 *
 * A member the person left unset is absent, not null: null is a value, and sending it for
 * a member nobody filled in would say something the person did not. An item of a list has
 * no absent form, so one left unset is null, exactly as JSON writes it.
 *
 * @param value what the form holds
 */
export function payloadOf( value: unknown ): unknown {
	if ( Array.isArray( value ) ) {
		return value.map( ( item ) =>
			item === undefined ? null : payloadOf( item )
		);
	}

	if ( value !== null && typeof value === 'object' ) {
		return Object.fromEntries(
			Object.entries( value )
				.filter( ( [ , member ] ) => member !== undefined )
				.map( ( [ name, member ] ) => [ name, payloadOf( member ) ] )
		);
	}

	return value;
}
