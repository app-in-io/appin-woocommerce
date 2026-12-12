import { describe, expect, it } from 'vitest';
import {
	hasChanges,
	needsButton,
	savePatch,
	setupSummary,
	windowStyle,
} from './widget';

describe( 'setupSummary', () => {
	it( 'describes the default: AI search everywhere', () => {
		expect( setupSummary( {} ) ).toEqual( [
			'field_opens_ai',
			'button',
			'form_results_ai',
			'show_all_ai',
		] );
	} );

	it( 'describes a store that keeps its standard search', () => {
		expect(
			setupSummary( {
				appinio_field_opens: false,
				appinio_results_page: false,
				appinio_show_all: 'standard',
			} )
		).toEqual( [
			'field_standard',
			'button',
			'form_results_standard',
			'show_all_standard',
		] );
	} );

	it( 'keeps standard form results apart from the AI window link', () => {
		expect(
			setupSummary( {
				appinio_field_opens: false,
				appinio_results_page: false,
				appinio_show_all: 'ai',
			} )
		).toEqual( [
			'field_standard',
			'button',
			'form_results_standard',
			'show_all_ai',
		] );
	} );

	it( 'treats an unknown show-all value as AI results', () => {
		expect( setupSummary( { appinio_show_all: 'x' } )[ 3 ] ).toBe(
			'show_all_ai'
		);
	} );
} );

describe( 'needsButton', () => {
	it( 'is true only when the search field does not open the AI search', () => {
		expect( needsButton( { appinio_field_opens: false } ) ).toBe( true );
		expect( needsButton( { appinio_field_opens: true } ) ).toBe( false );
		expect( needsButton( {} ) ).toBe( false );
	} );
} );

describe( 'savePatch', () => {
	it( 'drops the preview icon URL and the selector in auto mode', () => {
		expect(
			savePatch(
				{
					appinio_button_icon: 7,
					icon_url: 'https://shop.test/i.png',
					appinio_search_selector: '#s',
				},
				'auto'
			)
		).toEqual( { appinio_button_icon: 7, appinio_search_selector: '' } );
	} );

	it( 'keeps a custom selector', () => {
		expect(
			savePatch( { appinio_search_selector: '#s' }, 'custom' )
		).toEqual( { appinio_search_selector: '#s' } );
	} );
} );

describe( 'hasChanges', () => {
	const saved = {
		appinio_field_opens: true,
		appinio_button_label: '',
		icon_url: 'https://shop.test/i.png',
	};

	it( 'is false when nothing differs', () => {
		expect(
			hasChanges(
				{ appinio_field_opens: true, appinio_button_label: '' },
				saved
			)
		).toBe( false );
	} );

	it( 'is true when one value differs', () => {
		expect( hasChanges( { appinio_field_opens: false }, saved ) ).toBe(
			true
		);
	} );

	it( 'treats a missing value as empty', () => {
		expect( hasChanges( { appinio_button_label: undefined }, saved ) ).toBe(
			false
		);
	} );
} );

describe( 'windowStyle', () => {
	it( 'keeps the theme colours while the owner set none', () => {
		expect( windowStyle( {} ) ).toEqual( {} );
	} );

	it( 'colours only the accent when only the accent is set', () => {
		expect(
			windowStyle( { appinio_widget_accent_color: '#1a2b4c' } )
		).toEqual( { '--w-accent': '#1a2b4c' } );
	} );

	it( 'mixes the neutral colours from an own background', () => {
		const style = windowStyle( {
			appinio_widget_background_color: '#fdf6e3',
		} );

		expect( style[ '--w-surface' ] ).toBe( '#fdf6e3' );
		expect( style[ '--w-text' ] ).toBeUndefined();
		expect( style[ '--w-border' ] ).toBe(
			'color-mix(in srgb, var(--w-text) 14%, var(--w-surface))'
		);
	} );

	it( 'mixes the neutral colours from an own text colour', () => {
		const style = windowStyle( { appinio_widget_text_color: '#222222' } );

		expect( style[ '--w-text' ] ).toBe( '#222222' );
		expect( style[ '--w-muted' ] ).toBeDefined();
	} );
} );
