/**
 * Unit tests for the CSV helpers of `lib.js`. Run with `npm run test:gallery`.
 */
const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { parseCsv, convertedIds, seedCounts, conversionGaps } = require( './lib' );

const REPORT = [
	'ID,post_type,title,status,fallback,missing,notes',
	'101,page,"Gallery: lorem",converted,,,"excerpt not written: no Divi excerpt cache"',
	'102,page,"Gallery: ipsum, dolor","skipped: no block editor",,,',
	'103,page,"Gallery: ""sit""",converted,et_pb_contact_form,,"et_pb_contact_form kept: no form plugin',
	'second line"',
	'',
].join( '\n' );

test( 'parseCsv reads quoted fields with commas, quotes and line breaks', () => {
	const rows = parseCsv( REPORT );

	assert.equal( rows.length, 3 );
	assert.equal( rows[ 1 ].title, 'Gallery: ipsum, dolor' );
	assert.equal( rows[ 1 ].status, 'skipped: no block editor' );
	assert.equal( rows[ 1 ].notes, '' );
	assert.equal( rows[ 2 ].title, 'Gallery: "sit"' );
	assert.equal( rows[ 2 ].notes, 'et_pb_contact_form kept: no form plugin\nsecond line' );
} );

test( 'parseCsv reads CRLF line ends and returns no rows for a header only', () => {
	assert.deepEqual( parseCsv( 'ID,status\r\n7,converted\r\n' ), [ { ID: '7', status: 'converted' } ] );
	assert.deepEqual( parseCsv( 'ID,status\n' ), [] );
	assert.deepEqual( parseCsv( '' ), [] );
} );

test( 'convertedIds lists only the posts with the converted status', () => {
	assert.deepEqual( convertedIds( REPORT ), [ '101', '103' ] );
	assert.deepEqual( convertedIds( 'ID,status\n104,"skipped: no block editor"\n' ), [] );
} );

test( 'seedCounts leaves out the row of a skipped kind', () => {
	const csv = [
		'ID,kind,name,status,url',
		'11,media,landscape,created,https://example.com/landscape.png',
		'12,page,text,exists,https://example.com/text/',
		'0,project,,"skipped: no project post type",',
		'',
	].join( '\n' );

	assert.deepEqual( seedCounts( csv ), { items: 2, created: 1, skipped: [ 'project' ] } );
	assert.deepEqual( seedCounts( 'ID,kind,name,status,url\n' ), { items: 0, created: 0, skipped: [] } );
} );

test( 'conversionGaps names the pages with skipped cases and the reasons', () => {
	const csv = [
		'ID,post_type,title,status,fallback,missing,notes',
		'101,page,"Gallery: text",converted,,,"excerpt not written"',
		'102,page,"Gallery: slider",skipped,,outstand/carousel,',
		'104,page,"Gallery: slides",converted,,,"lorem; et_pb_slider slides stacked: no carousel block"',
		'103,page,"Gallery: accordion",converted,et_pb_accordion,,"lorem; et_pb_accordion kept: no accordion plugin"',
		'',
	].join( '\n' );

	assert.deepEqual( conversionGaps( csv ), [
		'Gallery: slider: skipped; block types not registered: outstand/carousel',
		'Gallery: slides: et_pb_slider slides stacked: no carousel block',
		'Gallery: accordion: modules not converted: et_pb_accordion; et_pb_accordion kept: no accordion plugin',
	] );
	assert.deepEqual( conversionGaps( 'ID,status\n' ), [] );
} );
