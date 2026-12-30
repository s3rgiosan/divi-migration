/**
 * Tests for the Playwright package that the gallery scripts load. Run with
 * `npm run test:gallery`.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { loadChromium } = require( './browser' );

/**
 * Returns a loader that knows only some packages.
 *
 * @param {string[]} installed Package names.
 * @return {Function} Loader.
 */
function loader( installed ) {
	return ( name ) => {
		if ( installed.includes( name ) ) {
			return { chromium: name };
		}

		throw Object.assign( new Error( `Cannot find module '${ name }'` ), { code: 'MODULE_NOT_FOUND' } );
	};
}

test( 'loadChromium uses the first Playwright package that is installed', () => {
	assert.equal( loadChromium( loader( [ '@playwright/test', 'playwright', 'playwright-core' ] ) ), '@playwright/test' );
	assert.equal( loadChromium( loader( [ 'playwright', 'playwright-core' ] ) ), 'playwright' );
	assert.equal( loadChromium( loader( [ 'playwright-core' ] ) ), 'playwright-core' );
} );

test( 'loadChromium names the packages when none is installed', () => {
	assert.throws( () => loadChromium( loader( [] ) ), /Playwright is not installed.*playwright-core/ );
} );

test( 'loadChromium passes on the error of a broken package', () => {
	assert.throws(
		() =>
			loadChromium( () => {
				throw new Error( 'Broken package' );
			} ),
		/Broken package/
	);
} );
