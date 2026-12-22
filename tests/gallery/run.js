#!/usr/bin/env node
/**
 * Runs the whole module gallery check in one command: seeds the gallery on
 * the Divi site (source), captures it, converts the gallery pages on the
 * converted copy (target), captures them, and prints the differences per
 * module case, width, element and property (see `diff.js`).
 *
 * Two sites: the source has Divi active, and the target has the block theme
 * active and the same plugin version. When the target was copied from the
 * source after a seed, its gallery pages are Divi content, and `convert`
 * converts them; otherwise the target gets its own seed first.
 *
 * One site: give the same URL and WP-CLI command for both, and the block
 * theme with `--theme`. The source capture runs with the active theme (Divi),
 * then the command activates the block theme, converts and captures the
 * target. At the end it restores the gallery pages (`reset`) and the theme
 * that was active, so the next run starts from Divi content again.
 *
 * Usage:
 *   node tests/gallery/run.js --source=<URL> --source-wp="<command>"
 *     [--target=<URL>] [--target-wp="<command>"] [--theme=<slug>]
 *     [--map=<file>] [--out=gallery-run] [--skip-source]
 *     [probe options] [diff options]
 *
 * - `--source`, `--target`: home URLs. The target defaults to the source.
 * - `--source-wp`, `--target-wp`: the command that runs WP-CLI on each site,
 *   such as `wp --path=/var/www/html` or `wp @staging`. No shell runs it:
 *   quotes group words. The target defaults to the source command.
 * - `--theme`: the block theme to activate for the target on one site.
 * - `--map`: the migration map that `convert` reads, as a path on the target.
 * - `--out`: folder for `source.json`, `target.json` and `diff.md`/`diff.json`.
 * - `--skip-source`: reuse `<out>/source.json`; the source does not change.
 * - Probe options: `--widths`, `--pages`, `--hide`, `--auth`, `--concurrency`, `--timeout`.
 * - Diff options: `--tolerance`, `--box-tolerance`, `--ignore` (and `--pages`).
 *
 * Exit code: the exit code of `diff.js` (0 when the captures match, 1 when
 * they differ), or 2 when a step fails.
 */
