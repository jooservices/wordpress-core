// @vitest-environment jsdom

import { afterEach, expect, test, vi } from 'vitest';

afterEach( () => {
	vi.resetModules();
	vi.doUnmock( '../start.tsx' );
	delete window.joosCoreAdmin;
} );

test( 'the entry hands the page its configuration to the application and nothing else', async () => {
	const start = vi.fn();
	vi.doMock( '../start.tsx', () => ( { start } ) );
	window.joosCoreAdmin = {
		restUrl: 'https://example.test/wp-json/',
		nonce: 'n',
	};

	await import( '../index.tsx' );

	expect( start ).toHaveBeenCalledTimes( 1 );
	expect( start ).toHaveBeenCalledWith( window.joosCoreAdmin );
} );
