#!/usr/bin/env node
/**
 * Compares two gallery captures from `probe.js`: the Divi site (source) and
 * the converted copy (target). Prints, per module case and width, the
 * elements whose box or computed styles differ beyond the tolerances, and
 * writes the same differences to a Markdown and a JSON report.
 *
 * A part's `x` is measured from its case's root. A part's difference that
 * the root has too, with the same values within the tolerance, is reported
 * on the root only.
 * Parts pair by role and text first, so a caption in a `figcaption` pairs
 * with a caption paragraph, and loose text pairs with a paragraph. Parts
 * without a text partner pair in their order.
 *
 * Usage:
 *   node tests/gallery/diff.js <source.json> <target.json>
 *     [--out=gallery-diff] [--tolerance=1] [--box-tolerance=2]
 *     [--ignore=<properties>] [--pages=<names>]
 *
 * - `--out`: report path without extension; writes `<out>.md` and `<out>.json`.
 * - `--tolerance`: pixels and color channel steps that count as equal (rounding).
 * - `--box-tolerance`: pixels of box position and size that count as equal.
 * - `--ignore`: comma-separated properties to leave out, such as `x,height,font-family`.
 * - `--pages`: comma-separated gallery pages to compare.
 *
 * Exit code: 0 when the captures match, 1 when they differ, a page did not
 * load or no case was compared, 2 on a usage or read error.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { parseArgs } = require( './lib' );

/**
 * Box keys compared, as properties.
 */
const BOX = [ 'x', 'width', 'height' ];

/**
 * Roles whose parts hold text, so a part of them without text is empty.
 */
const TEXT_ROLES = new Set( [ 'heading', 'text', 'link', 'item' ] );

/**
 * Converts `rgb()` and `rgba()` to their channels, or null.
 *
 * @param {string} value Computed color.
 * @return {number[]|null} Red, green, blue and alpha (0 to 255).
 */
function channels( value ) {
	const match = value.match( /^rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:\s*[,/]\s*([\d.]+%?))?\s*\)$/ );

	if ( ! match ) {
		return null;
	}

	let alpha = 255;

	if ( undefined !== match[ 4 ] ) {
		alpha = match[ 4 ].endsWith( '%' ) ? parseFloat( match[ 4 ] ) * 2.55 : parseFloat( match[ 4 ] ) * 255;
	}

	return [ Number( match[ 1 ] ), Number( match[ 2 ] ), Number( match[ 3 ] ), Math.round( alpha ) ];
}

/**
 * Writes a computed color as hex, which is shorter to read: `#rrggbb`, with
 * the alpha as `#rrggbbaa` and a fully transparent color as `transparent`.
 *
 * @param {string} value Computed value.
 * @return {string} Readable value.
 */
function readable( value ) {
	return String( value ).replace( /rgba?\([^)]*\)/g, ( color ) => {
		const rgba = channels( color );

		if ( ! rgba ) {
			return color;
		}

		if ( 0 === rgba[ 3 ] ) {
			return 'transparent';
		}

		const hex = rgba.slice( 0, 3 ).map( ( channel ) => Math.round( channel ).toString( 16 ).padStart( 2, '0' ) ).join( '' );

		return '#' + hex + ( rgba[ 3 ] < 255 ? rgba[ 3 ].toString( 16 ).padStart( 2, '0' ) : '' );
	} );
}

/**
 * Returns the first family of a font stack, lower case, without quotes.
 *
 * @param {string} value Computed `font-family`.
 * @return {string} First family.
 */
