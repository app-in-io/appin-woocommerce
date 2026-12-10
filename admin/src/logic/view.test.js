import { describe, expect, it } from 'vitest';
import { firstWizardStep, initialTab, screenFor } from './view';

describe( 'screenFor', () => {
	it( 'shows the wizard without a key or during the first run', () => {
		expect( screenFor( { connected: false, onboarding: false } ) ).toBe(
			'wizard'
		);
		expect( screenFor( { connected: true, onboarding: true } ) ).toBe(
			'wizard'
		);
	} );

	it( 'shows the tabs for a connected store', () => {
		expect( screenFor( { connected: true, onboarding: false } ) ).toBe(
			'tabs'
		);
	} );
} );

describe( 'firstWizardStep', () => {
	it( 'starts at connect without a key, else at the first sync', () => {
		expect( firstWizardStep( { connected: false } ) ).toBe( 'connect' );
		expect( firstWizardStep( { connected: true } ) ).toBe( 'sync' );
	} );
} );

describe( 'initialTab', () => {
	it( 'opens a known tab or the Sync tab', () => {
		expect( initialTab( 'widget' ) ).toBe( 'widget' );
		expect( initialTab( 'evil' ) ).toBe( 'sync' );
		expect( initialTab( undefined ) ).toBe( 'sync' );
	} );
} );
