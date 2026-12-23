/**
 * Tests for the heading colors and sizes of the theme kit's
 * `base/headings.css`, the slide title sizes of `blocks/slide.css`, the post
 * list and grid title sizes and padding and the post meta line of
 * `blocks/post-template.css`, and the Post Title module size of
 * `blocks/post-title.css`, in a headless browser. Run with
 * `npm run test:kit`. The tests skip when Chromium does not start.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const KIT = [ 'base/headings.css', 'blocks/slide.css', 'blocks/post-meta.css', 'blocks/post-template.css', 'blocks/post-title.css' ]
	.map( ( file ) => fs.readFileSync( path.join( __dirname, '../../kit/css', file ), 'utf8' ) )
	.join( '\n' );

// The heading color and sizes of a theme, as WordPress prints the element styles of theme.json.
const THEME = `
	:root :where(h1, h2, h3, h4, h5, h6) { color: rgb(17, 34, 51); }
	:root :where(h1) { font-size: 40px; }
	:root :where(h2) { font-size: 32px; }
	:root :where(h3) { font-size: 28px; }
	:root :where(h4) { font-size: 24px; }
	:root :where(h5) { font-size: 22px; }
	:root :where(h6) { font-size: 21px; }
	.has-lorem-color { color: rgb(1, 2, 3) !important; }`;

const HEADINGS = '<h1>Lorem</h1><h2>Lorem</h2><h3>Lorem</h3><h4>Lorem</h4><h5>Lorem</h5><h6>Lorem</h6>';

/**
 * Runs a callback with a page, or skips the test when Chromium does not
 * start.
 *
 * @param {import('node:test').TestContext} t        Test context.
 * @param {Function}                        callback Callback.
 * @return {Promise<void>}
 */
