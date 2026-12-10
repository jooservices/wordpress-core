/**
 * Reads the statistics and the manifest of a finished build and fails when the bundle
 * breaks the promise bundle.mts describes. tools/check-admin-bundle runs it after the build.
 */

import { readFileSync } from 'node:fs';
import { bundleViolations } from '../js/admin-ui/bundle.mts';

const [ statsFile, manifestFile ] = process.argv.slice( 2 );

if ( statsFile === undefined || manifestFile === undefined ) {
	process.stderr.write( 'usage: check-admin-bundle.mjs <stats.json> <index.asset.php>\n' );
	process.exit( 2 );
}

const violations = bundleViolations(
	JSON.parse( readFileSync( statsFile, 'utf8' ) ),
	readFileSync( manifestFile, 'utf8' )
);

if ( violations.length > 0 ) {
	process.stderr.write( violations.join( '\n' ) + '\n' );
	process.exit( 1 );
}

process.stdout.write( 'check-admin-bundle: PASS (no @wordpress or react source in the bundle; wp-components and wp-data are named)\n' );
