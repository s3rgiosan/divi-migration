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

test( 'a width in percent is a percent of the content width, with any alignment and with a link', async ( t ) => {
	let browser;

	try {
		browser = await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message.split( '\n' )[ 0 ] }` );
		return;
	}

	// The rules of the core Image block and of the flow layout that set the size and the position of an aligned image.
	const core = `body, figure, p { margin: 0; }
		.wp-block-image > a { display: inline-block; }
		.wp-block-image img { height: auto; max-width: 100%; vertical-align: bottom; }
		.wp-block-image:is(.alignleft, .alignright, .aligncenter) { display: table; }
		.wp-block-image.aligncenter { text-align: center; }
		.is-layout-flow > .alignleft { float: left; margin-inline-end: 2em; }
		.is-layout-flow > .alignright { float: right; margin-inline-start: 2em; }
		.is-layout-flow > .aligncenter { margin-left: auto !important; margin-right: auto !important; }`;

	// Left edge of a 400px image in the 800px column.
	const lefts = { alignnone: 0, alignleft: 0, aligncenter: 200, alignright: 400 };

	try {
		const page = await browser.newPage();

		for ( const size of [ 300, 1600 ] ) {
			const source = `data:image/svg+xml,${ encodeURIComponent( `<svg xmlns="http://www.w3.org/2000/svg" width="${ size }" height="${ size / 2 }"/>` ) }`;
			const image = `<img src="${ source }" alt="" style="width:50%;height:auto">`;

			for ( const [ align, left ] of Object.entries( lefts ) ) {
				for ( const content of [ image, `<a href="#">${ image }</a>` ] ) {
					await page.setContent( `<style>${ core }</style><style>${ CSS }</style>
						<div class="wp-block-post-content is-layout-flow" style="width: 800px"><figure class="wp-block-image ${ align } is-resized">${ content }</figure><p>Lorem</p></div>` );
					await page.waitForFunction( () => document.querySelector( 'img' ).complete );

					const box = await page.evaluate( () => {
						const { left: x, width, bottom } = document.querySelector( 'img' ).getBoundingClientRect();

						return { left: x, width, beside: document.querySelector( 'p' ).getBoundingClientRect().top < bottom };
					} );

					assert.deepEqual( box, { left, width: 400, beside: [ 'alignleft', 'alignright' ].includes( align ) }, `${ size }px ${ align } ${ content === image ? 'image' : 'linked image' }` );
				}
			}
		}
	} finally {
		await browser.close();
	}
} );

test( 'images in separate paragraphs have 1em between them, and the last one has no space below', async ( t ) => {
	let browser;

	try {
		browser = await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message.split( '\n' )[ 0 ] }` );
		return;
	}

	const image = ( classes = '', style = '' ) => `<figure class="wp-block-image ${ classes }" style="${ style }">${ IMAGE }</figure>`;
	const caption = `<figure class="wp-block-image wp-caption">${ IMAGE }<figcaption>Lorem</figcaption></figure>`;
	const noSpace = image( '', 'margin-bottom:0' );

	const cases = [
		[ 'two images', image() + image(), [ 16, 0 ] ],
		[ 'two centred images', image( 'aligncenter' ) + image( 'aligncenter' ), [ 16, 0 ] ],
		[ 'three images and a list', image() + image() + image() + '<ul><li>Lorem</li></ul>', [ 16, 16, 0 ] ],
		[ 'images and a paragraph', image() + image() + '<p>Lorem</p>', [ 16, 16 ] ],
		[ 'images from divs', noSpace + noSpace, [ 0, 0 ] ],
		[ 'an image before one from a div', image() + noSpace, [ 0, 0 ] ],
		[ 'an image before a caption box', image() + caption, [ 0, 10 ] ],
	];

	try {
		const page = await browser.newPage();

		for ( const container of [ 'is-style-text', 'wp-block-post-content' ] ) {
			for ( const [ name, content, expected ] of cases ) {
				await page.setContent( `<style>body { font-size: 16px; } .wp-block-image { margin: 0; }</style><style>${ CSS }</style><div class="${ container }">${ content }</div>` );

				const margins = await page.evaluate( () => [ ...document.querySelectorAll( '.wp-block-image' ) ].map( ( element ) => parseFloat( getComputedStyle( element ).marginBottom ) ) );

				assert.deepEqual( margins, expected, `${ container }: ${ name }` );
			}

			await page.setContent( `<style>body { font-size: 16px; } .wp-block-image { margin: 0; }</style><style>${ CSS }</style><div class="${ container }">${ image( 'alignleft' ) + image() }</div>` );

			const top = await page.evaluate( () => parseFloat( getComputedStyle( document.querySelectorAll( '.wp-block-image' )[ 1 ] ).marginTop ) );

			assert.equal( top, 16, `${ container }: an image after a floated image` );
		}
	} finally {
		await browser.close();
	}
} );
