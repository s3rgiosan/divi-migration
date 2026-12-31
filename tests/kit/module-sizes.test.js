/**
 * Tests for the theme kit's module sizes (`blocks/module-sizes.css`) with all
 * the kit styles, and for the sizes, spaces and captions of post lists,
 * nested rows, buttons, galleries and portfolio filters. The tests run in a
 * headless browser. Run with `npm run test:kit`. The tests skip when Chromium
 * does not start.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const KIT = path.join( __dirname, '../../kit/css' );
const CSS = [ ...fs.readFileSync( path.join( KIT, 'index.css' ), 'utf8' ).matchAll( /@import "\.\/(.+?)";/g ) ].map( ( match ) => fs.readFileSync( path.join( KIT, match[ 1 ] ), 'utf8' ) ).join( '\n' );

const render = async ( t, html, width, values = '' ) => {
	let browser;

	try {
		browser = await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message }` );
		return null;
	}

	t.after( () => browser.close() );

	const page = await browser.newPage( { viewport: { width, height: 800 } } );

	await page.setContent( `<!DOCTYPE html><style>body { margin: 0; ${ values } } h2 { font-size: 30px; } .wp-block-button__link { display: inline-block; } ${ CSS }</style>${ html }` );

	return page;
};

const style = ( page, selector, property ) => page.locator( selector ).first().evaluate( ( element, name ) => window.getComputedStyle( element )[ name ], property );

const query = ( classes, template ) => `<div class="wp-block-query ${ classes }"><ul class="wp-block-post-template ${ template }"><li class="type-post"><h2 class="wp-block-post-title">Lorem</h2></li></ul></div>`;

test( 'a module size from theme.json wins over the size of the kit, and a size on the block wins over both', async ( t ) => {
	for ( const width of [ 1400, 800, 390 ] ) {
		const page = await render( t, query( 'has-divi-blog-grid-title-size', 'is-divi-blog-grid' ), width, '--wp--custom--kit--blog-grid-title-size: 31px;' );

		if ( ! page ) {
			return;
		}

		assert.equal( await style( page, 'h2', 'fontSize' ), '31px', `${ width }px` );
	}

	const page = await render( t, '<div class="wp-block-group has-divi-cta-title-size-narrow has-divi-cta-padding" style="padding-top:5px"><h2 class="wp-block-heading">Lorem</h2><h2 class="wp-block-heading own" style="font-size:19px">Lorem</h2></div>', 1400, '--wp--custom--kit--cta-title-size: 100px; --wp--custom--kit--cta-padding: 10px;' );

	assert.equal( await style( page, 'h2', 'fontSize' ), '84.62px' );
	assert.equal( await style( page, '.own', 'fontSize' ), '19px' );
	assert.equal( await style( page, '.wp-block-group', 'padding' ), '5px 15px 10px' );
} );

test( 'slides take the sizes and the padding, and Divi\'s phone sizes', async ( t ) => {
	const slide = '<div class="has-divi-slider-title-size has-divi-slider-text-size has-divi-slider-padding"><div class="wp-block-cover is-divi-slide"><h2 class="wp-block-heading is-divi-slide-title is-divi-slide-title-medium">Lorem</h2><div class="wp-block-group is-divi-slide-body">Ipsum</div></div></div>';
	const values = '--wp--custom--kit--slider-title-size: 40px; --wp--custom--kit--slider-text-size: 20px; --wp--custom--kit--slider-padding: 8.8%;';

	for ( const [ width, title, text ] of [ [ 1000, '40px', '20px' ], [ 800, '40px', '20px' ], [ 390, '20px', '14px' ] ] ) {
		const page = await render( t, slide, width, values );

		if ( ! page ) {
			return;
		}

		assert.equal( await style( page, 'h2', 'fontSize' ), title, `${ width }px` );
		assert.equal( await style( page, '.is-divi-slide-body', 'fontSize' ), text, `${ width }px` );
		assert.ok( Math.abs( parseFloat( await style( page, '.wp-block-cover', 'paddingTop' ) ) - width * 0.088 ) < 0.1, `${ width }px` );
	}
} );

test( 'post list titles are 18px at 767px and below, and 16px at 479px and below', async ( t ) => {
	for ( const [ width, size ] of [ [ 1400, '30px' ], [ 700, '18px' ], [ 390, '16px' ] ] ) {
		const page = await render( t, query( '', 'is-divi-post-list' ), width );

		if ( ! page ) {
			return;
		}

		assert.equal( await style( page, 'h2', 'fontSize' ), size, `${ width }px` );
	}
} );

test( 'a percentage in a button\'s padding is a share of the Buttons block', async ( t ) => {
	const page = await render( t, '<div class="wp-block-buttons" style="display:flex;width:1000px"><div class="wp-block-button has-divi-percent-padding"><a class="wp-block-button__link" style="padding-left:10%;padding-right:10%">Lorem</a></div></div>', 1400 );

	if ( ! page ) {
		return;
	}

	assert.equal( await style( page, 'a', 'paddingLeft' ), '100px' );
	assert.ok( ( await page.locator( 'a' ).boundingBox() ).width < 300 );
} );

test( 'a gallery caption is below its image', async ( t ) => {
	const page = await render( t, '<figure class="wp-block-gallery has-nested-images"><figure class="wp-block-image" style="position:relative;display:flex;flex-direction:column;width:300px"><img style="display:block;width:300px;height:200px" alt=""><figcaption style=""><strong>Lorem</strong><br>Ipsum</figcaption></figure></figure>', 1400 );

	if ( ! page ) {
		return;
	}

	const image = await page.locator( 'img' ).boundingBox();
	const caption = await page.locator( 'figcaption' ).boundingBox();

	assert.ok( caption.y >= image.y + image.height - 0.5 );
	assert.equal( await style( page, 'strong', 'fontSize' ), '18px' );
} );

test( 'the row of a specialty section has no padding, and its inner rows have a share of their column', async ( t ) => {
	const inner = '<div class="wp-block-columns is-style-row-inner">Lorem</div>';
	const page = await render( t, `<div class="wp-block-columns is-style-row is-divi-specialty-row"><div class="wp-block-column is-divi-column-3-4" style="flex-basis:73.625%;width:800px">${ inner }${ inner }</div></div>`, 1400 );

	if ( ! page ) {
		return;
	}

	assert.equal( await style( page, '.is-style-row', 'paddingTop' ), '0px' );
	assert.ok( Math.abs( parseFloat( await style( page, '.is-style-row-inner', 'paddingTop' ) ) - 29.88 ) < 0.1 );
	assert.equal( await style( page, '.is-style-row-inner', 'marginBottom' ), '0px' );
} );

test( 'portfolio filter links are joined buttons, two per row on phones', async ( t ) => {
	const list = `<ul class="wp-block-list is-divi-portfolio-filter">${ '<li><a href="#">Lorem</a></li>'.repeat( 4 ) }</ul>`;

	for ( const [ width, rows ] of [ [ 1400, 1 ], [ 390, 2 ] ] ) {
		const page = await render( t, list, width );

		if ( ! page ) {
			return;
		}

		const tops = await page.locator( 'li' ).evaluateAll( ( items ) => items.map( ( item ) => item.getBoundingClientRect().top ) );

		assert.equal( new Set( tops ).size, rows, `${ width }px` );
		assert.equal( await style( page, 'a', 'color' ), 'rgb(102, 102, 102)' );
		assert.equal( await style( page, 'li:first-child a', 'borderTopLeftRadius' ), 1 === rows ? '3px' : '0px' );
		assert.equal( await style( page, 'li:last-child a', 'borderBottomRightRadius' ), 1 === rows ? '3px' : '0px' );
	}
} );

test( 'project titles in a blog list and a blog grid have the blog sizes on phones', async ( t ) => {
	const titles = ( template ) => query( '', template ).replace( 'type-post', 'type-project' );

	for ( const [ template, size ] of [ [ 'is-divi-post-list', '16px' ], [ 'is-divi-blog-grid is-layout-grid', '16px' ], [ 'is-layout-grid', '18px' ] ] ) {
		const page = await render( t, titles( template ), 390 );

		if ( ! page ) {
			return;
		}

		assert.equal( await style( page, 'h2', 'fontSize' ), size, template );
	}
} );

test( 'project titles in a blog grid keep the heading padding on desktops, and not in a portfolio grid', async ( t ) => {
	const titles = ( template ) => `<style>h2 { padding-bottom: 10px; }</style>${ query( '', template ).replace( 'type-post', 'type-project' ) }`;

	for ( const [ template, width, padding ] of [ [ 'is-divi-blog-grid is-layout-grid', 1400, '10px' ], [ 'is-divi-blog-grid is-layout-grid', 800, '10px' ], [ 'is-divi-blog-grid is-layout-grid', 390, '0px' ], [ 'is-layout-grid', 1400, '0px' ], [ 'is-divi-portfolio is-layout-grid', 1400, '0px' ] ] ) {
		const page = await render( t, titles( template ), width );

		if ( ! page ) {
			return;
		}

		assert.equal( await style( page, 'h2', 'paddingBottom' ), padding, `${ template } ${ width }px` );
		assert.equal( await style( page, 'h2', 'fontSize' ), 390 === width ? '16px' : '18px', `${ template } ${ width }px` );
	}
} );

test( 'a column of a specialty section without inner rows has padding on desktops', async ( t ) => {
	const html = '<div class="wp-block-columns is-style-row is-divi-specialty-row"><div class="wp-block-column side" style="width:400px">Lorem</div><div class="wp-block-column main" style="width:800px"><div class="wp-block-columns is-style-row-inner"><div class="wp-block-column nested">Ipsum</div></div></div></div>';

	for ( const [ width, padding ] of [ [ 1400, 39.97 ], [ 900, 0 ] ] ) {
		const page = await render( t, html, width );

		if ( ! page ) {
			return;
		}

		assert.ok( Math.abs( parseFloat( await style( page, '.side', 'paddingTop' ) ) - padding ) < 0.1, `${ width }px` );
		assert.equal( await style( page, '.main', 'paddingTop' ), '0px' );
		assert.equal( await style( page, '.nested', 'paddingTop' ), '0px' );
	}
} );

test( 'a sized specialty row gives the padding to its columns, and the CSS of a column wins', async ( t ) => {
	const html = '<style>:root :where(.own) { padding-top: 0; }</style><div class="wp-block-group is-divi-specialty-row"><div class="wp-block-columns" style="width:1000px"><div class="wp-block-column side">Lorem</div><div class="wp-block-column own">Ipsum</div></div></div>';
	const page = await render( t, html, 1400 );

	if ( ! page ) {
		return;
	}

	assert.ok( Math.abs( parseFloat( await style( page, '.side', 'paddingTop' ) ) - 28.55 ) < 0.1 );
	assert.equal( await style( page, '.own', 'paddingTop' ), '0px' );
} );

test( 'a gallery title has 10px between it and the caption on tablets and phones', async ( t ) => {
	const html = '<figure class="wp-block-gallery has-nested-images"><figure class="wp-block-image"><figcaption><strong>Lorem</strong><br><span>Ipsum</span></figcaption></figure></figure>';

	for ( const [ width, display, end ] of [ [ 1400, 'inline', '' ], [ 800, 'block', '' ], [ 600, 'block', '9.5%' ], [ 390, 'block', '' ] ] ) {
		const page = await render( t, html, width );

		if ( ! page ) {
			return;
		}

		assert.equal( await style( page, 'strong', 'display' ), display, `${ width }px` );
		assert.equal( await page.locator( '.wp-block-gallery' ).evaluate( ( element ) => window.getComputedStyle( element ).getPropertyValue( '--divi-gallery-end-space' ) ), end, `${ width }px` );

		if ( 'block' === display ) {
			const title = await page.locator( 'strong' ).boundingBox();
			const text = await page.locator( 'figcaption' ).boundingBox();

			// The title has one line of 21.6px and 10px below it, and the caption one line of 23.8px.
			assert.ok( Math.abs( title.height - 31.6 ) < 0.5, `${ width }px` );
			assert.ok( Math.abs( text.height - 65.4 ) < 0.5, `${ width }px` );
		}
	}
} );

test( 'the slider arrows are at the edge of the slider on phones', async ( t ) => {
	const html = '<div class="wp-block-outstand-carousel"><div class="wp-block-outstand-carousel-navigation">Lorem</div></div>';

	for ( const [ width, padding ] of [ [ 1400, '22px' ], [ 390, '0px' ] ] ) {
		const page = await render( t, html, width );

		if ( ! page ) {
			return;
		}

		assert.equal( await style( page, '.wp-block-outstand-carousel-navigation', 'paddingLeft' ), padding, `${ width }px` );
	}
} );

test( 'a gallery title has 10px below it on tablets and phones, without a caption', async ( t ) => {
	const caption = ( html ) => `<figure class="wp-block-gallery has-nested-images"><figure class="wp-block-image"><figcaption>${ html }</figcaption></figure></figure>`;

	for ( const [ width, html, padding ] of [ [ 1400, '<strong>Lorem</strong>', '0px' ], [ 390, '<strong>Lorem</strong>', '10px' ], [ 390, '<strong>Lorem</strong><br>Ipsum', '0px' ] ] ) {
		const page = await render( t, caption( html ), width );

		if ( ! page ) {
			return;
		}

		assert.equal( await style( page, 'figcaption', 'paddingBottom' ), padding, `${ width }px ${ html }` );
	}
} );
