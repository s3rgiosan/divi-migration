#!/usr/bin/env node
/**
 * Captures the module gallery of one site: for each gallery page and each
 * viewport width, the box and computed styles of every module case (each
 * element with a `dmg-<module>-<case>` class) and of the case's headings,
 * paragraphs, links, images, list items, form fields and media, in document
 * order per role. A case element that has a role itself, such as a Divi
 * button's link, is the first part of that role. Text parts are paragraphs,
 * figure captions, and text outside elements, such as the text next to an
 * image in Divi's caption box: a browser puts that text in an anonymous
 * block box, so the part has the box and the inherited styles of that box.
 *
 * Run it on the Divi site and on the converted copy, then compare the two
 * files with `diff.js`.
 *
 * Usage:
 *   node tests/gallery/probe.js --url=<site URL> --out=<file.json>
 *     [--widths=1440,900,390] [--pages=text,button] [--hide=<selectors>]
 *     [--auth=<user:password>] [--concurrency=4] [--timeout=60000]
 *
 * - `--url`: the site's home URL. Pages load from `<url>/?pagename=dm-gallery/<page>`.
 * - `--widths`: viewport widths in pixels. The height is 900px.
 * - `--pages`: comma-separated gallery pages. Defaults to every fixture in `gallery/fixtures`.
 * - `--hide`: extra CSS selectors to hide, such as a site's own cookie banner.
 * - `--auth`: HTTP basic authentication.
 * - `--concurrency`: pages loaded at the same time.
 * - `--timeout`: page load timeout in milliseconds.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const chromium = require( './browser' ).loadChromium();
const { parseArgs, fixtureMarkers } = require( './lib' );

/**
 * Computed properties recorded for each case and each of its parts.
 */
const PROPERTIES = [
	'display',
	'color',
	'background-color',
	'background-image',
	'font-family',
	'font-size',
	'font-weight',
	'font-style',
	'line-height',
	'letter-spacing',
	'text-transform',
	'text-decoration-line',
	'text-align',
	'padding-top',
	'padding-right',
	'padding-bottom',
	'padding-left',
	'margin-top',
	'margin-right',
	'margin-bottom',
	'margin-left',
	'border-top-width',
	'border-right-width',
	'border-bottom-width',
	'border-left-width',
	'border-top-style',
	'border-right-style',
	'border-bottom-style',
	'border-left-style',
	'border-top-color',
	'border-right-color',
	'border-bottom-color',
	'border-left-color',
	'border-top-left-radius',
	'border-top-right-radius',
	'border-bottom-right-radius',
	'border-bottom-left-radius',
	'box-shadow',
	'opacity',
];

/**
 * Descendant roles, each with its selector. The first `PARTS_PER_ROLE`
 * visible elements of each role are recorded, in document order.
 */
const ROLES = {
	heading: 'h1, h2, h3, h4, h5, h6',
	text: 'p, figcaption',
	link: 'a, button, input[type="submit"]',
	image: 'img',
	item: 'li',
	field: 'input:not([type="submit"]):not([type="hidden"]), textarea, select',
	media: 'video, iframe',
};

/**
 * Most elements recorded per role in each case. Text gets more, as it also
 * holds captions and text outside elements.
 */
const PARTS_PER_ROLE = { default: 5, text: 8 };

/**
 * Elements whose own text outside child elements a browser puts in
 * anonymous block boxes.
 */
const TEXT_CONTAINERS = 'div, section, article, main, aside, header, footer, nav, figure, blockquote, form';

/**
 * Elements hidden on every page: common cookie banners and consent dialogs.
 */
const OVERLAYS = [
	'#cookie-law-info-bar',
	'.cli-modal',
	'#cookie-notice',
	'.cky-consent-container',
	'.cky-overlay',
	'#cmplz-cookiebanner-container',
	'.cmplz-cookiebanner',
	'#CybotCookiebotDialog',
	'#onetrust-consent-sdk',
	'#moove_gdpr_cookie_info_bar',
	'.cookie-notice-container',
	'#catapult-cookie-bar',
	'#BorlabsCookieBox',
	'.borlabs-cookie',
	'#wpadminbar',
];

/**
 * Styles that stop animations and transitions and show Divi's
 * scroll-triggered elements in their final state.
 */
