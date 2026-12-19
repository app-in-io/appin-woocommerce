import { describe, expect, it } from 'vitest';
import {
	aiFound,
	analyticsPath,
	formatPeriod,
	formatRate,
	hasNoSearches,
	clickRate,
	foundShare,
	periodDays,
	trendTone,
	trendPercent,
	windowSearches,
} from './analytics';

describe( 'periodDays', () => {
	it( 'keeps a period the API offers, else takes 30 days', () => {
		expect( periodDays( 7 ) ).toBe( 7 );
		expect( periodDays( '90' ) ).toBe( 90 );
		expect( periodDays( 14 ) ).toBe( 30 );
		expect( periodDays( 'all' ) ).toBe( 30 );
		expect( periodDays( undefined ) ).toBe( 30 );
	} );
} );

describe( 'analyticsPath', () => {
	it( 'asks for one period', () => {
		expect( analyticsPath( 7 ) ).toBe( '/analytics?days=7' );
		expect( analyticsPath( '7&site=x' ) ).toBe( '/analytics?days=30' );
	} );
} );

describe( 'formatRate', () => {
	it( 'shows a share as a percent with one decimal', () => {
		expect( formatRate( 0.667 ) ).toBe( '66.7%' );
		expect( formatRate( 1 ) ).toBe( '100%' );
		expect( formatRate( 0 ) ).toBe( '0%' );
	} );

	it( 'shows a dash without searches', () => {
		expect( formatRate( null ) ).toBe( '—' );
		expect( formatRate( undefined ) ).toBe( '—' );
	} );
} );

describe( 'hasNoSearches', () => {
	it( 'is true without an answer or without searches', () => {
		expect( hasNoSearches( null ) ).toBe( true );
		expect( hasNoSearches( { searches: 0 } ) ).toBe( true );
		expect( hasNoSearches( { searches: 3 } ) ).toBe( false );
	} );
} );

describe( 'trendPercent', () => {
	it( 'is the change against the period before, in whole percent', () => {
		expect( trendPercent( 25, 20, 80 ) ).toBe( 25 );
		expect( trendPercent( 18, 20, 80 ) ).toBe( -10 );
		expect( trendPercent( 20, 20, 80 ) ).toBe( 0 );
		expect( trendPercent( 0, 20, 80 ) ).toBe( -100 );
	} );

	it( 'is null without anything to compare with', () => {
		expect( trendPercent( 5, 0, 0 ) ).toBeNull();
		expect( trendPercent( 5, 0, 12 ) ).toBeNull();
		expect( trendPercent( 5, undefined, undefined ) ).toBeNull();
	} );
} );

describe( 'trendTone', () => {
	it( 'is up, down or flat, never more', () => {
		expect( trendTone( 25 ) ).toBe( 'up' );
		expect( trendTone( -10 ) ).toBe( 'down' );
		expect( trendTone( 0 ) ).toBe( 'flat' );
	} );

	it( 'has no tone without a comparison', () => {
		expect( trendTone( null ) ).toBeNull();
	} );
} );

describe( 'aiFound', () => {
	it( 'takes the count of the results page when there is one', () => {
		expect(
			aiFound( { avg_results: 6, results_page_results: 24 } )
		).toEqual( { count: 24, more: false } );
	} );

	it( 'takes the window count below the window limit', () => {
		expect(
			aiFound( { avg_results: 4, results_page_results: null } )
		).toEqual( { count: 4, more: false } );
	} );

	it( 'says there can be more at the window limit', () => {
		expect(
			aiFound( { avg_results: 6, results_page_results: null } )
		).toEqual( { count: 6, more: true } );
	} );

	it( 'takes the most products one search showed, not the average', () => {
		// Searches with 6, 6 and 0 products: the window was full, the average 4 is not a count.
		expect(
			aiFound( {
				avg_results: 4,
				max_results: 6,
				results_page_results: null,
			} )
		).toEqual( { count: 6, more: true } );
	} );

	it( 'takes a results page with no products as zero', () => {
		expect(
			aiFound( {
				avg_results: 6,
				max_results: 6,
				results_page_results: 0,
			} )
		).toEqual( { count: 0, more: false } );
	} );

	it( 'says there can be more at the results page limit', () => {
		expect( aiFound( { results_page_results: 100 } ) ).toEqual( {
			count: 100,
			more: true,
		} );
	} );

	it( 'reads a row without the counts as zero', () => {
		expect( aiFound( {} ) ).toEqual( { count: 0, more: false } );
	} );
} );

describe( 'formatPeriod', () => {
	it( 'gives both dates of the period', () => {
		const text = formatPeriod(
			'2026-11-14T10:00:00+00:00',
			'2026-12-14T10:00:00+00:00'
		);

		expect( text ).toContain( '2026' );
		expect( text ).toContain( '–' );
	} );

	it( 'gives nothing without a date', () => {
		expect( formatPeriod( null, '2026-12-14T10:00:00+00:00' ) ).toBeNull();
		expect( formatPeriod( 'soon', 'later' ) ).toBeNull();
	} );
} );

describe( 'clickRate', () => {
	it( 'is the share of searches with a click, not the clicks', () => {
		// Two clicks in one of two searches: 50%, not 100%.
		expect(
			clickRate( {
				searches: 2,
				product_clicks: 2,
				searches_with_click: 1,
			} )
		).toBe( 0.5 );
	} );

	it( 'has no rate without searches', () => {
		expect(
			clickRate( { searches: 0, searches_with_click: 0 } )
		).toBeNull();
	} );

	it( 'divides by the window searches: the results page records no clicks', () => {
		// 10 searches in all, 4 of them in the window, 1 with a click: 25%.
		expect(
			clickRate( {
				searches: 10,
				window_searches: 4,
				searches_with_click: 1,
			} )
		).toBe( 0.25 );
	} );

	it( 'has no rate when only the results page searched', () => {
		expect(
			clickRate( {
				searches: 3,
				window_searches: 0,
				searches_with_click: 0,
			} )
		).toBeNull();
	} );
} );

describe( 'windowSearches', () => {
	it( 'takes the window searches, or the searches of an API before them', () => {
		expect( windowSearches( { searches: 9, window_searches: 2 } ) ).toBe(
			2
		);
		expect( windowSearches( { searches: 9 } ) ).toBe( 9 );
		expect( windowSearches( null ) ).toBe( 0 );
	} );
} );

describe( 'foundShare', () => {
	it( 'is the share of searches that showed products', () => {
		expect(
			foundShare( { searches: 54, zero_result_searches: 6 } )
		).toBeCloseTo( 0.889, 3 );
	} );

	it( 'has no share without searches', () => {
		expect( foundShare( { searches: 0 } ) ).toBeNull();
	} );
} );
