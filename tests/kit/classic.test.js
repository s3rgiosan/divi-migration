/**
 * Tests for the classic content rules of the theme kit's `base/text.css`,
 * `blocks/image.css`, `blocks/carousel.css` and `blocks/woocommerce.css`, in a
 * headless browser. Run with `npm run test:kit`. The tests skip when Chromium does not start.
 */
const { test, before, after } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const read = ( file ) => fs.readFileSync( path.join( __dirname, '../../kit/css', file ), 'utf8' );
const CSS = [ 'base/text.css', 'blocks/image.css', 'blocks/carousel.css', 'blocks/woocommerce.css' ].map( read ).join( '\n' );
const SOURCE = `data:image/svg+xml,${ encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="100"/>' ) }`;
const image = ( className = '' ) => `<img class="${ className }" src="${ SOURCE }" alt="" style="width:200px;height:100px">`;

// The browser and core rules that the kit builds on.
const CORE = `body, p, figure { margin: 0; }
	body { font: 20px/30px sans-serif; }
	blockquote { margin: 20px 0 30px; }
	.wp-block-post-content { display: flow-root; }
	.is-layout-flow > .alignleft { float: left; margin-inline-end: 2em; }
	.wp-block-image img { max-width: 100%; vertical-align: bottom; }`;

let browser;
let reason = '';

before( async () => {
	try {
		browser = await chromium.launch();
	} catch ( error ) {
		reason = `Chromium does not start: ${ error.message.split( '\n' )[ 0 ] }`;
	}
} );

after( async () => browser?.close() );

/**
 * Runs a test with a page that holds the content in an 800px text column.
 *
 * @param {string}   name     Test name.
 * @param {string}   content  HTML of the column.
 * @param {Function} check    Gets the page.
 * @param {number}   viewport Viewport width.
 */
const kitTest = ( name, content, check, viewport = 1000 ) =>
	test( name, async ( t ) => {
		if ( reason ) {
			t.skip( reason );
			return;
		}

		const page = await browser.newPage( { viewport: { width: viewport, height: 1000 } } );

		await page.setContent( `<style>${ CORE }</style><style>${ CSS }</style><div class="wp-block-post-content is-layout-flow" style="max-width: 800px">${ content }</div>` );
		await check( page );
		await page.close();
	} );

/**
 * Returns the top, left and height of each element that matches.
 *
 * @param {Object} page     Page.
 * @param {string} selector Selector.
 * @return {Promise<Object[]>} Boxes.
 */
const boxes = ( page, selector ) =>
	page.$$eval( selector, ( elements ) =>
		elements.map( ( element ) => {
			const { top, left, height } = element.getBoundingClientRect();

			return { top, left, height };
		} )
	);

kitTest( 'an aligned image in a paragraph floats with 15px at its inner side', `<p>${ image( 'alignleft' ) }<span>Lorem</span></p>`, async ( page ) => {
	const [ text ] = await boxes( page, 'span' );

	assert.equal( text.left, 215 );
	assert.ok( text.top < 30 );
} );

kitTest(
	'a paragraph keeps its space before an image that ends the text, and has none as the last element',
	`<p>Lorem</p><figure class="wp-block-image aligncenter">${ image() }</figure>`,
	async ( page ) => assert.equal( ( await boxes( page, 'p' ) )[ 0 ].height, 50 )
);

kitTest(
	'a paragraph before an image from a div is the last one',
	`<p>Lorem</p><figure class="wp-block-image aligncenter" style="margin-bottom:0">${ image() }</figure>`,
	async ( page ) => assert.equal( ( await boxes( page, 'p' ) )[ 0 ].height, 30 )
);

kitTest(
	'a quote after a floated image keeps its own space',
	`<figure class="wp-block-image alignleft">${ image() }</figure><blockquote>Lorem</blockquote><p>Ipsum</p>`,
	async ( page ) => assert.equal( await page.$eval( 'blockquote', ( element ) => getComputedStyle( element ).marginTop ), '40px' )
);

kitTest(
	'a captioned image at the start floats level with the quote after it',
	`<figure class="wp-block-image alignleft wp-caption">${ image() }<figcaption>Lorem</figcaption></figure><blockquote>Ipsum</blockquote><p>Dolor</p>`,
	async ( page ) => {
		const [ figure ] = await boxes( page, 'figure' );
		const [ quote ] = await boxes( page, 'blockquote' );

		assert.equal( figure.top, 20 );
		assert.equal( quote.top, 20 );
	}
);

const slider = '<div class="wp-block-outstand-carousel" style="height: 400px"><div class="wp-block-outstand-carousel-pagination" style="height: 7px"></div></div>';

kitTest( 'slider dots sit at the top of a text line above 20px', slider, async ( page ) => {
	const [ dots ] = await boxes( page, '.wp-block-outstand-carousel-pagination' );

	assert.equal( 400 - dots.top - dots.height, 43 );
} );

kitTest(
	'slider dots on phones sit 7px above 5% of the slider height',
	slider,
	async ( page ) => {
		const [ dots ] = await boxes( page, '.wp-block-outstand-carousel-pagination' );

		assert.equal( 400 - dots.top - dots.height, 27 );
	},
	390
);

kitTest(
	'a long word wraps in post content and in a text module',
	`<p><a href="#">${ 'lorem'.repeat( 60 ) }</a></p><div class="is-style-text"><p>${ 'ipsum'.repeat( 60 ) }</p></div>`,
	async ( page ) => {
		const overflow = ( selector ) => page.$eval( selector, ( element ) => element.scrollWidth - element.clientWidth );

		assert.equal( await overflow( 'p' ), 0 );

		// The text module wraps its words also outside post content.
		await page.$eval( '.wp-block-post-content', ( element ) => element.classList.remove( 'wp-block-post-content' ) );

		assert.equal( await overflow( '.is-style-text p' ), 0 );
	},
	390
);

kitTest(
	'a shop button link has the height of its padding and its line',
	`<div class="woocommerce"><p><a class="button" href="#" style="padding: 5px 10px">Lorem</a></p><p><a class="button hidden" href="#">Lorem</a></p></div><div class="woocommerce-page"><a class="button" href="#">Lorem</a></div><style>.hidden { display: none; }</style><p><a class="button" href="#">Lorem</a></p>`,
	async ( page ) => {
		const styles = await page.$$eval( 'a.button', ( elements ) => elements.map( ( element ) => getComputedStyle( element ).display ) );

		assert.deepEqual( styles, [ 'inline-block', 'none', 'inline-block', 'inline' ] );
		assert.equal( ( await boxes( page, 'a.button' ) )[ 0 ].height, 40 );
	}
);