function firstFamily( value ) {
	return value.split( ',' )[ 0 ].trim().replace( /^["']|["']$/g, '' ).toLowerCase();
}

/**
 * Whether two computed values are equal within the tolerance: lengths in
 * pixels and color channels may differ by the tolerance.
 *
 * @param {string} property  Property.
 * @param {string} source    Source value.
 * @param {string} target    Target value.
 * @param {number} tolerance Tolerance.
 * @return {boolean} Whether the values match.
 */
function same( property, source, target, tolerance ) {
	if ( source === target ) {
		return true;
	}

	if ( 'font-family' === property ) {
		return firstFamily( source ) === firstFamily( target );
	}

	// The gallery pages are left to right, where `start` is `left` and `end` is `right`.
	if ( 'text-align' === property ) {
		const sides = { start: 'left', end: 'right' };

		return ( sides[ source ] ?? source ) === ( sides[ target ] ?? target );
	}

	const sourceColor = channels( source );
	const targetColor = channels( target );

	if ( sourceColor && targetColor ) {
		// Two fully transparent colors match, whatever their channels.
		if ( 0 === sourceColor[ 3 ] && 0 === targetColor[ 3 ] ) {
			return true;
		}

		return sourceColor.every( ( channel, index ) => Math.abs( channel - targetColor[ index ] ) <= tolerance );
	}

	// Compares lists of pixel lengths, such as `10px 4px`, number by number.
	// Values without a unit, such as `opacity` and `font-weight`, compare as text.
	const lengths = /^-?[\d.]+px(\s+-?[\d.]+px)*$/;

	if ( lengths.test( source ) && lengths.test( target ) ) {
		const sourceNumbers = source.split( /\s+/ ).map( parseFloat );
		const targetNumbers = target.split( /\s+/ ).map( parseFloat );

		return (
			sourceNumbers.length === targetNumbers.length &&
			sourceNumbers.every( ( number, index ) => Math.abs( number - targetNumbers[ index ] ) <= tolerance )
		);
	}

	return source.replace( /\s+/g, ' ' ).trim() === target.replace( /\s+/g, ' ' ).trim();
}

/**
 * Whether a border side has no visible line, so its color does not matter.
 *
 * @param {Object} styles Computed styles.
 * @param {string} side   Side: `top`, `right`, `bottom` or `left`.
 * @return {boolean} Whether the side has no line.
 */
function noBorder( styles, side ) {
	return 'none' === styles[ `border-${ side }-style` ] || 0 === parseFloat( styles[ `border-${ side }-width` ] );
}

/**
 * Compares two captured elements.
 *
 * @param {Object} source  Source element.
 * @param {Object} target  Target element.
 * @param {Object} options Tolerances and ignored properties.
 * @return {Array<Object>} Differences: property, source and target values.
 */
function compareElements( source, target, options ) {
	const differences = [];
	const add = ( property, from, to ) => {
		if ( ! options.ignore.has( property ) ) {
			differences.push( { property, source: from, target: to } );
		}
	};

	if ( source.visible !== target.visible ) {
		add( 'visible', source.visible ? 'yes' : 'no', target.visible ? 'yes' : 'no' );
		return differences;
	}

	if ( ! source.visible ) {
		return differences;
	}

	if ( source.tag !== target.tag && /^h[1-6]$/.test( source.tag ) ) {
		add( 'tag', source.tag, target.tag );
	}

	for ( const key of BOX ) {
		if ( Math.abs( source.box[ key ] - target.box[ key ] ) > options.boxTolerance ) {
			add( key, `${ source.box[ key ] }px`, `${ target.box[ key ] }px` );
		}
	}

	if ( ( source.src || target.src ) && source.src !== target.src ) {
		add( 'src', source.src || '(none)', target.src || '(none)' );
	}

	for ( const property of Object.keys( source.styles ) ) {
		const side = property.match( /^border-(top|right|bottom|left)-color$/ );

		if ( side && noBorder( source.styles, side[ 1 ] ) && noBorder( target.styles, side[ 1 ] ) ) {
			continue;
		}

		const from = source.styles[ property ] ?? '';
		const to = target.styles[ property ] ?? '';

		if ( ! same( property, from, to, options.tolerance ) ) {
			add( property, from, to );
		}
	}

	return differences;
}

/**
 * Returns a part with its horizontal position measured from its case's
 * root, so a case that moves as a whole reports the move once.
 *
 * @param {Object} part Captured part.
 * @param {Object} root Captured case root.
 * @return {Object} Part with a relative `box.x`.
 */
function relative( part, root ) {
	return { ...part, box: { ...part.box, x: Math.round( ( part.box.x - root.box.x ) * 10 ) / 10 } };
}

/**
 * Whether a part's difference repeats a root difference: the same property,
 * with both values equal within the tolerance.
 *
 * @param {Object}        difference      Part difference.
 * @param {Array<Object>} rootDifferences Root differences.
 * @param {number}        tolerance       Tolerance.
 * @return {boolean} Whether the root has the difference.
 */
function onRoot( difference, rootDifferences, tolerance ) {
	return rootDifferences.some(
		( root ) =>
			root.property === difference.property &&
			same( root.property, root.source, difference.source, tolerance ) &&
			same( root.property, root.target, difference.target, tolerance )
	);
}

/**
 * Returns the text of a part for pairing: spaces collapsed, or an empty
 * string.
 *
 * @param {Object} part Captured part.
 * @return {string} Text.
 */
function partText( part ) {
	return ( part.text || '' ).replace( /\s+/g, ' ' ).trim();
}

/**
 * Whether two part texts are the same text. The probe keeps the first 40
 * characters, so a text that starts with the other text of at least 10
 * characters is the same text too.
 *
 * @param {string} source Source text.
 * @param {string} target Target text.
 * @return {boolean} Whether the texts match.
 */
function sameText( source, target ) {
	if ( '' === source || '' === target ) {
		return false;
	}

	if ( source === target ) {
		return true;
	}

	const shorter = source.length < target.length ? source : target;
	const longer = shorter === source ? target : source;

	return shorter.length >= 10 && longer.startsWith( shorter );
}

/**
 * Pairs the parts of a source case with the parts of a target case. Parts
 * pair only within a role. A part with text pairs with the first target
 * part of its role with equal text. A part still without a partner then
 * pairs with the first free target part with the same text (see
 * `sameText()`). The other parts pair in their order. A part left over has
 * no partner.
 *
 * @param {Object} from Source parts keyed by label, such as `text#1`.
 * @param {Object} to   Target parts keyed by label.
 * @return {Array<Array<string|null>>} Pairs of source and target labels, with null for no partner.
 */
function pairParts( from, to ) {
	const byRole = ( parts ) => {
		const roles = new Map();

		for ( const label of Object.keys( parts ) ) {
			const role = label.split( '#' )[ 0 ];

			if ( ! roles.has( role ) ) {
				roles.set( role, [] );
			}

			roles.get( role ).push( label );
		}

		for ( const labels of roles.values() ) {
			labels.sort( ( a, b ) => Number( a.split( '#' )[ 1 ] ) - Number( b.split( '#' )[ 1 ] ) );
		}

		return roles;
	};

	const sourceRoles = byRole( from );
	const targetRoles = byRole( to );
	const roles = [ ...new Set( [ ...sourceRoles.keys(), ...targetRoles.keys() ] ) ];
	const pairs = [];

	for ( const role of roles ) {
		const sources = sourceRoles.get( role ) || [];
		const targets = targetRoles.get( role ) || [];
		const partner = new Map();
		const taken = new Set();

		const equalText = ( source, target ) => '' !== source && source === target;

		// Equal texts pair first, so a shorter text cannot take their target.
		for ( const matches of [ equalText, sameText ] ) {
			for ( const label of sources ) {
				if ( partner.has( label ) ) {
					continue;
				}

				const match = targets.find(
					( candidate ) => ! taken.has( candidate ) && matches( partText( from[ label ] ), partText( to[ candidate ] ) )
				);

				if ( match ) {
					partner.set( label, match );
					taken.add( match );
				}
			}
		}

		const restSources = sources.filter( ( label ) => ! partner.has( label ) );
		const restTargets = targets.filter( ( label ) => ! taken.has( label ) );

		restSources.forEach( ( label, index ) => {
			if ( index < restTargets.length ) {
				partner.set( label, restTargets[ index ] );
				taken.add( restTargets[ index ] );
			}
		} );

		for ( const label of sources ) {
			pairs.push( [ label, partner.get( label ) ?? null ] );
		}

		for ( const label of targets ) {
			if ( ! taken.has( label ) ) {
				pairs.push( [ null, label ] );
			}
		}
	}

	return pairs;
}

/**
 * Returns the element name of a row: the part label and tag, with the
 * target's label and tag when they differ from the source's.
 *
 * @param {string|null} sourceLabel Source label.
 * @param {Object|null} sourcePart  Source part.
 * @param {string|null} targetLabel Target label.
 * @param {Object|null} targetPart  Target part.
 * @return {string} Element name.
 */
function elementName( sourceLabel, sourcePart, targetLabel, targetPart ) {
	if ( ! sourcePart || ! targetPart ) {
		return `${ sourceLabel || targetLabel } ${ ( sourcePart || targetPart ).tag }`;
	}

	const name = `${ sourceLabel } ${ sourcePart.tag }`;

	return sourceLabel === targetLabel && sourcePart.tag === targetPart.tag
		? name
		: `${ name } (target ${ targetLabel } ${ targetPart.tag })`;
}

/**
 * Compares two captures.
 *
 * @param {Object} source  Source capture.
 * @param {Object} target  Target capture.
 * @param {Object} options Options.
 * @return {Object} Rows of differences and counts.
 */
function compare( source, target, options ) {
	const rows = [];
	const counts = { cases: 0, differing: new Set(), missing: 0, errors: [] };
	const widths = source.widths.filter( ( width ) => target.widths.includes( width ) );
	const pages = Object.keys( source.pages ).filter(
		( name ) => target.pages[ name ] && ( ! options.pages || options.pages.includes( name ) )
	);

	for ( const name of pages ) {
		const markers = source.pages[ name ].markers;

		for ( const width of widths ) {
			const sourcePage = source.pages[ name ].widths[ width ];
			const targetPage = target.pages[ name ].widths[ width ];

			for ( const [ side, page ] of [ [ 'source', sourcePage ], [ 'target', targetPage ] ] ) {
				if ( page && ( page.error || 200 !== page.status ) ) {
					counts.errors.push( `${ side } ${ name } @${ width }: ${ page.error || `HTTP ${ page.status }` }` );
				}
			}

			if ( ! sourcePage || ! targetPage ) {
				continue;
			}

			for ( const marker of markers ) {
				const from = sourcePage.cases[ marker ];
				const to = targetPage.cases[ marker ];

				if ( ! from && ! to ) {
					continue;
				}

				counts.cases++;

				const push = ( element, difference ) => {
					rows.push( { page: name, case: marker, width, element, ...difference } );
					counts.differing.add( marker );
				};

				if ( ! from || ! to ) {
					push( 'case', { property: 'found', source: from ? 'yes' : 'no', target: to ? 'yes' : 'no' } );
					counts.missing++;
					continue;
				}

				const rootDifferences = compareElements( from, to, options );

				for ( const difference of rootDifferences ) {
					push( 'root', difference );
				}

				if ( ! from.visible || ! to.visible ) {
					continue;
				}

				for ( const [ sourceLabel, targetLabel ] of pairParts( from.parts, to.parts ) ) {
					const sourcePart = sourceLabel ? from.parts[ sourceLabel ] : null;
					const targetPart = targetLabel ? to.parts[ targetLabel ] : null;
					const element = elementName( sourceLabel, sourcePart, targetLabel, targetPart );

					if ( ! sourcePart || ! targetPart ) {
						const text = ( sourcePart || targetPart ).text;
						const role = ( sourceLabel || targetLabel ).split( '#' )[ 0 ];
						// A text part without text is an empty element, such as an empty paragraph.
						let found = '';

						if ( text ) {
							found = ` "${ text }"`;
						} else if ( TEXT_ROLES.has( role ) ) {
							found = ' (no text)';
						}

						push( element, {
							property: 'found',
							source: sourcePart ? `yes${ found }` : 'no',
							target: targetPart ? `yes${ found }` : 'no',
						} );
						continue;
					}

					const differences = compareElements(
						relative( sourcePart, from ),
						relative( targetPart, to ),
						options
					);

					for ( const difference of differences ) {
						if ( ! onRoot( difference, rootDifferences, options.tolerance ) ) {
							push( element, difference );
						}
					}
				}
			}
		}
	}

	return { rows, counts, widths, pages };
}

/**
 * Groups rows by a key, keeping the first-seen order.
 *
 * @param {Array<Object>} rows Rows.
 * @param {Function}      key  Returns the group key of a row.
 * @return {Map<string, Array<Object>>} Rows by key.
 */
function groupBy( rows, key ) {
	const groups = new Map();

	for ( const row of rows ) {
		const value = key( row );

		if ( ! groups.has( value ) ) {
			groups.set( value, [] );
		}

		groups.get( value ).push( row );
	}

	return groups;
}

/**
 * Returns the summary lines.
 *
 * @param {Object} result Comparison result.
 * @return {string[]} Lines.
 */
function summary( result ) {
	const { rows, counts, widths } = result;
	const byProperty = [ ...groupBy( rows, ( row ) => row.property ) ]
		.map( ( [ property, list ] ) => [ property, list.length ] )
		.sort( ( a, b ) => b[ 1 ] - a[ 1 ] )
		.slice( 0, 10 );

	const lines = [];

	if ( 0 === counts.cases ) {
		lines.push( 'No case was compared. Check that both captures hold the same pages and widths.' );
	}

	lines.push(
		`Compared ${ counts.cases } case captures (${ result.pages.length } pages at ${ widths.join( ', ' ) }px).`,
		`${ counts.differing.size } cases differ, with ${ rows.length } differences; ${ counts.missing } case captures are missing on one side.`
	);

	if ( byProperty.length ) {
		lines.push( `Most frequent: ${ byProperty.map( ( [ property, count ] ) => `${ property } ${ count }` ).join( ', ' ) }.` );
	}

	for ( const error of counts.errors ) {
		lines.push( `Load error: ${ error }` );
	}

	return lines;
}

/**
 * Returns the console report: one block per case, one line per width and
 * element.
 *
 * @param {Object} result Comparison result.
 * @return {string} Report.
 */
function textReport( result ) {
	const lines = [];

	for ( const [ marker, caseRows ] of groupBy( result.rows, ( row ) => row.case ) ) {
		lines.push( `${ marker } (${ caseRows[ 0 ].page })` );

		for ( const [ key, elementRows ] of groupBy( caseRows, ( row ) => `${ row.width }\t${ row.element }` ) ) {
			const [ width, element ] = key.split( '\t' );
			const changes = elementRows.map(
				( row ) => `${ row.property } ${ readable( row.source ) } -> ${ readable( row.target ) }`
			);

			lines.push( `  ${ width.padStart( 4 ) }  ${ element.padEnd( 12 ) } ${ changes.join( '; ' ) }` );
		}
	}

	return [ ...lines, '', ...summary( result ) ].join( '\n' ) + '\n';
}

/**
 * Escapes a value for a Markdown table cell.
 *
 * @param {string} value Value.
 * @return {string} Escaped value.
 */
function cell( value ) {
	return String( value ).replace( /\|/g, '\\|' ).replace( /\n/g, ' ' );
}

/**
 * Returns the Markdown report: a section per page, a table per case.
 *
 * @param {Object} result Comparison result.
 * @param {Object} source Source capture.
 * @param {Object} target Target capture.
 * @return {string} Report.
 */
function markdownReport( result, source, target ) {
	const lines = [
		'# Gallery diff',
		'',
		`- Source: ${ source.url } (${ source.capturedAt })`,
		`- Target: ${ target.url } (${ target.capturedAt })`,
		'',
		...summary( result ).map( ( line ) => `${ line }  ` ),
		'',
	];

	for ( const [ page, pageRows ] of groupBy( result.rows, ( row ) => row.page ) ) {
		lines.push( `## ${ page }`, '' );

		for ( const [ marker, caseRows ] of groupBy( pageRows, ( row ) => row.case ) ) {
			lines.push( `### ${ marker }`, '', '| Width | Element | Property | Source | Target |', '|---|---|---|---|---|' );

			for ( const row of caseRows ) {
				lines.push(
					`| ${ row.width } | ${ cell( row.element ) } | ${ cell( row.property ) } | ${ cell( readable( row.source ) ) } | ${ cell( readable( row.target ) ) } |`
				);
			}

			lines.push( '' );
		}
	}

	return lines.join( '\n' );
}

function main() {
	const args = parseArgs( process.argv.slice( 2 ) );

	if ( 2 !== args._.length ) {
		process.stderr.write(
			'Usage: node tests/gallery/diff.js <source.json> <target.json> [--out=gallery-diff] [--tolerance=1] [--box-tolerance=2] [--ignore=<properties>] [--pages=<names>]\n'
		);
		process.exit( 2 );
	}

	let source;
	let target;

	try {
		source = JSON.parse( fs.readFileSync( args._[ 0 ], 'utf8' ) );
		target = JSON.parse( fs.readFileSync( args._[ 1 ], 'utf8' ) );
	} catch ( error ) {
		process.stderr.write( `Cannot read the captures: ${ error.message }\n` );
		process.exit( 2 );
	}

	const options = {
		tolerance: Number( args.tolerance ?? 1 ),
		boxTolerance: Number( args[ 'box-tolerance' ] ?? 2 ),
		ignore: new Set( ( args.ignore || '' ).split( ',' ).map( ( item ) => item.trim() ).filter( Boolean ) ),
		pages: args.pages ? args.pages.split( ',' ).map( ( name ) => name.trim() ) : null,
	};

	const result = compare( source, target, options );
	const out = args.out || 'gallery-diff';

	fs.mkdirSync( path.dirname( path.resolve( out ) ), { recursive: true } );
	fs.writeFileSync( `${ out }.md`, markdownReport( result, source, target ) );
	fs.writeFileSync(
		`${ out }.json`,
		JSON.stringify(
			{
				source: { url: source.url, capturedAt: source.capturedAt },
				target: { url: target.url, capturedAt: target.capturedAt },
				options: { ...options, ignore: [ ...options.ignore ] },
				cases: result.counts.cases,
				differingCases: [ ...result.counts.differing ],
				missing: result.counts.missing,
				errors: result.counts.errors,
				differences: result.rows,
			},
			null,
			'\t'
		) + '\n'
	);

	process.stdout.write( textReport( result ) );
	process.stdout.write( `Reports: ${ out }.md, ${ out }.json\n` );

	process.exit( result.rows.length > 0 || result.counts.errors.length > 0 || 0 === result.counts.cases ? 1 : 0 );
}

if ( require.main === module ) {
	main();
}

module.exports = { compare, pairParts, sameText, onRoot };
