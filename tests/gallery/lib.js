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

/**
 * Reads CSV text with a header line, as WP-CLI writes it, into one object
 * per row, keyed by the header names. Double quotes group a field, which can
 * hold commas and line breaks, and two double quotes in a quoted field are
 * one double quote.
 *
 * @param {string} text CSV text.
 * @return {Object<string, string>[]} Rows.
 */
function parseCsv( text ) {
	const lines = [];
	let fields = [];
	let field = '';
	let quoted = false;

	for ( let index = 0; index < text.length; index++ ) {
		const character = text[ index ];

		if ( quoted ) {
			if ( character === '"' && text[ index + 1 ] === '"' ) {
				field += '"';
				index++;
			} else if ( character === '"' ) {
				quoted = false;
			} else {
				field += character;
			}
		} else if ( character === '"' ) {
			quoted = true;
		} else if ( character === ',' ) {
			fields.push( field );
			field = '';
		} else if ( character === '\n' || character === '\r' ) {
			if ( character === '\r' && text[ index + 1 ] === '\n' ) {
				index++;
			}

			fields.push( field );
			lines.push( fields );
			fields = [];
			field = '';
		} else {
			field += character;
		}
	}

	if ( field || fields.length ) {
		fields.push( field );
		lines.push( fields );
	}

	const [ header = [], ...rows ] = lines.filter( ( line ) => line.length > 1 || line[ 0 ] );

	return rows.map( ( row ) => Object.fromEntries( header.map( ( name, index ) => [ name, row[ index ] ?? '' ] ) ) );
}

/**
 * Returns the IDs of the posts that a `convert --format=csv` report lists
 * as converted.
 *
 * @param {string} csv Report.
 * @return {string[]} Post IDs.
 */
function convertedIds( csv ) {
	return parseCsv( csv )
		.filter( ( row ) => 'converted' === row.status )
		.map( ( row ) => row.ID );
}

/**
 * Counts the rows of a `gallery seed --format=csv` report. A row with ID 0
 * is not a gallery item: it tells that a kind was skipped, such as the
 * projects on a site without Divi's project post type.
 *
 * @param {string} csv Report.
 * @return {{items: number, created: number, skipped: string[]}} Gallery items, items created, and the kinds skipped.
 */
function seedCounts( csv ) {
	const rows = parseCsv( csv );
	const items = rows.filter( ( row ) => Number( row.ID ) > 0 );

	return {
		items: items.length,
		created: items.filter( ( row ) => 'created' === row.status ).length,
		skipped: rows.filter( ( row ) => ! ( Number( row.ID ) > 0 ) ).map( ( row ) => row.kind ),
	};
}

/**
 * Returns the gallery pages that a `convert --format=csv` report lists with
 * cases that the comparison cannot check: a page that `convert` skipped, and
 * a page with modules or block types that no active block plugin supports.
 *
 * @param {string} csv Report.
 * @return {string[]} One line per page, with the reasons.
 */
function conversionGaps( csv ) {
	return parseCsv( csv ).flatMap( ( row ) => {
		const reasons = [];

		if ( 'converted' !== row.status ) {
			reasons.push( row.status );
		}

		if ( row.missing ) {
			reasons.push( `block types not registered: ${ row.missing }` );
		}

		if ( row.fallback ) {
			reasons.push( `modules not converted: ${ row.fallback }` );
		}

		reasons.push( ...( row.notes || '' ).split( '; ' ).filter( ( note ) => / kept: no .* plugin| slides stacked: /.test( note ) ) );

		return reasons.length ? [ `${ row.title || row.ID }: ${ reasons.join( '; ' ) }` ] : [];
	} );
}

module.exports = { parseArgs, splitCommand, fixtureMarkers, parseCsv, convertedIds, seedCounts, conversionGaps };
