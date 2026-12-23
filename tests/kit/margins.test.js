/**
 * Tests for the theme kit margins that the block gap rules of core layouts
 * also set: the quote of `base/elements.css` and the full-width post list of
 * `blocks/post-template.css`. The tests run in a headless browser. Run with
 * `npm run test:kit`. The tests skip when Chromium does not start.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const KIT = [ 'base/elements.css', 'blocks/post-template.css' ]
	.map( ( file ) => fs.readFileSync( path.join( __dirname, '../../kit/css', file ), 'utf8' ) )
	.join( '\n' );

/*
 * The layout rules that core prints for a block gap of 0, the rules of a
 * block with its own block gap, and the post template style of the block
 * library. The page loads them after the kit, so the kit must win by
 * specificity.
 */
const CORE = `
	:root :where(.is-layout-flow) > :first-child { margin-block-start: 0; }
	:root :where(.is-layout-flow) > :last-child { margin-block-end: 0; }
	:root :where(.is-layout-flow) > * { margin-block-start: 0; margin-block-end: 0; }
	:root :where(.is-layout-constrained) > :first-child { margin-block-start: 0; }
	:root :where(.is-layout-constrained) > :last-child { margin-block-end: 0; }
	:root :where(.is-layout-constrained) > * { margin-block-start: 0; margin-block-end: 0; }
	.wp-container-example > * { margin-block-start: 0; margin-block-end: 0; }
	.wp-container-example > * + * { margin-block-start: 60px; margin-block-end: 0; }
	.wp-block-post-template { margin-top: 0; margin-bottom: 0; padding: 0; list-style: none; }
	body { margin: 0; }
`;

const QUOTES = `
	<div class="wp-block-post-content is-layout-flow">
		<blockquote class="wp-block-quote"><p>Lorem ipsum</p></blockquote>
		<p>Lorem ipsum</p>
		<blockquote class="wp-block-quote"><p>Lorem ipsum</p></blockquote>
		<p>Lorem ipsum</p>
		<blockquote><p>Lorem ipsum</p></blockquote>
	</div>
	<div class="wp-block-group is-layout-constrained wp-container-example">
		<blockquote class="wp-block-quote"><p>Lorem ipsum</p></blockquote>
	</div>`;

const LISTS = `
	<div class="wp-block-query is-layout-flow">
		<ul class="wp-block-post-template is-divi-post-list is-layout-flow wp-container-example">
			<li>Lorem ipsum</li>
			<li>Lorem ipsum</li>
		</ul>
		<nav class="wp-block-query-pagination">Lorem ipsum</nav>
	</div>
	<div class="wp-block-query is-layout-flow">
		<ul class="wp-block-post-template is-divi-post-list is-layout-flow wp-container-example">
			<li>Lorem ipsum</li>
		</ul>
	</div>`;

/**
 * Starts Chromium, or skips the test when it does not start.
 *
 * @param {Object} t The test context.
 * @return {Promise<Object|null>} The browser, or null.
 */
async function launch( t ) {
	try {
		return await chromium.launch();
	} catch ( error ) {
		t.skip( `Chromium does not start: ${ error.message.split( '\n' )[ 0 ] }` );
		return null;
	}
}

/**
 * Returns the top and bottom margins of the elements that match a selector.
 *
 * @param {Object} page     The page.
 * @param {string} selector The selector.
 * @return {Promise<string[][]>} The margins.
 */
function margins( page, selector ) {
	return page.evaluate( ( query ) =>
		[ ...document.querySelectorAll( query ) ].map( ( element ) => {
			const style = getComputedStyle( element );

			return [ style.marginTop, style.marginBottom ];
		} ), selector );
}

test( 'a quote in a flow or constrained layout keeps 20px above and 30px below it', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	try {
		const page = await browser.newPage();

		await page.setContent( `<style>${ KIT }</style><style>${ CORE }</style>${ QUOTES }` );

		assert.deepEqual( await margins( page, 'blockquote' ), [
			[ '20px', '30px' ],
			[ '20px', '30px' ],
			[ '20px', '30px' ],
			[ '20px', '30px' ],
		] );
	} finally {
		await browser.close();
	}
} );

test( 'a theme overrides the quote margins with the same selectors', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	try {
		const page = await browser.newPage();
		const theme = `:root :where(.is-layout-flow, .is-layout-constrained) > blockquote,
			:root :where(.is-layout-flow, .is-layout-constrained) > blockquote:first-child,
			:root :where(.is-layout-flow, .is-layout-constrained) > blockquote:last-child { margin-top: 10px; margin-bottom: 15px; }`;

		await page.setContent( `<style>${ CORE }</style><style>${ KIT }</style><style>${ theme }</style>${ QUOTES }` );

		assert.deepEqual( await margins( page, 'blockquote' ), [
			[ '10px', '15px' ],
			[ '10px', '15px' ],
			[ '10px', '15px' ],
			[ '10px', '15px' ],
		] );
	} finally {
		await browser.close();
	}
} );

test( 'a full-width post list has 60px below its last post, and 42px at 1100px and below', async ( t ) => {
	const browser = await launch( t );

	if ( ! browser ) {
		return;
	}

	try {
		const page = await browser.newPage();

		await page.setContent( `<style>${ KIT }</style><style>${ CORE }</style>${ LISTS }` );

		const space = () => page.evaluate( () =>
			[ ...document.querySelectorAll( '.wp-block-post-template' ) ].map( ( list ) => {
				const next = list.nextElementSibling;

				return [
					getComputedStyle( list ).marginBottom,
					next ? next.getBoundingClientRect().top - list.lastElementChild.getBoundingClientRect().bottom : null,
				];
			} )
		);

		await page.setViewportSize( { width: 1101, height: 800 } );
		assert.deepEqual( await space(), [ [ '60px', 60 ], [ '60px', null ] ] );

		await page.setViewportSize( { width: 1100, height: 800 } );
		assert.deepEqual( await space(), [ [ '42px', 42 ], [ '42px', null ] ] );

		await page.setViewportSize( { width: 390, height: 800 } );
		assert.deepEqual( await space(), [ [ '42px', 42 ], [ '42px', null ] ] );
	} finally {
		await browser.close();
	}
} );
