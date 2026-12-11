import { act } from 'react';
import { createRoot } from '@wordpress/element';
import type { ReactNode } from 'react';

declare global {
	// React asks for this flag before it lets a test flush its updates.
	var IS_REACT_ACT_ENVIRONMENT: boolean;
}

/** What a test gets back from drawing something. */
export interface Drawn {
	readonly container: HTMLElement;
	readonly unmount: () => Promise< void >;
}

/**
 * Draws a tree into a fresh element of the page and waits for everything it started to
 * settle, so a test reads the page as a person would after it has finished loading.
 * @param ui
 */
export async function draw( ui: ReactNode ): Promise< Drawn > {
	globalThis.IS_REACT_ACT_ENVIRONMENT = true;
	const container = document.createElement( 'div' );
	document.body.append( container );
	const root = createRoot( container );

	await act( async () => {
		root.render( ui );
	} );
	await settle();

	return {
		container,
		unmount: async () => {
			await act( async () => root.unmount() );
			container.remove();
		},
	};
}

/** Lets the reads a render started finish and the store tell the components about them. */
export async function settle(): Promise< void > {
	for ( let turn = 0; turn < 5; turn++ ) {
		await act( async () => {
			await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
		} );
	}
}

/**
 * Types into a field the way a person does, so a controlled input hears it: the value is
 * set through the element's own setter and an input event is dispatched, which is what
 * React listens for.
 *
 * @param field the input to type into
 * @param text  what to type
 */
export async function type(
	field: HTMLInputElement | HTMLTextAreaElement,
	text: string
): Promise< void > {
	const setter = Object.getOwnPropertyDescriptor(
		Object.getPrototypeOf( field ),
		'value'
	)?.set;

	await act( async () => {
		setter?.call( field, text );
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
}

/**
 * Clicks an element and lets what the click started settle.
 *
 * @param element what to click
 */
export async function click( element: Element | null ): Promise< void > {
	await act( async () => {
		( element as HTMLElement | null )?.click();
	} );
	await settle();
}

/**
 * Picks an option of a select the way a person does, so a controlled select hears it.
 *
 * @param field  the select
 * @param option the value of the option to pick
 */
export async function choose(
	field: HTMLSelectElement,
	option: string
): Promise< void > {
	const setter = Object.getOwnPropertyDescriptor(
		HTMLSelectElement.prototype,
		'value'
	)?.set;

	await act( async () => {
		setter?.call( field, option );
		field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	} );
}
