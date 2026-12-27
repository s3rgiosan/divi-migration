/**
 * Tests for the theme kit's row columns on tablets and phones
 * (`blocks/columns.css`) and the row padding of `theme.json`. The tests run
 * in a headless browser. Run with `npm run test:kit`. The tests skip when
 * Chromium does not start.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const KIT = path.join( __dirname, '../../kit' );
const CSS = fs.readFileSync( path.join( KIT, 'css/blocks/columns.css' ), 'utf8' );
const ROW_PADDING = JSON.parse( fs.readFileSync( path.join( KIT, 'theme.json' ), 'utf8' ) ).settings.custom.diviCompat.rowPadding;

// The Columns block styles of the block library.
const CORE = `
	body { margin: 0; }
	.wp-block-columns { box-sizing: border-box; display: flex; flex-wrap: wrap !important; align-items: initial !important; }
	@media (min-width: 782px) { .wp-block-columns { flex-wrap: nowrap !important; } }
	@media (max-width: 781px) { .wp-block-columns:not(.is-not-stacked-on-mobile) > .wp-block-column { flex-basis: 100% !important; } }
	@media (min-width: 782px) {
		.wp-block-columns:not(.is-not-stacked-on-mobile) > .wp-block-column { flex-basis: 0; flex-grow: 1; }
		.wp-block-columns:not(.is-not-stacked-on-mobile) > .wp-block-column[style*="flex-basis"] { flex-grow: 0; }
	}
	.wp-block-column { flex-grow: 1; min-width: 0; overflow-wrap: break-word; word-break: break-word; }
`;

const launch = async ( t ) => {
	try {
		return await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message }` );
		return null;
	}
};

const share = ( type ) => {
	const [ part, total ] = type.split( '-' ).map( Number );

	return part / total;
};

const columns = ( types, gap, inner = '' ) =>
	types
		.map( ( type ) => `<div class="wp-block-column is-divi-column-${ type }" style="flex-basis:${ share( type ) * ( 100 + gap ) - gap }%">${ inner }<p>Lorem</p></div>` )
		.join( '' );

const row = ( types, gap = 5.5, inner = '' ) => `<div class="wp-block-columns is-style-row" style="gap:30px ${ gap }%">${ columns( types, gap, inner ) }</div>`;

// The width of each column in percent of the row, one list per line.
const lines = ( page ) =>
	page.evaluate( () => {
		const block = document.querySelector( '.wp-block-columns' );
		const total = block.getBoundingClientRect().width;
		const result = new Map();

		for ( const column of block.children ) {
			const { top, width } = column.getBoundingClientRect();

			result.set( top, [ ...( result.get( top ) || [] ), ( width / total ) * 100 ] );
		}

		return [ ...result.values() ];
	} );

// Browsers round widths to a fraction of a pixel.
const assertLines = ( actual, expected, message ) => {
	assert.deepEqual( actual.map( ( line ) => line.length ), expected.map( ( line ) => line.length ), message );
	actual.flat().forEach( ( width, index ) => assert.ok( Math.abs( width - expected.flat()[ index ] ) < 0.1, `${ message }: ${ JSON.stringify( actual ) }` ) );
};

test( 'narrow columns sit side by side from 480px to 980px', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	const half = 47.25;
	const third = 29.666;
	const cases = [
		[ row( [ '1-2', '1-4', '1-4' ] ), [ [ 100 ], [ half, half ] ] ],
		[ row( [ '1-4', '1-4', '1-2' ] ), [ [ half, half ], [ 100 ] ] ],
		[ row( [ '1-4', '1-4', '1-4', '1-4' ] ), [ [ half, half ], [ half, half ] ] ],
		[ row( [ '1-4', '1-4', '1-4', '1-4' ], 0 ), [ [ 50, 50 ], [ 50, 50 ] ] ],
		[ row( [ '1-5', '1-5', '1-5', '1-5', '1-5' ] ), [ [ half, half ], [ half, half ], [ half ] ] ],
		[ row( [ '3-5', '1-5', '1-5' ] ), [ [ 100 ], [ half, half ] ] ],
		[ row( Array( 6 ).fill( '1-6' ) ), [ Array( 3 ).fill( third ), Array( 3 ).fill( third ) ] ],
		[ row( [ '1-6', '1-6', '1-6', '1-2' ] ), [ Array( 3 ).fill( third ), [ 100 ] ] ],
		[ row( Array( 4 ).fill( '1-6' ) ), [ [ half, half ], [ half, half ] ] ],
		[ `<div class="wp-block-group is-style-row">${ row( [ '1-2', '1-4', '1-4' ] ).replace( ' is-style-row', '' ) }</div>`, [ [ 100 ], [ half, half ] ] ],
		// These rows stack on Divi.
		[ row( [ '1-4', '3-4' ] ), [ [ 100 ], [ 100 ] ] ],
		[ row( [ '1-4', '1-2', '1-4' ] ), [ [ 100 ], [ 100 ], [ 100 ] ] ],
		[ row( [ '1-3', '1-3', '1-3' ] ), [ [ 100 ], [ 100 ], [ 100 ] ] ],
		[ row( [ '1-4', '1-4', '1-2' ], 5.5, '<div class="wp-block-columns is-style-row-inner"></div>' ), [ [ 100 ], [ 100 ], [ 100 ] ] ],
	];

	try {
		const page = await browser.newPage();

		for ( const [ html, expected ] of cases ) {
			await page.setContent( `<!DOCTYPE html><style>${ CORE }</style><style>${ CSS }</style>${ html }` );

			for ( const width of [ 980, 782, 781, 767, 480 ] ) {
				await page.setViewportSize( { width, height: 800 } );
				assertLines( await lines( page ), expected, `${ width }px ${ html }` );
			}

			await page.setViewportSize( { width: 479, height: 800 } );
			assertLines( await lines( page ), expected.flat().map( () => [ 100 ] ), `479px ${ html }` );

			await page.setViewportSize( { width: 981, height: 800 } );
			assert.equal( ( await lines( page ) ).length, 1, `981px ${ html }` );
		}
	} finally {
		await browser.close();
	}
} );

test( 'row padding is 2% of the section below 1350px and 27px from there', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	try {
		const page = await browser.newPage();

		for ( const [ viewport, section, expected ] of [
			[ 981, 1, 19.62 ],
			[ 1200, 0.8, 19.2 ],
			[ 1349, 1, 26.98 ],
			[ 1349, 0.8, 21.584 ],
			[ 1350, 0.8, 27 ],
			[ 1920, 0.5, 27 ],
			[ 1920, 1, 27 ],
		] ) {
			await page.setViewportSize( { width: viewport, height: 800 } );
			await page.setContent( `<!DOCTYPE html><style>:root { --row: ${ ROW_PADDING }; } body { margin: 0; }</style><div style="width:${ section * 100 }%"><div id="row" style="padding-top:var(--row)"></div></div>` );

			const padding = await page.evaluate( () => parseFloat( window.getComputedStyle( document.querySelector( '#row' ) ).paddingTop ) );

			assert.ok( Math.abs( padding - expected ) < 0.05, `${ viewport }px, section ${ section }: ${ padding }` );
		}
	} finally {
		await browser.close();
	}
} );
