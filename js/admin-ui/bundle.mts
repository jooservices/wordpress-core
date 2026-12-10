/**
 * What must be true of the built bundle, read from what the build itself reported.
 *
 * Core is MIT and the WordPress packages are GPL, and WordPress already loads them as
 * wp.* globals, so the bundle has to leave their source out and name them in the manifest
 * for WordPress to load. A review cannot see that in minified output, so the build is
 * asked for its module list and the manifest is read, and either one failing is a
 * violation that names what it found.
 */

/** The handles of the WordPress packages the application imports. They must be loaded, not bundled. */
const REQUIRED_HANDLES = [ 'wp-components', 'wp-data' ] as const;

/** Packages whose source must never be inside the bundle: WordPress or the page provides them. */
const FORBIDDEN_SOURCE = /node_modules\/(@wordpress\/|react(-dom)?\/)/;

interface StatModule {
	readonly name?: unknown;
	readonly modules?: unknown;
}

/**
 * The handles the manifest of a build lists as dependencies of the script.
 * @param manifest
 */
export function dependenciesOf( manifest: string ): readonly string[] {
	return [
		...manifest.matchAll( /'dependencies'\s*=>\s*array\(([^)]*)\)/gs ),
	].flatMap( ( list ) =>
		[
			...list
				.slice( 1 )
				.join( '' )
				.matchAll( /'([^']+)'/g ),
		].map( ( handle ) => handle.slice( 1 ).join( '' ) )
	);
}

/**
 * Every way the bundle breaks the promise, each as a sentence; none when it keeps it.
 *
 * @param stats    the module statistics webpack wrote for the build
 * @param manifest the contents of index.asset.php
 */
export function bundleViolations(
	stats: unknown,
	manifest: string
): readonly string[] {
	const names = moduleNames( stats );

	if ( names.length === 0 ) {
		// Judging an empty list would let every package look absent, which is the green a
		// broken build would give.
		return [
			'The build statistics list no modules, so nothing could be checked.',
		];
	}

	const handles = dependenciesOf( manifest );

	return [
		...names
			.filter( ( name ) => FORBIDDEN_SOURCE.test( name ) )
			.map(
				( name ) =>
					`The bundle contains the source of a package WordPress provides: ${ name }`
			),
		...REQUIRED_HANDLES.filter(
			( handle ) => ! handles.includes( handle )
		).map(
			( handle ) =>
				`The manifest does not name ${ handle } among its dependencies.`
		),
	];
}

/**
 * The name of every module in the statistics, including the ones nested inside a concatenation.
 * @param stats
 */
function moduleNames( stats: unknown ): readonly string[] {
	if ( stats === null || typeof stats !== 'object' ) {
		return [];
	}

	const modules = ( stats as StatModule ).modules;

	if ( ! Array.isArray( modules ) ) {
		return [];
	}

	return modules
		.flatMap( ( one: StatModule ) => [
			text( one.name ),
			...moduleNames( one ),
		] )
		.filter( ( name ) => name !== '' );
}

function text( value: unknown ): string {
	return typeof value === 'string' ? value : '';
}
