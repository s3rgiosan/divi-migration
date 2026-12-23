/**
 * Unit tests for the part pairing of `diff.js`. Run with `npm run test:gallery`.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { compare, pairParts, sameText, onRoot } = require( './diff' );

/**
 * Returns a captured part with fixed box and styles.
 *
 * @param {string} tag  Tag name, or `#text` for loose text.
 * @param {string} text Text, or an empty string.
 * @return {Object} Part.
 */
function part( tag, text = '' ) {
	return {
		tag,
		visible: true,
		box: { x: 0, width: 100, height: 20 },
		styles: { 'font-size': '14px' },
		...( text ? { text } : {} ),
	};
}

/**
 * Returns a capture with one page, one width and one case.
 *
 * @param {Object} parts Parts keyed by label.
 * @return {Object} Capture.
 */
function capture( parts ) {
	return {
		widths: [ 900 ],
		pages: {
			text: {
				markers: [ 'dmg-example' ],
				widths: { 900: { status: 200, cases: { 'dmg-example': { ...part( 'div' ), parts } } } },
			},
		},
	};
}

const options = { tolerance: 1, boxTolerance: 2, ignore: new Set(), pages: null };

test( 'a caption pairs with a figcaption, and loose text with a paragraph', () => {
	const from = {
		'text#1': part( 'p' ),
		'text#2': part( 'p', 'Example caption' ),
		'text#3': part( '#text', 'Lorem ipsum dolor sit amet.' ),
		'text#4': part( 'p' ),
		'text#5': part( 'p', 'Ut enim ad minim veniam.' ),
	};
	const to = {
		'text#1': part( 'p' ),
		'text#2': part( 'figcaption', 'Example caption' ),
		'text#3': part( 'p', 'Lorem ipsum dolor sit amet.' ),
		'text#4': part( 'p', 'Ut enim ad minim veniam.' ),
	};

	assert.deepEqual( pairParts( from, to ), [
		[ 'text#1', 'text#1' ],
		[ 'text#2', 'text#2' ],
		[ 'text#3', 'text#3' ],
		[ 'text#4', null ],
		[ 'text#5', 'text#4' ],
	] );
} );

test( 'parts without a text partner pair in their order, within their role', () => {
	const from = { 'text#1': part( 'p', 'Lorem' ), 'text#2': part( 'p', 'Dolor' ), 'text#3': part( 'p' ), 'image#1': part( 'img' ), 'image#2': part( 'img' ) };
	const to = { 'text#1': part( 'p', 'Dolor' ), 'text#2': part( 'p', 'Ipsum' ), 'image#1': part( 'img' ) };

	assert.deepEqual( pairParts( from, to ), [
		[ 'text#1', 'text#2' ],
		[ 'text#2', 'text#1' ],
		[ 'text#3', null ],
		[ 'image#1', 'image#1' ],
		[ 'image#2', null ],
	] );
} );

test( 'a target part without a source partner is listed last in its role', () => {
	assert.deepEqual( pairParts( { 'text#1': part( 'p', 'Lorem' ) }, { 'text#1': part( 'p', 'Lorem' ), 'text#2': part( 'p' ) } ), [
		[ 'text#1', 'text#1' ],
		[ null, 'text#2' ],
	] );
} );

test( 'equal texts pair before a text that only starts another', () => {
	const from = { 'text#1': part( 'p', 'Lorem ipsum' ), 'text#2': part( 'p', 'Lorem ipsum dolor sit amet.' ) };
	const to = { 'text#1': part( 'p', 'Lorem ipsum dolor sit amet.' ) };

	assert.deepEqual( pairParts( from, to ), [
		[ 'text#1', null ],
		[ 'text#2', 'text#1' ],
	] );
} );

test( 'texts match when equal, or when one starts with the other of at least 10 characters', () => {
	assert.equal( sameText( 'Lorem ipsum', 'Lorem ipsum' ), true );
	assert.equal( sameText( 'Lorem ipsum dolor', 'Lorem ipsum dolor sit amet' ), true );
	assert.equal( sameText( 'Lorem', 'Lorem ipsum' ), false );
	assert.equal( sameText( '', '' ), false );
} );

test( 'the report keeps one not found row per part without a partner, and names both labels when they differ', () => {
	const from = capture( {
		'text#1': part( 'p', 'Example caption' ),
		'text#2': part( 'p' ),
		'text#3': part( 'p', 'Ut enim ad minim veniam.' ),
	} );
	const to = capture( {
		'text#1': part( 'figcaption', 'Example caption' ),
		'text#2': part( 'p', 'Ut enim ad minim veniam.' ),
	} );
	const { rows } = compare( from, to, options );

	assert.deepEqual(
		rows.map( ( row ) => [ row.element, row.property, row.source, row.target ] ),
		[ [ 'text#2 p', 'found', 'yes (no text)', 'no' ] ]
	);

	to.pages.text.widths[ 900 ].cases[ 'dmg-example' ].parts[ 'text#2' ].styles[ 'font-size' ] = '22px';

	assert.deepEqual(
		compare( from, to, options ).rows.map( ( row ) => [ row.element, row.property ] ),
		[
			[ 'text#2 p', 'found' ],
			[ 'text#3 p (target text#2 p)', 'font-size' ],
		]
	);
} );

test( 'a part difference that the root has within the tolerance is reported on the root only', () => {
	const root = [ { property: 'line-height', source: '23.8px', target: '30.8px' } ];

	assert.equal( onRoot( { property: 'line-height', source: '23.8px', target: '30.7969px' }, root, 1 ), true );
	assert.equal( onRoot( { property: 'line-height', source: '23.8px', target: '16.8px' }, root, 1 ), false );
	assert.equal( onRoot( { property: 'font-size', source: '23.8px', target: '30.8px' }, root, 1 ), false );
} );
