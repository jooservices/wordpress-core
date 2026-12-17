import { createContext, useContext } from '@wordpress/element';
import type { ReactNode } from 'react';
import { pointerToken } from '../../form/pointer.ts';

/** What is wrong, by the JSON Pointer of the place it is wrong at. */
export type FieldErrorMap = Readonly< Record< string, readonly string[] > >;

const ErrorsContext = createContext< FieldErrorMap >( {} );
const PathContext = createContext( '' );

/** Hands the errors of a payload to every field beneath it. */
export const FieldErrorsProvider = ErrorsContext.Provider;

/**
 * Says that the fields beneath are the member, or the item, with this name or position of
 * the value above, so each knows the pointer it is reported at without being told.
 *
 * @param props
 * @param props.segment  the name or position of what is beneath
 * @param props.children the field
 */
export function Under( {
	segment,
	children,
}: {
	segment: string;
	children: ReactNode;
} ) {
	const base = useContext( PathContext );

	return (
		<PathContext.Provider
			value={ `${ base }/${ pointerToken( segment ) }` }
		>
			{ children }
		</PathContext.Provider>
	);
}

/**
 * What is wrong at this field, shown against it. A field nobody reported draws nothing.
 */
export function FieldErrors() {
	const messages = useContext( ErrorsContext )[ useContext( PathContext ) ];

	if ( messages === undefined ) {
		return null;
	}

	return (
		<div className="joos-core-field-errors">
			{ messages.map( ( message ) => (
				<p className="joos-core-field-error" key={ message }>
					{ message }
				</p>
			) ) }
		</div>
	);
}
