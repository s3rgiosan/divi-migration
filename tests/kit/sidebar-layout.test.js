/**
 * Tests for a row with a side margin in the theme kit's sidebar templates
 * (`base/sidebar-layout.css`). The tests run in a headless browser. Run with
 * `npm run test:kit`. The tests skip when Chromium does not start.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const CSS = fs.readFileSync( path.join( __dirname, '../../kit/css/base/sidebar-layout.css' ), 'utf8' );

// The layout styles that WordPress prints for the Group around the row.
const CORE = `
	body { margin: 0; }
	* { box-sizing: border-box; }
	.right > :where(:not(.alignfull)) { max-width: min(calc(80% + 80px), 1080px); margin-left: auto !important; margin-right: 0 !important; }
`;

const group = ( className ) =>
	`<div class="${ className }"><div class="is-divi-offset-row right" style="padding-right:min(100px, max(20%, 100% - 1080px));padding-left:0px"><div class="row">Lorem</div></div></div>`;

test( 'a row with a side margin spans the content column of a sidebar template', async ( t ) => {
	let browser;

	try {
		browser = await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message }` );
		return;
	}

	t.after( () => browser.close() );

	const page = await browser.newPage( { viewport: { width: 1000, height: 600 } } );

	const box = async ( layout, section ) => {
		await page.setContent( `<style>${ CORE }${ CSS }</style><div class="${ layout }"><div class="wp-block-post-content">${ group( section ) }</div></div>` );

		return page.$eval( '.row', ( row ) => {
			const { left, width } = row.getBoundingClientRect();

			return [ left, width ].map( Math.round );
		} );
	};

	assert.deepEqual( await box( 'sidebar-layout', '' ), [ 0, 1000 ] );
	assert.deepEqual( await box( 'sidebar-layout', 'has-background' ), [ 100, 800 ] );
	assert.deepEqual( await box( 'page', '' ), [ 100, 800 ] );
} );