const { execFileSync, spawnSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { parseArgs, splitCommand } = require( './lib' );

const PROBE_OPTIONS = [ 'widths', 'pages', 'hide', 'auth', 'concurrency', 'timeout' ];
const DIFF_OPTIONS = [ 'tolerance', 'box-tolerance', 'ignore', 'pages' ];

/**
 * Returns the `--name=value` words of the options that a script takes.
 *
 * @param {Object}   args  Parsed options.
 * @param {string[]} names Option names.
 * @return {string[]} Words.
 */
function passOn( args, names ) {
	return names.filter( ( name ) => undefined !== args[ name ] ).map( ( name ) => `--${ name }=${ args[ name ] }` );
}

/**
 * Runs WP-CLI on a site and returns its output.
 *
 * @param {string[]} command WP-CLI command words.
 * @param {string[]} args    Arguments after the command.
 * @return {string} Standard output, trimmed.
 */
function wp( command, args ) {
	const [ program, ...words ] = command;

	return execFileSync( program, [ ...words, ...args ], {
		encoding: 'utf8',
		maxBuffer: 64 * 1024 * 1024,
		stdio: [ 'ignore', 'pipe', 'inherit' ],
	} ).trim();
}

/**
 * Runs a gallery script with Node and returns its exit code.
 *
 * @param {string}   script Script file name in this folder.
 * @param {string[]} args   Arguments.
 * @return {number} Exit code.
 */
function node( script, args ) {
	const result = spawnSync( process.execPath, [ path.join( __dirname, script ), ...args ], { stdio: 'inherit' } );

	return null === result.status ? 2 : result.status;
}

/**
 * Runs a step and prints its name and duration.
 *
 * @param {string}   name     Step name.
 * @param {Function} callback Step callback.
 * @return {*} The callback's result.
 */
function step( name, callback ) {
	const started = Date.now();

	process.stdout.write( `\n== ${ name }\n` );

	const result = callback();

	process.stdout.write( `== ${ name }: ${ Math.round( ( Date.now() - started ) / 1000 ) }s\n` );

	return result;
}

/**
 * Seeds the gallery on a site and prints the number of items.
 *
 * @param {string[]} command WP-CLI command words.
 * @return {void}
 */
function seed( command ) {
	const rows = wp( command, [ 'divi-migration', 'gallery', 'seed', '--format=csv' ] ).split( '\n' ).slice( 1 );

	process.stdout.write( `${ rows.length } gallery items, ${ rows.filter( ( row ) => row.includes( ',created,' ) ).length } created\n` );
}

/**
 * Returns the IDs of the gallery pages on a site.
 *
 * @param {string[]} command WP-CLI command words.
 * @return {string[]} Post IDs.
 */
function galleryPages( command ) {
	return wp( command, [ 'divi-migration', 'gallery', 'list', '--kind=page', '--format=ids' ] ).split( /\s+/ ).filter( Boolean );
}

function main() {
	const args = parseArgs( process.argv.slice( 2 ) );

	if ( ! args.source || ! args[ 'source-wp' ] ) {
		process.stderr.write(
			'Usage: node tests/gallery/run.js --source=<URL> --source-wp="<command>" [--target=<URL>] [--target-wp="<command>"] [--theme=<slug>] [--map=<file>] [--out=gallery-run] [--skip-source] [probe and diff options]\n'
		);
		process.exit( 2 );
	}

	const source = { url: args.source, wp: splitCommand( args[ 'source-wp' ] ) };
	const target = { url: args.target || args.source, wp: splitCommand( args[ 'target-wp' ] || args[ 'source-wp' ] ) };
	const oneSite = source.url === target.url && source.wp.join( ' ' ) === target.wp.join( ' ' );
	const out = args.out || 'gallery-run';
	const files = {
		source: path.join( out, 'source.json' ),
		target: path.join( out, 'target.json' ),
		diff: path.join( out, 'diff' ),
	};

	if ( oneSite && ! args.theme ) {
		process.stderr.write( 'On one site, pass the block theme with --theme=<slug>.\n' );
		process.exit( 2 );
	}

	if ( args[ 'skip-source' ] && ! fs.existsSync( files.source ) ) {
		process.stderr.write( `--skip-source needs a capture at ${ files.source }.\n` );
		process.exit( 2 );
	}

	fs.mkdirSync( out, { recursive: true } );

	const started = Date.now();
	const probe = passOn( args, PROBE_OPTIONS );
	let original = '';

	if ( oneSite ) {
		try {
			original = wp( source.wp, [ 'option', 'get', 'stylesheet' ] );
		} catch ( error ) {
			process.stderr.write( `The active theme could not be read: ${ error.message.split( '\n' )[ 0 ] }\n` );
			process.exit( 2 );
		}
	}

	let pages = [];
	let code = 2;

	if ( oneSite && original === args.theme ) {
		process.stderr.write( `The block theme ${ args.theme } is active. Activate the Divi theme, and restore converted gallery pages with \`wp divi-migration reset\`.\n` );
		process.exit( 2 );
	}

	try {
		if ( ! args[ 'skip-source' ] ) {
			step( 'Seed the source', () => seed( source.wp ) );

			if ( 0 !== step( 'Capture the source', () => node( 'probe.js', [ `--url=${ source.url }`, `--out=${ files.source }`, ...probe ] ) ) ) {
				throw new Error( 'The source capture failed.' );
			}
		}

		if ( oneSite ) {
			step( `Activate ${ args.theme }`, () => wp( target.wp, [ 'theme', 'activate', args.theme ] ) );
		} else {
			step( 'Seed the target', () => seed( target.wp ) );
		}

		pages = galleryPages( target.wp );

		step( 'Convert the gallery pages', () => {
			const output = wp( target.wp, [ 'divi-migration', 'convert', ...pages, ...( args.map ? [ `--map=${ args.map }` ] : [] ), '--format=csv' ] );

			fs.writeFileSync( path.join( out, 'convert.csv' ), output + '\n' );
			process.stdout.write( `${ pages.length } pages; report: ${ path.join( out, 'convert.csv' ) }\n` );
		} );

		if ( 0 !== step( 'Capture the target', () => node( 'probe.js', [ `--url=${ target.url }`, `--out=${ files.target }`, ...probe ] ) ) ) {
			throw new Error( 'The target capture failed.' );
		}

		code = step( 'Compare', () => node( 'diff.js', [ files.source, files.target, `--out=${ files.diff }`, ...passOn( args, DIFF_OPTIONS ) ] ) );
	} catch ( error ) {
		process.stderr.write( `${ error.message }\n` );
		code = 2;
	} finally {
		if ( oneSite ) {
			try {
				step( 'Restore the source', () => {
					if ( original ) {
						wp( source.wp, [ 'theme', 'activate', original ] );
					}

					if ( pages.length ) {
						wp( source.wp, [ 'divi-migration', 'reset', ...pages, '--force' ] );
					}
				} );
			} catch ( error ) {
				process.stderr.write( `The source was not restored: ${ error.message }\n` );
				code = 2;
			}
		}
	}

	process.stdout.write( `\nGallery run finished in ${ Math.round( ( Date.now() - started ) / 1000 ) }s with exit code ${ code }. Reports: ${ files.diff }.md, ${ files.diff }.json\n` );
	process.exit( code );
}

main();
