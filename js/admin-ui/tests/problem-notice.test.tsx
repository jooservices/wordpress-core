// @vitest-environment jsdom

import { afterEach, describe, expect, test } from 'vitest';
import { ProblemNotice } from '../components/ProblemNotice.tsx';
import { draw, type Drawn } from './render.tsx';

describe( 'a refusal on a screen', () => {
	let drawn: Drawn | null = null;

	afterEach( async () => {
		await drawn?.unmount();
		drawn = null;
	} );

	test( 'shows what Core answered: the title, the detail, the code and the request', async () => {
		drawn = await draw(
			<ProblemNotice
				problem={ {
					title: 'Forbidden',
					detail: 'The caller may not run this capability.',
					code: 'joos.forbidden',
					status: 403,
					requestId: 'req-7',
					fields: [],
				} }
			/>
		);

		const text = drawn.container.textContent ?? '';
		expect( text ).toContain( 'Forbidden' );
		expect( text ).toContain( 'The caller may not run this capability.' );
		expect( text ).toContain( 'joos.forbidden' );
		expect( text ).toContain( 'req-7' );
		expect( drawn.container.querySelector( '.is-error' ) ).not.toBeNull();
		expect( drawn.container.querySelector( 'ul' ) ).toBeNull();
	} );

	test( 'lists each refused field with its reason', async () => {
		drawn = await draw(
			<ProblemNotice
				problem={ {
					title: 'Validation failed',
					detail: 'The input does not match the schema.',
					code: 'joos.validation_failed',
					status: 422,
					requestId: null,
					fields: [
						{ path: '/key', message: 'The key is not allowed.' },
						{ path: '/value', message: 'The value is too long.' },
					],
				} }
			/>
		);

		const items = [ ...drawn.container.querySelectorAll( 'li' ) ].map(
			( item ) => item.textContent
		);
		expect( items ).toEqual( [
			'/key The key is not allowed.',
			'/value The value is too long.',
		] );
		// A refusal that never reached Core has no request to quote, so none is invented.
		expect( drawn.container.textContent ).not.toContain( 'Request' );
	} );
} );
