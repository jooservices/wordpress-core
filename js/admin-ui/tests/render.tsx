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
