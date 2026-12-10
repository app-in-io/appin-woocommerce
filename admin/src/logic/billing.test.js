import { describe, expect, it } from 'vitest';
import {
	ACTIVATING,
	ACTIVATION_LIMIT,
	activationStep,
	PLAN_STATUSES,
} from './billing';

describe( 'plan statuses', () => {
	it( 'know the activating status of a paid checkout', () => {
		expect( PLAN_STATUSES ).toContain( 'activating' );
		expect( ACTIVATING ).toBe( 'activating' );
	} );
} );

describe( 'activationStep', () => {
	it( 'polls while the plan activates, within the limit', () => {
		expect( activationStep( 'activating', 1000, 1000 ) ).toBe( 'poll' );
		expect(
			activationStep( 'activating', 1000, 1000 + ACTIVATION_LIMIT - 1 )
		).toBe( 'poll' );
	} );

	it( 'stops at the limit', () => {
		expect(
			activationStep( 'activating', 1000, 1000 + ACTIVATION_LIMIT )
		).toBe( 'timeout' );
	} );

	it( 'does nothing for any other status', () => {
		expect( activationStep( 'active', 0, 0 ) ).toBe( 'none' );
		expect( activationStep( 'trialing', 0, 0 ) ).toBe( 'none' );
		expect( activationStep( undefined, 0, 0 ) ).toBe( 'none' );
	} );
} );
