/**
 * Playwright's Chromium, from the first of its packages that is installed:
 * `@playwright/test`, `playwright` or `playwright-core`.
 */
const PACKAGES = [ '@playwright/test', 'playwright', 'playwright-core' ];

/**
 * Returns Playwright's Chromium browser type.
 *
 * @param {Function} load Loads a package by name.
 * @return {Object} Browser type.
 */
function loadChromium( load = require ) {
	for ( const name of PACKAGES ) {
		try {
			return load( name ).chromium;
		} catch ( error ) {
			// Another error, such as a broken package, must not look like a missing one.
			if ( 'MODULE_NOT_FOUND' !== error.code || ! error.message.includes( `'${ name }'` ) ) {
				throw error;
			}
		}
	}

	throw new Error( `Playwright is not installed. Install one of these packages: ${ PACKAGES.join( ', ' ) }.` );
}

module.exports = { loadChromium };
