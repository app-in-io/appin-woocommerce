import { describe, expect, it } from 'vitest';
import { quotaLevel, usagePercent, usageRatio } from './usage';

describe( 'usageRatio', () => {
	it( 'is null for an unlimited allowance', () => {
		expect( usageRatio( { used: 5, limit: null } ) ).toBeNull();
		expect( usageRatio( null ) ).toBeNull();
	} );

	it( 'divides the use by the limit', () => {
		expect( usageRatio( { used: 250, limit: 1000 } ) ).toBe( 0.25 );
	} );
} );

describe( 'usagePercent', () => {
	it( 'caps the bar at 100', () => {
		expect( usagePercent( { used: 1500, limit: 1000 } ) ).toBe( 100 );
	} );

	it( 'is 0 for an unlimited allowance', () => {
		expect( usagePercent( { used: 1500, limit: null } ) ).toBe( 0 );
	} );
} );

describe( 'quotaLevel', () => {
	it( 'is ok below 80%', () => {
		expect(
			quotaLevel( {
				requests: { used: 79, limit: 100 },
				tokens: { used: 0, limit: 100 },
			} )
		).toBe( 'ok' );
	} );

	it( 'warns from 80% of either allowance', () => {
		expect(
			quotaLevel( {
				requests: { used: 1, limit: 100 },
				tokens: { used: 80, limit: 100 },
			} )
		).toBe( 'warning' );
	} );

	it( 'is full at 100%', () => {
		expect(
			quotaLevel( {
				requests: { used: 100, limit: 100 },
				tokens: { used: 0, limit: null },
			} )
		).toBe( 'full' );
	} );

	it( 'ignores unlimited allowances', () => {
		expect(
			quotaLevel( {
				requests: { used: 1, limit: 100 },
				tokens: { used: 999999, limit: null },
			} )
		).toBe( 'ok' );
	} );
} );
