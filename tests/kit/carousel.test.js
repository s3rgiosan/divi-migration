/**
 * Tests for the slide animations of the theme kit's `blocks/carousel.css`, in
 * a headless browser. Run with `npm run test:kit`. The tests skip when
 * Chromium does not start.
 */
const { test, before, after } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const CSS = fs.readFileSync( path.join( __dirname, '../../kit/css/blocks/carousel.css' ), 'utf8' );
const TEXT = 'divi-compat-slide-text';
const IMAGE = 'divi-compat-slide-image';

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
 * Returns the animation names of the text and the image in the first slide
 * and in the second slide.
 *
 * @param {Object} options          Options.
 * @param {string} options.carousel Extra classes of the carousel.
 * @param {string} options.slide    Extra classes of both slides.
 * @param {number} options.active   Index of the active slide.
 * @param {string} options.motion   Value of `prefers-reduced-motion`.
 * @return {Promise<string[]>} Animation names.
 */
async function animations( { carousel = '', slide = '', active = -1, motion = 'no-preference' } ) {
	const page = await browser.newPage( { reducedMotion: motion } );
	const slides = [ 0, 1 ].map( ( index ) => `<li class="splide__slide ${ slide } ${ index === active ? 'is-active' : '' }"><p class="content">Lorem</p><figure class="wp-block-image content"></figure></li>` );

	await page.setContent( `<style>${ CSS }</style><div class="wp-block-outstand-carousel splide ${ carousel }"><ul>${ slides.join( '' ) }</ul></div>` );

	const names = await page.$$eval( '.content', ( elements ) => elements.map( ( element ) => window.getComputedStyle( element ).animationName ) );

	await page.close();

	return names;
}

const NONE = [ 'none', 'none', 'none', 'none' ];
const CONVERTED = 'is-divi-slide is-divi-slide-with-image';

/**
 * Runs a test, or skips it when Chromium does not start.
 *
 * @param {string}   name  Test name.
 * @param {Function} check Test.
 */
const kitTest = ( name, check ) => test( name, async ( t ) => ( reason ? t.skip( reason ) : check() ) );

kitTest( 'the text and the image of the active slide move', async () => {
	assert.deepEqual( await animations( { slide: CONVERTED, carousel: 'is-initialized', active: 1 } ), [ 'none', 'none', TEXT, IMAGE ] );
} );

kitTest( 'the first slide moves before the carousel starts', async () => {
	assert.deepEqual( await animations( { slide: CONVERTED } ), [ TEXT, IMAGE, 'none', 'none' ] );
} );

kitTest( 'gallery slides and other carousels do not move', async () => {
	assert.deepEqual( await animations( { carousel: 'is-initialized', active: 0 } ), NONE );
	assert.deepEqual( await animations( {} ), NONE );
} );

kitTest( 'slides do not move in the editor', async () => {
	assert.deepEqual( await animations( { slide: `${ CONVERTED } block-editor-block-list__block`, active: 0 } ), NONE );
} );

kitTest( 'slides do not move with reduced motion', async () => {
	assert.deepEqual( await animations( { slide: CONVERTED, active: 0, motion: 'reduce' } ), NONE );
} );