async function withPage( t, callback ) {
	let browser;

	try {
		browser = await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message.split( '\n' )[ 0 ] }` );
		return;
	}

	try {
		await callback( await browser.newPage() );
	} finally {
		await browser.close();
	}
}

/**
 * Loads the markup with the theme styles and the kit at a viewport width.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {number}                          width Viewport width.
 * @param {string}                          body  Markup.
 * @param {string}                          extra Extra CSS, after the kit.
 * @return {Promise<void>}
 */
async function load( page, width, body, extra = '' ) {
	await page.setViewportSize( { width, height: 900 } );
	await page.setContent( `<!DOCTYPE html><style>${ THEME }</style><style>${ KIT }</style><style>${ extra }</style>${ body }` );
}

/**
 * Returns a computed property of each element that matches a selector.
 *
 * @param {import('@playwright/test').Page} page     Page.
 * @param {string}                          selector Selector.
 * @param {string}                          property Property.
 * @return {Promise<string[]>} Values.
 */
function values( page, selector, property ) {
	return page.$$eval( selector, ( elements, name ) => elements.map( ( element ) => getComputedStyle( element ).getPropertyValue( name ) ), property );
}

const WHITE = 'rgb(255, 255, 255)';
const THEME_COLOR = 'rgb(17, 34, 51)';
const DARK_TEXT = 'rgb(51, 51, 51)';

test( 'headings on a dark layout are white over the theme color, and a heading color of the block wins', async ( t ) => {
	await withPage( t, async ( page ) => {
		const body = `
			<div class="dark has-divi-dark-layout" style="color: rgb(255, 204, 0)"><h2>Lorem</h2><h3 style="color: rgb(4, 5, 6)">Lorem</h3><h4 class="has-text-color has-lorem-color">Lorem</h4></div>
			<div class="light"><h2>Lorem</h2></div>
			<div class="tablet has-divi-dark-layout has-divi-light-layout-tablet"><h2>Lorem</h2></div>
			<div class="mobile has-divi-dark-layout-mobile"><h2>Lorem</h2></div>`;

		await load( page, 1200, body );
		assert.deepEqual( await values( page, '.dark > *', 'color' ), [ WHITE, 'rgb(4, 5, 6)', 'rgb(1, 2, 3)' ] );
		assert.deepEqual( await values( page, '.light h2, .tablet h2, .mobile h2', 'color' ), [ THEME_COLOR, WHITE, THEME_COLOR ] );

		await load( page, 900, body );
		assert.deepEqual( await values( page, '.tablet h2, .mobile h2', 'color' ), [ DARK_TEXT, THEME_COLOR ] );

		await load( page, 390, body );
		assert.deepEqual( await values( page, '.tablet h2, .mobile h2', 'color' ), [ DARK_TEXT, WHITE ] );
	} );
} );

test( 'headings in a narrow column get the smaller sizes, and a size of the block or a slide title wins', async ( t ) => {
	await withPage( t, async ( page ) => {
		const body = `
			<div class="third is-divi-column-1-3">${ HEADINGS }</div>
			<div class="sixth is-divi-column-1-6"><h2 style="font-size: 30px">Lorem</h2><h3 class="wp-block-heading is-divi-slide-title">Lorem</h3><h2 class="wp-block-heading is-divi-slide-title is-divi-slide-title-small">Lorem</h2></div>
			<div class="half is-divi-column-1-2">${ HEADINGS }</div>`;

		for ( const width of [ 1440, 900, 390 ] ) {
			await load( page, width, body );
			assert.deepEqual( await values( page, '.third > *', 'font-size' ), [ '26px', '23px', '20px', '18px', '16px', '15px' ], `${ width }` );
			assert.deepEqual( await values( page, '.half > *', 'font-size' ), [ '40px', '32px', '28px', '24px', '22px', '21px' ], `${ width }` );
		}

		await load( page, 1440, body );
		assert.deepEqual( await values( page, '.sixth > *', 'font-size' ), [ '30px', '46px', '22px' ] );
	} );
} );

test( 'slide titles read the slide title sizes per viewport, and keep Divi sizes without them', async ( t ) => {
	await withPage( t, async ( page ) => {
		const body = `
			<h2 class="wp-block-heading is-divi-slide-title">Lorem</h2>
			<h3 class="wp-block-heading is-divi-slide-title">Lorem</h3>
			<h2 class="wp-block-heading is-divi-slide-title is-divi-slide-title-medium">Lorem</h2>
			<h2 class="wp-block-heading is-divi-slide-title is-divi-slide-title-small">Lorem</h2>`;
		const sizes = ':root { --wp--custom--divi-compat--slide-title-size: 36px; --wp--custom--divi-compat--slide-title-size-tablet: 30px; --wp--custom--divi-compat--slide-title-size-phone: 27px; }';
		const desktop = ':root { --wp--custom--divi-compat--slide-title-size: 36px; }';
		const expected = [
			[ '', 1440, [ '46px', '46px', '26px', '22px' ] ],
			[ '', 900, [ '26px', '46px', '26px', '22px' ] ],
			[ '', 390, [ '20px', '46px', '20px', '20px' ] ],
			[ desktop, 1440, [ '36px', '36px', '26px', '22px' ] ],
			[ desktop, 900, [ '26px', '36px', '26px', '22px' ] ],
			[ desktop, 390, [ '20px', '36px', '20px', '20px' ] ],
			[ sizes, 1440, [ '36px', '36px', '26px', '22px' ] ],
			[ sizes, 900, [ '30px', '30px', '30px', '30px' ] ],
			[ sizes, 390, [ '20px', '27px', '20px', '20px' ] ],
		];

		for ( const [ extra, width, fontSizes ] of expected ) {
			await load( page, width, body, extra );
			assert.deepEqual( await values( page, '.is-divi-slide-title', 'font-size' ), fontSizes, `${ width } ${ extra }` );
		}
	} );
} );

test( 'post grid titles are 18px, 16px at 479px and below, also in a narrow column, and a size of the block wins', async ( t ) => {
	await withPage( t, async ( page ) => {
		const body = `
			<div class="is-divi-column-1-3"><ul class="wp-block-post-template is-layout-grid is-divi-blog-grid"><li><h2 class="wp-block-post-title">Lorem</h2></li><li><h2 class="wp-block-post-title" style="font-size: 14px">Lorem</h2></li></ul></div>
			<ul class="wp-block-post-template is-divi-post-list"><li><h2 class="wp-block-post-title">Lorem</h2></li></ul>`;
		const expected = [
			[ 1440, [ '18px', '14px', '32px' ] ],
			[ 900, [ '18px', '14px', '32px' ] ],
			[ 600, [ '18px', '14px', '18px' ] ],
			[ 390, [ '16px', '14px', '16px' ] ],
		];

		for ( const [ width, fontSizes ] of expected ) {
			await load( page, width, body );
			assert.deepEqual( await values( page, '.wp-block-post-title', 'font-size' ), fontSizes, `${ width }` );
		}
	} );
} );

test( 'list post titles keep the theme size on desktops and tablets, and are 18px at 767px and 16px at 479px and below', async ( t ) => {
	await withPage( t, async ( page ) => {
		const body = `
			<ul class="wp-block-post-template is-divi-post-list"><li><h2 class="wp-block-post-title">Lorem</h2></li><li><h2 class="wp-block-post-title" style="font-size: 14px">Lorem</h2></li></ul>
			<div class="is-divi-column-1-3"><ul class="wp-block-post-template is-divi-post-list"><li><h2 class="wp-block-post-title">Lorem</h2></li></ul></div>`;
		const expected = [
			[ 1440, [ '32px', '14px', '23px' ] ],
			[ 900, [ '32px', '14px', '23px' ] ],
			[ 600, [ '18px', '14px', '18px' ] ],
			[ 390, [ '16px', '14px', '16px' ] ],
		];

		for ( const [ width, fontSizes ] of expected ) {
			await load( page, width, body );
			assert.deepEqual( await values( page, '.wp-block-post-title', 'font-size' ), fontSizes, `${ width }` );
		}
	} );
} );

test( 'the grid, list and project title sizes apply only to h2 titles, and a title of another level keeps the size of its level', async ( t ) => {
	await withPage( t, async ( page ) => {
		const title = ( level ) => `<h${ level } class="wp-block-post-title">Lorem</h${ level }>`;
		const body = `
			<ul class="wp-block-post-template is-layout-grid is-divi-blog-grid"><li>${ title( 3 ) }</li></ul>
			<div class="is-divi-column-1-3"><ul class="wp-block-post-template is-layout-grid is-divi-blog-grid"><li>${ title( 3 ) }</li></ul></div>
			<ul class="wp-block-post-template is-divi-post-list"><li>${ title( 3 ) }</li></ul>
			<ul class="wp-block-post-template is-layout-grid"><li class="type-project">${ title( 3 ) }</li><li class="type-project">${ title( 2 ) }</li></ul>
			<ul class="wp-block-post-template is-layout-grid is-divi-portfolio"><li>${ title( 3 ) }</li><li>${ title( 2 ) }</li></ul>`;
		const extra = ':root :where(h1, h2, h3, h4, h5, h6) { padding-bottom: 10px; }';
		const expected = [
			[ 1440, [ '28px', '20px', '28px', '28px', '18px', '28px', '18px' ] ],
			[ 900, [ '28px', '20px', '28px', '28px', '32px', '28px', '32px' ] ],
			[ 390, [ '28px', '20px', '28px', '28px', '18px', '28px', '18px' ] ],
		];

		for ( const [ width, fontSizes ] of expected ) {
			await load( page, width, body, extra );
			assert.deepEqual( await values( page, '.wp-block-post-title', 'font-size' ), fontSizes, `${ width }` );
		}

		// A project title in a desktop grid has no bottom padding at any level.
		await load( page, 1440, body, extra );
		assert.deepEqual( await values( page, '.wp-block-post-title', 'padding-bottom' ), [ '10px', '10px', '10px', '0px', '0px', '0px', '0px' ] );
	} );
} );

test( 'a Post Title module title is 26px, 18px at 767px and below and 18px in a narrow column, and a size of the block wins', async ( t ) => {
	await withPage( t, async ( page ) => {
		const body = `
			<h1 class="wp-block-post-title is-divi-post-title">Lorem</h1>
			<div class="is-divi-column-1-4"><h1 class="wp-block-post-title is-divi-post-title">Lorem</h1></div>
			<h1 class="wp-block-post-title is-divi-post-title" style="font-size: 24px">Lorem</h1>`;
		const expected = [
			[ 1440, [ '26px', '18px', '24px' ] ],
			[ 900, [ '26px', '18px', '24px' ] ],
			[ 390, [ '18px', '18px', '24px' ] ],
		];

		for ( const [ width, fontSizes ] of expected ) {
			await load( page, width, body );
			assert.deepEqual( await values( page, '.wp-block-post-title', 'font-size' ), fontSizes, `${ width }` );
		}
	} );
} );

test( 'list and grid post titles keep the theme padding down to 480px, and have none at 479px and below', async ( t ) => {
	await withPage( t, async ( page ) => {
		const extra = ':root :where(h1, h2, h3, h4, h5, h6) { padding-bottom: 10px; }';
		const body = `
			<ul class="wp-block-post-template is-divi-post-list"><li><h2 class="wp-block-post-title">Lorem</h2></li></ul>
			<ul class="wp-block-post-template is-divi-blog-grid"><li><h2 class="wp-block-post-title">Lorem</h2></li></ul>`;

		for ( const [ width, padding ] of [ [ 1440, '10px' ], [ 600, '10px' ], [ 480, '10px' ], [ 479, '0px' ], [ 390, '0px' ] ] ) {
			await load( page, width, body, extra );
			assert.deepEqual( await values( page, '.wp-block-post-title', 'padding-bottom' ), [ padding, padding ], `${ width }` );
		}
	} );
} );

test( 'the blocks of a post meta line are inline, so the line is one line of text', async ( t ) => {
	await withPage( t, async ( page ) => {
		const body = `<div class="wp-block-group is-divi-post-meta is-layout-flow" style="width: 600px">by
<div class="wp-block-post-author-name"><a href="https://example.com/">Lorem</a></div>
|
<div class="wp-block-post-date"><time>Jan 1, 2020</time></div>
|
<div class="wp-block-post-terms"><a href="https://example.com/">Ipsum</a></div></div>`;
		const extra = '.is-divi-post-meta { font: 14px/20px sans-serif; } :root :where(.is-layout-flow) > * + * { margin-block-start: 24px; }';

		await load( page, 1440, body, extra );

		const line = await page.evaluate( () => {
			const group = document.querySelector( '.is-divi-post-meta' );

			return { text: group.innerText, height: group.getBoundingClientRect().height };
		} );

		assert.equal( line.text, 'by Lorem | Jan 1, 2020 | Ipsum' );
		assert.equal( line.height, 20 );
	} );
} );
