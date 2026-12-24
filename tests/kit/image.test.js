/**
 * Tests for the caption box of the theme kit's `blocks/image.css`, in a
 * headless browser. Run with `npm run test:kit`. The test skips when
 * Chromium does not start.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const CSS = fs.readFileSync( path.join( __dirname, '../../kit/css/blocks/image.css' ), 'utf8' );
const IMAGE = '<img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" width="100" height="100" style="width:100px">';

// A theme caption style with a unitless line height, as a theme.json `elements.caption` value prints it.
const THEME = ':root :where(.wp-element-caption) { line-height: 1.4; } body { margin: 0; font-family: sans-serif; }';

test( 'a caption in the box has the line height of the text around it, in pixels', async ( t ) => {
	let browser;

	try {
		browser = await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message.split( '\n' )[ 0 ] }` );
		return;
	}

	try {
		const page = await browser.newPage();

		await page.setContent( `<style>${ THEME }</style><style>${ CSS }</style>
			<div class="is-style-text" style="font-size: 20px; line-height: 1.5">
				<figure class="wp-block-image wp-caption">${ IMAGE }<figcaption class="wp-element-caption">Lorem ipsum</figcaption></figure>
				<div class="wp-block-group wp-caption"><figure class="wp-block-image">${ IMAGE }</figure><p class="wp-caption-text">Lorem ipsum</p></div>
			</div>
			<div class="is-style-text" style="font-size: 14px; line-height: 23.8px">
				<figure class="wp-block-image wp-caption">${ IMAGE }<figcaption class="wp-element-caption">Lorem ipsum</figcaption></figure>
			</div>
			<style>.override figure.wp-block-image.wp-caption > figcaption { line-height: 18px; }</style>
			<div class="is-style-text override" style="font-size: 14px; line-height: 23.8px">
				<figure class="wp-block-image wp-caption">${ IMAGE }<figcaption class="wp-element-caption">Lorem ipsum</figcaption></figure>
			</div>` );

		const values = await page.evaluate( () =>
			[ ...document.querySelectorAll( 'figure.wp-caption > figcaption, div.wp-caption > p.wp-caption-text' ) ].map( ( element ) => {
				const style = getComputedStyle( element );

				return [ style.fontSize, Math.round( parseFloat( style.lineHeight ) * 10 ) / 10 ];
			} )
		);

		assert.deepEqual( values, [
			[ '12px', 30 ],
			[ '12px', 30 ],
			[ '12px', 23.8 ],
			[ '12px', 18 ],
		] );
	} finally {
		await browser.close();
	}
} );

test( 'a caption outside text has the line height of the text around it, and an image without one has no line box', async ( t ) => {
	let browser;

	try {
		browser = await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message.split( '\n' )[ 0 ] }` );
		return;
	}

	try {
		const page = await browser.newPage();

		await page.setContent( `<style>body { margin: 0; } .wp-block-image { margin: 0; } .wp-block-image img { vertical-align: bottom; }</style><style>${ CSS }</style>
			<div style="font-size: 20px; line-height: 30px">
				<figure class="wp-block-gallery has-nested-images"><figure class="wp-block-image"><a href="#">${ IMAGE }</a><figcaption>Lorem<br>ipsum</figcaption></figure></figure>
				<figure class="wp-block-image">${ IMAGE }<figcaption>Lorem<br>ipsum</figcaption></figure>
				<figure class="wp-block-image">${ IMAGE }</figure>
			</div>` );

		const heights = await page.evaluate( () => ( {
			captions: [ ...document.querySelectorAll( 'figcaption' ) ].map( ( element ) => element.getBoundingClientRect().height ),
			images: [ ...document.querySelectorAll( '.wp-block-image' ) ].map( ( element ) => element.getBoundingClientRect().height ),
		} ) );

		assert.deepEqual( heights, { captions: [ 60, 60 ], images: [ 160, 160, 100 ] } );
	} finally {
		await browser.close();
	}
} );
