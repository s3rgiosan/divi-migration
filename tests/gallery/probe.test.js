/**
 * Tests for the text parts that `probe.js` records, in a headless browser.
 * Run with `npm run test:gallery`. The test skips when Chromium does not start.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { chromium } = require( '@playwright/test' );
const { collect, PROPERTIES, ROLES, PARTS_PER_ROLE, TEXT_CONTAINERS } = require( './probe' );
const { compare } = require( './diff' );

const HTML = `<!DOCTYPE html>
<style>body { margin: 0; font: 14px/20px sans-serif; } .dmg-example { width: 400px; padding: 10px; } .box { padding: 8px; background: #112233; }</style>
<div class="dmg-example">
	<p>Lorem ipsum.</p>
	<div class="box"><img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" width="20" height="20"> Loose <strong>text</strong> here<p>Example caption</p></div>
	<figure><img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" width="20" height="20"><figcaption>Figure caption</figcaption></figure>
	<div><a href="https://example.com/">Link only</a></div>
</div>`;

/**
 * Collects the cases of HTML in a new page.
 *
 * @param {Object} browser Browser.
 * @param {string} html    HTML.
 * @return {Promise<Object>} Cases keyed by marker class.
 */
async function cases( browser, html ) {
	const page = await browser.newPage( { viewport: { width: 800, height: 600 } } );

	try {
		await page.setContent( html );

		return await page.evaluate( collect, { properties: PROPERTIES, roles: ROLES, perRole: PARTS_PER_ROLE, containers: TEXT_CONTAINERS } );
	} finally {
		await page.close();
	}
}

/**
 * Starts Chromium, or skips the test when it does not start.
 *
 * @param {Object} t Test context.
 * @return {Promise<Object|null>} Browser, or null.
 */
async function launch( t ) {
	try {
		return await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message.split( '\n' )[ 0 ] }` );
		return null;
	}
}

test( 'text parts hold paragraphs, figure captions and loose text, in document order', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	try {
		const parts = ( await cases( browser, HTML ) )[ 'dmg-example' ].parts;
		const texts = Object.entries( parts )
			.filter( ( [ label ] ) => label.startsWith( 'text#' ) )
			.map( ( [ label, item ] ) => [ label, item.tag, item.text ] );

		assert.deepEqual( texts, [
			[ 'text#1', 'p', 'Lorem ipsum.' ],
			[ 'text#2', '#text', 'Loose text here' ],
			[ 'text#3', 'p', 'Example caption' ],
			[ 'text#4', 'figcaption', 'Figure caption' ],
		] );

		// The loose text has the anonymous block box: the content box of its container, and no box model of its own.
		assert.equal( parts[ 'text#2' ].box.x, 18 );
		assert.equal( parts[ 'text#2' ].box.width, 384 );
		assert.equal( parts[ 'text#2' ].styles[ 'padding-left' ], '0px' );
		assert.equal( parts[ 'text#2' ].styles[ 'background-color' ], 'rgba(0, 0, 0, 0)' );
		assert.equal( parts[ 'text#2' ].styles[ 'font-size' ], '14px' );
	} finally {
		await browser.close();
	}
} );

const IMAGE = '<img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" width="100" height="100">';
const STYLE = '<style>body { margin: 0; font: 14px/20px sans-serif; } p { margin: 0; padding-bottom: 14px; } .wp-caption, figure { float: left; margin: 0 30px 20px 0; padding: 8px; } .wp-caption-text, figcaption { font-size: 12px; }</style>';

test( 'a caption box with loose text pairs with the converted blocks, with no shifted rows', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	try {
		const source = await cases(
			browser,
			`${ STYLE }<div class="dmg-example"><p></p><div class="wp-caption">${ IMAGE }<p class="wp-caption-text">Example caption</p></div>Lorem ipsum dolor sit amet.<p></p><p>Ut enim ad minim veniam.</p></div>`
		);
		const target = await cases(
			browser,
			`${ STYLE }<div class="dmg-example"><p></p><figure>${ IMAGE }<figcaption>Example caption</figcaption></figure><p>Lorem ipsum dolor sit amet.</p><p>Ut enim ad minim veniam.</p></div>`
		);
		const capture = ( found ) => ( { widths: [ 800 ], pages: { text: { markers: [ 'dmg-example' ], widths: { 800: { status: 200, cases: found } } } } } );
		const { rows } = compare( capture( source ), capture( target ), { tolerance: 1, boxTolerance: 2, ignore: new Set(), pages: null } );
		const found = rows.filter( ( row ) => 'found' === row.property ).map( ( row ) => [ row.element, row.source, row.target ] );

		assert.deepEqual( found, [ [ 'text#4 p', 'yes (no text)', 'no' ] ] );
		assert.equal( rows.some( ( row ) => row.element.startsWith( 'text#2 p (target text#2 figcaption)' ) && 'font-size' === row.property ), false );
		assert.equal( rows.some( ( row ) => row.element.startsWith( 'text#5 p (target text#4 p)' ) ), false );
	} finally {
		await browser.close();
	}
} );
