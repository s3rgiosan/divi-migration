/**
 * Helpers shared by the gallery scripts.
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
 * Splits a command line into words. Single and double quotes group words,
 * and a backslash escapes the next character. No shell runs the words.
 *
 * @param {string} line Command line.
 * @return {string[]} Words.
 */
function splitCommand( line ) {
	const words = [];
	let word = '';
	let quote = '';
	let started = false;

	for ( let index = 0; index < line.length; index++ ) {
		const character = line[ index ];

		if ( character === '\\' && quote !== "'" && index + 1 < line.length ) {
			word += line[ ++index ];
			started = true;
		} else if ( quote ) {
			if ( character === quote ) {
				quote = '';
			} else {
				word += character;
			}
		} else if ( character === '"' || character === "'" ) {
			quote = character;
			started = true;
		} else if ( /\s/.test( character ) ) {
			if ( started ) {
				words.push( word );
				word = '';
				started = false;
			}
		} else {
			word += character;
			started = true;
		}
	}

	if ( started ) {
		words.push( word );
	}

	return words;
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

module.exports = { parseArgs, splitCommand, fixtureMarkers };
