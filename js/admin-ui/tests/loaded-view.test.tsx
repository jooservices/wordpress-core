// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { LoadedView } from '../components/LoadedView.tsx';
import type { Loadable } from '../store.ts';
import { draw, type Drawn } from './render.tsx';

const problem = {
	title: 'Forbidden',
	detail: 'The caller may not run this capability.',
	code: 'joos.forbidden',
	status: 403,
	requestId: 'req-1',
	fields: [],
};

describe( 'a read shown on a screen', () => {
	let drawn: Drawn | null = null;

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	test.each( [ 'idle', 'loading' ] as const )(
		'is a spinner while it is %s',
		async ( phase ) => {
			const read: Loadable< string > = {
				phase,
				data: null,
				problem: null,
			};

			drawn = await draw(
				<LoadedView read={ read }>
					{ ( data ) => <p>{ data }</p> }
				</LoadedView>
			);

			expect(
				drawn.container.querySelector( '.components-spinner' )
			).not.toBeNull();
			expect( drawn.container.querySelector( 'p' ) ).toBeNull();
		}
	);

	test( 'draws what it holds once it is ready', async () => {
		const read: Loadable< string > = {
			phase: 'ready',
			data: 'the answer',
			problem: null,
		};

		drawn = await draw(
			<LoadedView read={ read }>
				{ ( data ) => <p>{ data }</p> }
			</LoadedView>
		);

		expect( drawn.container.querySelector( 'p' )?.textContent ).toBe(
			'the answer'
		);
		expect(
			drawn.container.querySelector( '.components-spinner' )
		).toBeNull();
	} );

	test( 'shows the code and the detail of the refusal and never an empty screen', async () => {
		const read: Loadable< string > = {
			phase: 'failed',
			data: null,
			problem,
		};

		drawn = await draw(
			<LoadedView read={ read }>
				{ ( data ) => <p>{ data }</p> }
			</LoadedView>
		);

		const text = drawn.container.textContent ?? '';
		expect( text ).toContain( 'joos.forbidden' );
		expect( text ).toContain( 'The caller may not run this capability.' );
		expect( text ).toContain( 'req-1' );
	} );

	test( 'a read that is ready with nothing in it is not drawn as an answer', async () => {
		// A ready read always holds data; one that does not is a fault of the store, and
		// drawing the children with nothing would be a screen that lies about the site.
		const read: Loadable< string > = {
			phase: 'ready',
			data: null,
			problem: null,
		};

		drawn = await draw(
			<LoadedView read={ read }>
				{ ( data ) => <p>{ data }</p> }
			</LoadedView>
		);

		expect( drawn.container.querySelector( 'p' ) ).toBeNull();
		expect(
			drawn.container.querySelector( '.components-spinner' )
		).not.toBeNull();
	} );
} );
