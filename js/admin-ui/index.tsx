import { start } from './start.tsx';

declare global {
	interface Window {
		joosCoreAdmin?: unknown;
	}
}

// The PHP side leaves the configuration in this global and an element to mount into.
start( window.joosCoreAdmin );
