/**
 * Tests for the theme kit's `blocks/embed.css`, in a headless browser. Run
 * with `npm run test:kit`. The test skips when Chromium does not start.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const CSS = fs.readFileSync( path.join( __dirname, '../../kit/css/blocks/embed.css' ), 'utf8' );

// WordPress core's styles for an embed with a fixed shape.
const CORE = `
	.wp-block-embed__wrapper { position: relative; }
	.wp-embed-responsive .wp-has-aspect-ratio .wp-block-embed__wrapper::before { content: ""; display: block; padding-top: 50%; }
	.wp-embed-responsive .wp-embed-aspect-16-9 .wp-block-embed__wrapper::before { padding-top: 56.25%; }
	.wp-embed-responsive .wp-has-aspect-ratio iframe { position: absolute; inset: 0; width: 100%; height: 100%; }
`;

const embed = ( id, content ) =>
	`<figure id="${ id }" class="wp-block-embed is-type-video wp-embed-aspect-16-9 wp-has-aspect-ratio"><div class="wp-block-embed__wrapper">${ content }</div></figure>`;

test( 'an embed that shows a link has no space for a player', async ( t ) => {
	let browser;

	try {
		browser = await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message.split( '\n' )[ 0 ] }` );
		return;
	}

	try {
		const page = await browser.newPage();

		await page.setContent( `<style>body { margin: 0; line-height: 20px; } figure { margin: 0; width: 800px; }</style>
			<style>${ CORE }</style><style>${ CSS }</style>
			<div class="wp-embed-responsive">
				${ embed( 'player', '<iframe width="500" height="281"></iframe>' ) }
				${ embed( 'link', '<a href="https://example.com/">https://example.com/</a>' ) }
			</div>` );

		const height = ( id ) => page.locator( `#${ id }` ).evaluate( ( node ) => node.getBoundingClientRect().height );

		assert.equal( await height( 'player' ), 450 );
		assert.equal( await height( 'link' ), 20 );
	} finally {
		await browser.close();
	}
} );
