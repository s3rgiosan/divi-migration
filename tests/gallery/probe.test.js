/**
 * Tests for the text parts that `probe.js` records, in a headless browser.
 * Run with `npm run test:gallery`. The test skips when Chromium does not start.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const chromium = require( './browser' ).loadChromium();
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

test( 'loose text has the height of its line boxes, as a paragraph with the same text', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	try {
		const style = '<style>body { margin: 0; font: 17px/1.7 sans-serif; } .dmg-example { width: 150px; } p { margin: 0; } .normal { line-height: normal; }</style>';
		const text = 'Lorem ipsum dolor sit amet.';
		const found = await cases(
			browser,
			`${ style }<div class="dmg-example"><div>${ text }</div><p>${ text }</p><div class="normal">Lorem <strong>ipsum</strong></div></div>`
		);
		const parts = found[ 'dmg-example' ].parts;

		assert.equal( parts[ 'text#1' ].tag, '#text' );
		assert.equal( parts[ 'text#2' ].tag, 'p' );
		assert.ok( parts[ 'text#2' ].box.height > 28.9 * 1.5, 'The paragraph has more than one line.' );
		assert.equal( parts[ 'text#1' ].box.height, parts[ 'text#2' ].box.height );

		// With `line-height: normal`, the line box is the glyph box.
		assert.equal( parts[ 'text#3' ].tag, '#text' );
		assert.ok( parts[ 'text#3' ].box.height > 0 );
	} finally {
		await browser.close();
	}
} );

test( 'a container that holds only a run of text gives the run its margins, and an inline container is part of the run, so a meta line pairs with a paragraph', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	try {
		const style = '<style>body { margin: 0; font: 14px/20px sans-serif; } .dmg-example { width: 400px; } p, .line { margin: 0 0 6px; } .line > div { display: inline; }</style>';
		const source = await cases( browser, `${ style }<div class="dmg-example"><p>by <span><a href="https://example.com/">Lorem</a></span> | <span>Jan 1, 2020</span> | 2 Lorems</p></div>` );
		const target = await cases( browser, `${ style }<div class="dmg-example"><div class="line">by <div><a href="https://example.com/">Lorem</a></div> | <div><time>Jan 1, 2020</time></div> <div>| 2 Lorems</div></div></div>` );
		const capture = ( found ) => ( { widths: [ 800 ], pages: { text: { markers: [ 'dmg-example' ], widths: { 800: { status: 200, cases: found } } } } } );
		const { rows } = compare( capture( source ), capture( target ), { tolerance: 1, boxTolerance: 2, ignore: new Set(), pages: null } );
		const parts = target[ 'dmg-example' ].parts;

		assert.equal( parts[ 'text#1' ].tag, '#text' );
		assert.equal( parts[ 'text#1' ].text, 'by Lorem | Jan 1, 2020 | 2 Lorems' );
		assert.equal( parts[ 'text#2' ], undefined, 'An inline container with text has no run of its own.' );
		assert.equal( parts[ 'text#1' ].styles[ 'margin-bottom' ], '6px' );
		assert.deepEqual( rows.filter( ( row ) => row.element.startsWith( 'text#' ) ), [] );

		// A run next to other content keeps no box model of its own.
		const mixed = await cases( browser, `${ style }<div class="dmg-example"><div class="line">Lorem <p>Ipsum</p></div></div>` );

		assert.equal( mixed[ 'dmg-example' ].parts[ 'text#1' ].styles[ 'margin-bottom' ], '0px' );
	} finally {
		await browser.close();
	}
} );

test( 'the lines of loose text count one by one when their boxes overlap, and small raised or padded text stays on its line', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	try {
		const style = `<style>
			body { margin: 0; font: 20px/30px Arial, sans-serif; }
			.dmg-example { width: 220px; }
			.dmg-example > * { margin: 0; }
			.tight { font-size: 30px; line-height: 1; }
			.padded span { padding: 12px 0; }
			.centered { text-align: center; }
			.rtl { direction: rtl; }
			.raised sup { font-size: 8px; line-height: 0; vertical-align: top; }
		</style>`;
		const text = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.';
		const contents = [
			[ 'tight', text ],
			[ 'padded', `Lorem <span>${ text }</span>` ],
			[ 'raised', 'Lorem<sup>1</sup> ipsum' ],
			[ 'raised', `Lorem<sup>1</sup> ${ text } Lorem<sup>2</sup>` ],
			[ 'breaks', 'Lorem<br><br>ipsum' ],
			[ 'breaks', 'Lorem ipsum<br>' ],
			[ 'centered', `${ text } <em>Lorem</em>` ],
			[ 'rtl', `<em>${ 'שלום '.repeat( 4 ) }</em>${ 'שלום '.repeat( 14 ) }` ],
		];

		for ( const [ name, content ] of contents ) {
			const found = await cases( browser, `${ style }<div class="dmg-example"><div class="${ name }">${ content }</div><p class="${ name }">${ content }</p></div>` );
			const parts = found[ 'dmg-example' ].parts;

			assert.equal( parts[ 'text#1' ].tag, '#text' );
			assert.equal( parts[ 'text#2' ].tag, 'p' );
			assert.equal( parts[ 'text#1' ].box.height, parts[ 'text#2' ].box.height, `${ name }: ${ content }` );
		}
	} finally {
		await browser.close();
	}
} );

test( 'an HTML comment next to loose text does not change the margins of the run', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	try {
		const found = await cases( browser, '<style>.line { margin: 0 0 6px; }</style><div class="dmg-example"><div class="line">Lorem<!-- ipsum --></div></div>' );

		assert.equal( found[ 'dmg-example' ].parts[ 'text#1' ].styles[ 'margin-bottom' ], '6px' );
	} finally {
		await browser.close();
	}
} );
