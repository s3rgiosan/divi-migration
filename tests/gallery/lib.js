/**
 * Helpers shared by the gallery probe and diff scripts.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );

/**
 * Folder of the gallery fixtures.
 */
const FIXTURES = path.resolve( __dirname, '../../gallery/fixtures' );

/**
 * Reads `--name=value` and `--flag` options, and the other words as
 * positional arguments under `_`.
 *
 * @param {string[]} argv Command-line words.
 * @return {Object} Options keyed by name, with the positional arguments in `_`.
 */
function parseArgs( argv ) {
	const args = { _: [] };

	for ( const word of argv ) {
		const match = word.match( /^--([^=]+)(?:=(.*))?$/s );

		if ( match ) {
			args[ match[ 1 ] ] = undefined === match[ 2 ] ? true : match[ 2 ];
		} else {
			args._.push( word );
		}
	}

	return args;
}

/**
 * Returns the marker classes of each gallery page, in fixture order, keyed
 * by page name.
 *
 * @return {Object<string, string[]>} Marker classes keyed by page name.
 */
function fixtureMarkers() {
	const markers = {};

	for ( const file of fs.readdirSync( FIXTURES ).sort() ) {
		if ( ! /^[a-z0-9-]+\.txt$/.test( file ) ) {
			continue;
		}

		const content = fs.readFileSync( path.join( FIXTURES, file ), 'utf8' );

		markers[ file.slice( 0, -4 ) ] = [ ...content.matchAll( /module_class="(dmg-[a-z0-9-]+)"/g ) ].map(
			( match ) => match[ 1 ]
		);
	}

	return markers;
}

module.exports = { parseArgs, fixtureMarkers };
