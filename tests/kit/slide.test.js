/**
 * Tests for the slide image layout of the theme kit's `blocks/slide.css`, in
 * a headless browser. Run with `npm run test:kit`. The tests skip when
 * Chromium does not start.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const CSS = fs.readFileSync( path.join( __dirname, '../../kit/css/blocks/slide.css' ), 'utf8' );

// The rules of WordPress core and of the carousel plugin that place the content of a slide.
const BLOCKS = `
	body { margin: 0; }
	img { height: auto; max-width: 100%; vertical-align: bottom; }
	.wp-block-cover { align-items: center; box-sizing: border-box; display: flex; justify-content: center; min-height: 430px; padding: 1em; position: relative; }
	.wp-block-cover__inner-container { position: relative; width: 100%; }
	.wp-block-outstand-slide { align-items: center; box-sizing: border-box; display: flex; flex-direction: column; justify-content: center; min-height: 430px; position: relative; }
	.is-divi-slide-text { padding: 16% 0; }`;

const IMAGE = `data:image/svg+xml,${ encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="3000" height="1500"/>' ) }`;
const CONTENT = `<div class="wp-block-group is-divi-slide-text"><p>Lorem ipsum</p></div><figure class="wp-block-image"><img src="${ IMAGE }" alt=""></figure>`;

/**
 * Returns the page markup with one slide per target.
 *
 * @param {string} direction Text direction: `ltr` or `rtl`.
 * @param {string} classes   Extra classes of the slides.
 * @param {string} side      Left and right padding of the slides.
 * @return {string} HTML.
 */
function markup( direction, classes, side ) {
	const attributes = `is-divi-slide-with-image ${ classes }" style="padding: 0 ${ side }"`;

	return `<!DOCTYPE html><html dir="${ direction }"><style>${ BLOCKS }</style><style>${ CSS }</style>
		<div class="wp-block-cover ${ attributes }><div class="wp-block-cover__inner-container">${ CONTENT }</div></div>
		<div class="wp-block-outstand-slide ${ attributes }>${ CONTENT }</div></html>`;
}

/**
 * Returns the horizontal place of the image box and the text box, and the
 * vertical place of the image box as a part of the slide height, per target.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<Object[]>} One object per slide.
 */
function measure( page ) {
	return page.evaluate( () =>
		[ ...document.querySelectorAll( '.is-divi-slide-with-image' ) ].map( ( slide ) => {
			const outer = slide.getBoundingClientRect();
			const image = slide.querySelector( 'figure' ).getBoundingClientRect();
			const text = slide.querySelector( '.is-divi-slide-text' ).getBoundingClientRect();
			const part = ( value ) => Math.round( ( value / outer.height ) * 100 ) / 100;

			return {
				image: [ Math.round( image.left ), Math.round( image.width ) ],
				text: [ Math.round( text.left ), Math.round( text.width ) ],
				vertical: [ part( image.top - outer.top ), part( image.height ) ],
			};
		} )
	);
}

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
		await callback( await browser.newPage( { viewport: { width: 2000, height: 900 } } ) );
	} finally {
		await browser.close();
	}
}

const CAPPED = 'calc(50% - min(88%, 1280px) / 2)';

test( 'the image is on the left and the text on the right in both text directions', async ( t ) => {
	await withPage( t, async ( page ) => {
		const expected = { image: [ 120, 832 ], text: [ 1048, 832 ], vertical: [ 0.1, 0.8 ] };

		for ( const direction of [ 'ltr', 'rtl' ] ) {
			await page.setContent( markup( direction, '', '6%' ) );
			assert.deepEqual( await measure( page ), [ expected, expected ], direction );
		}
	} );
} );

test( 'the image stays inside a content box with a maximum width', async ( t ) => {
	await withPage( t, async ( page ) => {
		const expected = { image: [ 360, 605 ], text: [ 1035, 605 ], vertical: [ 0.1, 0.8 ] };

		for ( const direction of [ 'ltr', 'rtl' ] ) {
			await page.setContent( markup( direction, 'is-divi-slide-image-capped', CAPPED ) );
			assert.deepEqual( await measure( page ), [ expected, expected ], direction );

			await page.setContent( markup( direction, 'is-divi-slide-image-capped is-divi-slide-image-bottom', CAPPED ) );
			const bottom = { ...expected, vertical: [ 0.2, 0.8 ] };
			assert.deepEqual( await measure( page ), [ bottom, bottom ], direction );
		}
	} );
} );

test( 'a stacked image is as wide as a content box with a maximum width', async ( t ) => {
	await withPage( t, async ( page ) => {
		for ( const direction of [ 'ltr', 'rtl' ] ) {
			await page.setContent( markup( direction, 'is-divi-slide-image-capped is-divi-slide-image-stacked', CAPPED ) );

			for ( const { image, text } of await measure( page ) ) {
				assert.deepEqual( { image, text }, { image: [ 360, 1280 ], text: [ 360, 1280 ] }, direction );
			}
		}
	} );
} );
