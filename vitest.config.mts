import { defineConfig } from 'vitest/config';

/**
 * How the admin application is tested.
 *
 * The logic is plain TypeScript and the screens render in jsdom with the real WordPress
 * packages, so a test of a component is a test of the component and not of a mock of it.
 * Coverage is held per file at every measure, because a total hides a file nobody tests.
 */
export default defineConfig( {
	test: {
		include: [ 'js/admin-ui/tests/**/*.test.{ts,tsx,mts}' ],
		environment: 'node',
		coverage: {
			provider: 'v8',
			include: [ 'js/admin-ui/**/*.{ts,tsx,mts}' ],
			exclude: [ 'js/admin-ui/tests/**' ],
			reporter: [ 'text' ],
			thresholds: {
				perFile: true,
				lines: 100,
				branches: 100,
				functions: 100,
				statements: 100,
			},
		},
	},
} );
