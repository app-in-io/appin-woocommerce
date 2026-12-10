import { describe, expect, it } from 'vitest';
import {
	errorMessage,
	fieldErrors,
	formatDate,
	formatPrice,
	futureDate,
	isHttpsUrl,
	maskSecret,
} from './format';

describe( 'formatDate', () => {
	it( 'is empty for a missing or invalid date', () => {
		expect( formatDate( null ) ).toBe( '' );
		expect( formatDate( 'nope' ) ).toBe( '' );
	} );

	it( 'formats a valid date', () => {
		expect( formatDate( '2026-12-09T10:00:00Z' ) ).toMatch( /2026/ );
	} );
} );

describe( 'formatPrice', () => {
	it( 'is empty without an amount or currency', () => {
		expect( formatPrice( null, 'EUR' ) ).toBe( '' );
		expect( formatPrice( 29, '' ) ).toBe( '' );
	} );

	it( 'formats a whole amount without decimals', () => {
		expect( formatPrice( 29, 'EUR' ) ).toMatch( /29/ );
		expect( formatPrice( 29, 'EUR' ) ).not.toMatch( /29[.,]00/ );
	} );
} );

describe( 'maskSecret', () => {
	it( 'shows the prefix only', () => {
		expect( maskSecret( 'sk_live_9f2c' ) ).toBe( 'sk_live_9f2c…' );
		expect( maskSecret( '' ) ).toBe( '' );
	} );
} );

describe( 'errorMessage', () => {
	it( 'uses the route message or the fallback', () => {
		expect( errorMessage( { message: 'No.' }, 'Fallback' ) ).toBe( 'No.' );
		expect( errorMessage( {}, 'Fallback' ) ).toBe( 'Fallback' );
	} );
} );

describe( 'fieldErrors', () => {
	it( 'takes the first message per field', () => {
		expect(
			fieldErrors( {
				data: {
					errors: { api_key: [ 'Required.', 'Other.' ], model: [] },
				},
			} )
		).toEqual( { api_key: 'Required.' } );
		expect( fieldErrors( {} ) ).toEqual( {} );
	} );
} );

describe( 'isHttpsUrl', () => {
	it( 'accepts https only', () => {
		expect( isHttpsUrl( 'https://checkout.stripe.com/x' ) ).toBe( true );
		expect( isHttpsUrl( 'http://checkout.stripe.com/x' ) ).toBe( false );
		expect( isHttpsUrl( 'javascript:alert(1)' ) ).toBe( false );
		expect( isHttpsUrl( null ) ).toBe( false );
	} );
} );

describe( 'futureDate', () => {
	const now = new Date( '2026-12-09T12:00:00Z' );

	it( 'keeps a date after now', () => {
		expect( futureDate( '2027-01-03T00:00:00Z', now ) ).toBe(
			'2027-01-03T00:00:00Z'
		);
	} );

	it( 'drops a past, empty or invalid date', () => {
		expect( futureDate( '2026-10-03T00:00:00Z', now ) ).toBeNull();
		expect( futureDate( null, now ) ).toBeNull();
		expect( futureDate( 'soon', now ) ).toBeNull();
	} );
} );