const STILL_CSS = `
*, *::before, *::after { animation-duration: 0s !important; animation-delay: 0s !important; transition: none !important; caret-color: transparent !important; }
.et_animated, .et-waypoint, .et_pb_animation_off { opacity: 1 !important; }
`;

/**
 * Collects the cases on the page. Runs in the browser.
 *
 * @param {Object}   input            Input.
 * @param {string[]} input.properties Computed properties to record.
 * @param {Object}   input.roles      Selectors keyed by role.
 * @param {Object}   input.perRole    Most elements per role: `default`, and a number per role.
 * @param {string}   input.containers Selector of the elements whose loose text is a text part.
 * @return {Object} Cases keyed by marker class.
 */
function collect( { properties, roles, perRole, containers } ) {
	const round = ( value ) => Math.round( value * 10 ) / 10;

	const isVisible = ( element ) =>
		element.checkVisibility( { visibilityProperty: true } ) &&
		element.getClientRects().length > 0;

	// Keeps only the file name of URLs, without WordPress's size suffix, so captures from different hosts compare.
	const fileName = ( url ) =>
		url
			.split( /[?#]/ )[ 0 ]
			.split( '/' )
			.pop()
			.replace( /-\d+x\d+(?=\.[a-z0-9]+$)/i, '' )
			.replace( /-scaled(?=\.[a-z0-9]+$)/i, '' );

	const describe = ( element ) => {
		const rect = element.getBoundingClientRect();
		const computed = getComputedStyle( element );
		const styles = {};

		for ( const property of properties ) {
			styles[ property ] = computed.getPropertyValue( property );
		}

		styles[ 'background-image' ] = styles[ 'background-image' ].replace(
			/url\(["']?([^"')]+)["']?\)/g,
			( match, url ) => `url(${ fileName( url ) })`
		);

		const data = {
			tag: element.tagName.toLowerCase(),
			visible: isVisible( element ),
			box: {
				x: round( rect.left + window.scrollX ),
				width: round( rect.width ),
				height: round( rect.height ),
			},
			styles,
		};

		if ( 'img' === data.tag ) {
			data.src = fileName( element.currentSrc || element.src || '' );
		}

		const text = ( element.innerText || element.value || '' ).replace( /\s+/g, ' ' ).trim();

		if ( text ) {
			data.text = text.slice( 0, 40 );
		}

		return data;
	};

	// Replaced and form elements end a run of loose text, as an image does in a caption box.
	const breaks = new Set( [ 'IMG', 'PICTURE', 'VIDEO', 'AUDIO', 'IFRAME', 'SVG', 'CANVAS', 'INPUT', 'SELECT', 'TEXTAREA', 'BUTTON' ] );

	/*
	 * Returns the runs of text and inline elements in the containers of a
	 * case. A run needs text of its own. A container shown inline is part
	 * of the run of the box around it, so it has no runs of its own.
	 */
	const textRuns = ( root ) => {
		const runs = [];
		const blocks = [ ...( root.matches( containers ) ? [ root ] : [] ), ...root.querySelectorAll( containers ) ]
			.filter( ( block ) => 'inline' !== getComputedStyle( block ).display );

		for ( const block of blocks ) {
			let run = [];
			const end = () => {
				if ( run.some( ( node ) => Node.TEXT_NODE === node.nodeType && '' !== node.textContent.trim() ) ) {
					runs.push( { block, nodes: run } );
				}

				run = [];
			};

			for ( const node of block.childNodes ) {
				if ( Node.TEXT_NODE === node.nodeType ) {
					run.push( node );
				} else if ( Node.ELEMENT_NODE === node.nodeType ) {
					if ( 'inline' === getComputedStyle( node ).display && ! breaks.has( node.tagName.toUpperCase() ) ) {
						run.push( node );
					} else {
						end();
					}
				}
			}

			end();
		}

		return runs;
	};

	/*
	 * Returns the client rects of the text, line breaks and boxes in a run,
	 * in document order. An inline element has no rect of its own here,
	 * because its padding and border do not change the height of a line.
	 */
	const lineRects = ( node ) => {
		const visible = ( rects, isBreak = false ) => [ ...rects ]
			.filter( ( { height } ) => height > 0 )
			.map( ( { left, right, bottom } ) => ( { left, right, bottom, isBreak } ) );

		if ( Node.TEXT_NODE === node.nodeType ) {
			const range = document.createRange();

			range.selectNodeContents( node );

			return visible( range.getClientRects() );
		}

		if ( Node.ELEMENT_NODE !== node.nodeType ) {
			return [];
		}

		const tag = node.tagName.toUpperCase();

		if ( 'BR' === tag || breaks.has( tag ) || ! [ 'inline', 'contents' ].includes( getComputedStyle( node ).display ) ) {
			return visible( node.getClientRects(), 'BR' === tag );
		}

		return [ ...node.childNodes ].flatMap( lineRects );
	};

	/*
	 * Counts the lines of a run. A rect starts a new line when it follows a
	 * line break, or when it goes back towards the start of the line and is
	 * lower than the rect before it. The count does not depend on the
	 * heights of the rects, so lines with overlapping glyph boxes stay
	 * apart, and a small raised or lowered text stays on its line.
	 */
	const countLines = ( nodes, isRtl ) => {
		let lines = 0;
		let last = null;

		for ( const item of nodes.flatMap( lineRects ) ) {
			const goesBack = null !== last && ( isRtl ? item.right > last.left + 1 : item.left < last.right - 1 );

			if ( null === last || last.isBreak || ( goesBack && item.bottom > last.bottom + 1 ) ) {
				lines++;
			}

			last = item;
		}

		return lines;
	};

	/*
	 * Describes a run of loose text as its anonymous block box: the
	 * container's content width, no box model of its own. The height is the
	 * height of the line boxes, as for a paragraph with the same text: the
	 * number of lines times the container's line height. A range box holds
	 * only the glyph boxes, without the half-leading above the first line
	 * and below the last line. With `line-height: normal`, the line box is
	 * the glyph box, so the height is the range box height. When the run is
	 * all of the container's content, the container is the box of the text,
	 * as a paragraph is, so the run has the container's margins.
	 */
	const describeRun = ( { block, nodes } ) => {
		const range = document.createRange();

		range.setStartBefore( nodes[ 0 ] );
		range.setEndAfter( nodes[ nodes.length - 1 ] );

		const rect = range.getBoundingClientRect();
		const blockRect = block.getBoundingClientRect();
		const computed = getComputedStyle( block );
		const lineHeight = parseFloat( computed.getPropertyValue( 'line-height' ) );
		const height = Number.isFinite( lineHeight ) ? countLines( nodes, 'rtl' === computed.getPropertyValue( 'direction' ) ) * lineHeight : rect.height;
		const side = ( name ) => parseFloat( computed.getPropertyValue( name ) ) || 0;
		const whole = nodes.length === [ ...block.childNodes ].filter( ( node ) => Node.COMMENT_NODE !== node.nodeType ).length;
		const styles = {};

		for ( const property of properties ) {
			let value = computed.getPropertyValue( property );

			const ownMargin = whole && /^margin-/.test( property );

			if ( ! ownMargin && ( /^(padding|margin)-/.test( property ) || /^border-.+-(width|radius)$/.test( property ) ) ) {
				value = '0px';
			} else if ( /^border-.+-style$/.test( property ) || 'background-image' === property || 'box-shadow' === property ) {
				value = 'none';
			} else if ( 'background-color' === property ) {
				value = 'rgba(0, 0, 0, 0)';
			} else if ( 'display' === property ) {
				value = 'block';
			} else if ( 'opacity' === property ) {
				value = '1';
			}

			styles[ property ] = value;
		}

		const data = {
			tag: '#text',
			visible: isVisible( block ) && rect.width > 0 && rect.height > 0,
			box: {
				x: round( blockRect.left + side( 'border-left-width' ) + side( 'padding-left' ) + window.scrollX ),
				width: round( block.clientWidth - side( 'padding-left' ) - side( 'padding-right' ) ),
				height: round( height ),
			},
			styles,
		};

		const text = nodes.map( ( node ) => node.textContent ).join( '' ).replace( /\s+/g, ' ' ).trim();

		if ( text ) {
			data.text = text.slice( 0, 40 );
		}

		return data;
	};

	// Sorts elements and runs in document order.
	const firstNode = ( item ) => ( item.nodes ? item.nodes[ 0 ] : item );
	const byPosition = ( a, b ) => ( firstNode( a ).compareDocumentPosition( firstNode( b ) ) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1 );

	const cases = {};
	const elements = document.querySelectorAll( '[class*="dmg-"]' );

	for ( const element of elements ) {
		for ( const marker of element.classList ) {
			if ( ! /^dmg-[a-z0-9-]+$/.test( marker ) ) {
				continue;
			}

			cases[ marker ] ??= [];
			cases[ marker ].push( element );
		}
	}

	const result = {};

	for ( const [ marker, matches ] of Object.entries( cases ) ) {
		// The first visible element is the case; a converted module can hold one element per viewport.
		const root = matches.find( isVisible ) ?? matches[ 0 ];
		const data = describe( root );

		data.count = matches.length;
		data.parts = {};

		if ( data.visible ) {
			for ( const [ role, selector ] of Object.entries( roles ) ) {
				// The root counts as its own first part when it has the role: Divi puts a button's class on its link.
				const candidates = [ ...root.querySelectorAll( selector ) ];

				if ( root.matches( selector ) ) {
					candidates.unshift( root );
				}

				const items = 'text' === role ? [ ...candidates, ...textRuns( root ) ].sort( byPosition ) : candidates;
				const described = items
					.filter( ( item ) => item.nodes || isVisible( item ) )
					.map( ( item ) => ( item.nodes ? describeRun( item ) : describe( item ) ) )
					.filter( ( part ) => part.visible )
					.slice( 0, perRole[ role ] ?? perRole.default );

				described.forEach( ( part, index ) => {
					data.parts[ `${ role }#${ index + 1 }` ] = part;
				} );
			}
		}

		result[ marker ] = data;
	}

	return result;
}

/**
 * Scrolls through the page so lazy images load and scroll-triggered scripts
 * run, then back to the top. Runs in the browser.
 *
 * @return {Promise<void>}
 */
async function scrollThrough() {
	const step = Math.max( 200, window.innerHeight - 100 );

	for ( let y = 0; y < document.documentElement.scrollHeight; y += step ) {
		window.scrollTo( 0, y );
		await new Promise( ( resolve ) => setTimeout( resolve, 60 ) );
	}

	window.scrollTo( 0, 0 );
}

/**
 * Waits for the fonts and the images of the page. Runs in the browser.
 *
 * @return {Promise<void>}
 */
async function settle() {
	await document.fonts.ready;

	await Promise.all(
		[ ...document.images ]
			.filter( ( image ) => ! image.complete )
			.map(
				( image ) =>
					new Promise( ( resolve ) => {
						image.addEventListener( 'load', resolve, { once: true } );
						image.addEventListener( 'error', resolve, { once: true } );
						setTimeout( resolve, 10000 );
					} )
			)
	);
}

/**
 * Captures one page at one width.
 *
 * @param {import('@playwright/test').BrowserContext} context Browser context.
 * @param {string}                                    url     Page URL.
 * @param {Object}                                    options Options.
 * @return {Promise<Object>} Capture of the page.
 */
async function capturePage( context, url, options ) {
	const page = await context.newPage();

	try {
		const response = await page.goto( url, { waitUntil: 'load', timeout: options.timeout } );
		const status = response ? response.status() : 0;

		await page.addStyleTag( {
			content: `${ STILL_CSS }\n${ options.hide.join( ', ' ) } { display: none !important; }`,
		} );
		await page.evaluate( scrollThrough );
		await page
			.waitForLoadState( 'networkidle', { timeout: 15000 } )
			.catch( () => {} );
		await page.evaluate( settle );

		// No element keeps a hover or focus state, such as the lightbox button that shows on an image hover.
		await page.mouse.move( 0, 0 );
		await page.evaluate( () => document.activeElement?.blur?.() );
		await page.waitForTimeout( 500 );

		const cases = await page.evaluate( collect, {
			properties: PROPERTIES,
			roles: ROLES,
			perRole: PARTS_PER_ROLE,
			containers: TEXT_CONTAINERS,
		} );

		return { url: page.url(), status, cases };
	} catch ( error ) {
		return { url, status: 0, error: error.message.split( '\n' )[ 0 ], cases: {} };
	} finally {
		await page.close();
	}
}

/**
 * Runs tasks with a limit on how many run at the same time.
 *
 * @param {Array<Function>} tasks Functions that return promises.
 * @param {number}          limit Most tasks at the same time.
 * @return {Promise<Array>} Results, in task order.
 */
async function runLimited( tasks, limit ) {
	const results = new Array( tasks.length );
	let next = 0;

	const worker = async () => {
		while ( next < tasks.length ) {
			const index = next++;
			results[ index ] = await tasks[ index ]();
		}
	};

	await Promise.all( Array.from( { length: Math.min( limit, tasks.length ) }, worker ) );

	return results;
}

async function main() {
	const args = parseArgs( process.argv.slice( 2 ) );

	if ( ! args.url || ! args.out ) {
		process.stderr.write(
			'Usage: node tests/gallery/probe.js --url=<site URL> --out=<file.json> [--widths=1440,900,390] [--pages=<names>] [--hide=<selectors>] [--auth=<user:password>] [--concurrency=4] [--timeout=60000]\n'
		);
		process.exit( 2 );
	}

	const base = args.url.replace( /\/+$/, '' );
	const widths = ( args.widths || '1440,900,390' ).split( ',' ).map( Number ).filter( Boolean );
	const markers = fixtureMarkers();
	const pages = args.pages ? args.pages.split( ',' ).map( ( name ) => name.trim() ) : Object.keys( markers );
	const unknown = pages.filter( ( name ) => ! markers[ name ] );

	if ( unknown.length ) {
		process.stderr.write( `Unknown gallery page: ${ unknown.join( ', ' ) }.\n` );
		process.exit( 2 );
	}

	const options = {
		timeout: Number( args.timeout || 60000 ),
		hide: [ ...OVERLAYS, ...( args.hide ? [ args.hide ] : [] ) ],
	};
	const started = Date.now();
	const browser = await chromium.launch();
	const capture = {
		url: base,
		capturedAt: new Date().toISOString(),
		widths,
		pages: {},
	};

	try {
		for ( const width of widths ) {
			const [ user, ...password ] = ( args.auth || '' ).split( ':' );
			const context = await browser.newContext( {
				viewport: { width, height: 900 },
				ignoreHTTPSErrors: true,
				reducedMotion: 'reduce',
				httpCredentials: args.auth ? { username: user, password: password.join( ':' ) } : undefined,
			} );

			const results = await runLimited(
				pages.map( ( name ) => () => capturePage( context, `${ base }/?pagename=dm-gallery/${ name }`, options ) ),
				Number( args.concurrency || 4 )
			);

			await context.close();

			results.forEach( ( result, index ) => {
				const name = pages[ index ];
				const missing = markers[ name ].filter( ( marker ) => ! result.cases[ marker ] );

				capture.pages[ name ] ??= { markers: markers[ name ], widths: {} };
				capture.pages[ name ].widths[ width ] = { ...result, missing };

				const problem = result.error || ( 200 !== result.status ? `HTTP ${ result.status }` : '' );
				process.stdout.write(
					`${ String( width ).padStart( 5 ) }  ${ name.padEnd( 18 ) } ${ Object.keys( result.cases ).length } cases` +
						( missing.length ? `, not found: ${ missing.join( ' ' ) }` : '' ) +
						( problem ? `  [${ problem }]` : '' ) +
						'\n'
				);
			} );
		}
	} finally {
		await browser.close();
	}

	fs.mkdirSync( path.dirname( path.resolve( args.out ) ), { recursive: true } );
	fs.writeFileSync( args.out, JSON.stringify( capture, null, '\t' ) + '\n' );

	process.stdout.write(
		`Captured ${ pages.length } pages at ${ widths.join( ', ' ) }px in ${ Math.round( ( Date.now() - started ) / 1000 ) }s: ${ args.out }\n`
	);
}

if ( require.main === module ) {
	main().catch( ( error ) => {
		process.stderr.write( `${ error.stack || error }\n` );
		process.exit( 2 );
	} );
}

module.exports = { collect, PROPERTIES, ROLES, PARTS_PER_ROLE, TEXT_CONTAINERS };
