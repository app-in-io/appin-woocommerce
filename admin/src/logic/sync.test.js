import { describe, expect, it } from 'vitest';
import {
	driftKind,
	extraCause,
	sentPercent,
	shouldPoll,
	storeHealth,
} from './sync';

describe( 'shouldPoll', () => {
	it( 'polls while a run is in progress or jobs are pending', () => {
		expect( shouldPoll( { running: true, pending: 0 } ) ).toBe( true );
		expect( shouldPoll( { running: false, pending: 3 } ) ).toBe( true );
	} );

	it( 'stops when idle', () => {
		expect( shouldPoll( { running: false, pending: 0 } ) ).toBe( false );
		expect( shouldPoll( null ) ).toBe( false );
	} );
} );

describe( 'sentPercent', () => {
	it( 'is the share of published products sent', () => {
		expect( sentPercent( { published: 200, synced: 50 } ) ).toBe( 25 );
	} );

	it( 'is complete for an empty store that is not running', () => {
		expect(
			sentPercent( { published: 0, synced: 0, running: false } )
		).toBe( 100 );
		expect(
			sentPercent( { published: 0, synced: 0, running: true } )
		).toBe( 0 );
	} );
} );

describe( 'driftKind', () => {
	it( 'is null without drift', () => {
		expect(
			driftKind( { drift: false, indexed: 1, synced: 10 } )
		).toBeNull();
	} );

	it( 'names a shortfall when the index has fewer products', () => {
		expect( driftKind( { drift: true, indexed: 8, synced: 10 } ) ).toBe(
			'shortfall'
		);
	} );

	it( 'names a failed run otherwise', () => {
		expect( driftKind( { drift: true, indexed: null, synced: 10 } ) ).toBe(
			'failed'
		);
	} );
} );

describe( 'storeHealth', () => {
	const idle = {
		running: false,
		operation: 'sync',
		published: 18,
		synced: 18,
		indexed: 18,
		pending: 0,
		drift: false,
	};

	it( 'is ok when every published product can be found', () => {
		expect( storeHealth( idle ) ).toBe( 'ok' );
	} );

	it( 'reports a run or pending jobs before the counts', () => {
		expect( storeHealth( { ...idle, running: true } ) ).toBe( 'syncing' );
		expect(
			storeHealth( { ...idle, running: true, operation: 'delete' } )
		).toBe( 'removing' );
		expect( storeHealth( { ...idle, indexed: 4, pending: 14 } ) ).toBe(
			'syncing'
		);
	} );

	it( 'reports old products in the search', () => {
		expect( storeHealth( { ...idle, synced: 0, indexed: 240 } ) ).toBe(
			'extra'
		);
	} );

	it( 'reports missing products, a failed run and no answer', () => {
		expect( storeHealth( { ...idle, synced: 0, indexed: 0 } ) ).toBe(
			'missing'
		);
		expect( storeHealth( { ...idle, indexed: 10, drift: true } ) ).toBe(
			'problem'
		);
		expect( storeHealth( { ...idle, indexed: null } ) ).toBe( 'unknown' );
		expect( storeHealth( null ) ).toBe( 'loading' );
	} );

	it( 'is empty without published products', () => {
		expect(
			storeHealth( { ...idle, published: 0, synced: 0, indexed: 0 } )
		).toBe( 'empty' );
	} );
} );

describe( 'extraCause', () => {
	it( 'blames auto-sync when it is off', () => {
		expect( extraCause( { auto_sync: false, cleaned: true } ) ).toBe(
			'auto_sync_off'
		);
	} );

	it( 'asks for a sync when no sync removed unpublished products yet', () => {
		expect( extraCause( { auto_sync: true, cleaned: false } ) ).toBe(
			'not_cleaned'
		);
	} );

	it( 'names products the store no longer has after a clean sync', () => {
		expect( extraCause( { auto_sync: true, cleaned: true } ) ).toBe(
			'unknown_products'
		);
	} );
} );
