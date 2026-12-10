import { describe, expect, it } from 'vitest';
import {
	endpointRequired,
	initialModel,
	keyRequired,
	llmChanged,
	llmPayload,
	recommendedModel,
} from './llm';

const savedOpenAi = { provider: 'openai', key_set: true, endpoint_set: false };

describe( 'keyRequired', () => {
	it( 'never needs a key for the plan AI', () => {
		expect( keyRequired( { provider: 'appin' }, savedOpenAi ) ).toBe(
			false
		);
	} );

	it( 'needs a key for a new provider', () => {
		expect( keyRequired( { provider: 'anthropic' }, savedOpenAi ) ).toBe(
			true
		);
	} );

	it( 'keeps the saved key for the same provider', () => {
		expect( keyRequired( { provider: 'openai' }, savedOpenAi ) ).toBe(
			false
		);
	} );

	it( 'needs a key when none is saved', () => {
		expect(
			keyRequired(
				{ provider: 'openai' },
				{ ...savedOpenAi, key_set: false }
			)
		).toBe( true );
	} );

	it( 'needs a key with a new Azure endpoint', () => {
		const saved = {
			provider: 'azure_openai',
			key_set: true,
			endpoint_set: true,
		};

		expect(
			keyRequired( { provider: 'azure_openai', endpoint: '' }, saved )
		).toBe( false );
		expect(
			keyRequired(
				{
					provider: 'azure_openai',
					endpoint: 'https://x.openai.azure.com',
				},
				saved
			)
		).toBe( true );
	} );
} );

describe( 'endpointRequired', () => {
	it( 'is only for Azure without a saved endpoint', () => {
		expect( endpointRequired( { provider: 'openai' }, savedOpenAi ) ).toBe(
			false
		);
		expect(
			endpointRequired( { provider: 'azure_openai' }, savedOpenAi )
		).toBe( true );
		expect(
			endpointRequired(
				{ provider: 'azure_openai' },
				{ provider: 'azure_openai', endpoint_set: true }
			)
		).toBe( false );
	} );
} );

describe( 'llmPayload', () => {
	it( 'sends only the provider for the plan AI', () => {
		expect(
			llmPayload( { provider: 'appin', api_key: 'x', model: 'y' } )
		).toEqual( { provider: 'appin' } );
	} );

	it( 'leaves out an empty key so the saved one stays', () => {
		expect(
			llmPayload( { provider: 'openai', api_key: '  ', model: ' gpt ' } )
		).toEqual( { provider: 'openai', model: 'gpt' } );
	} );

	it( 'sends the Azure fields', () => {
		expect(
			llmPayload( {
				provider: 'azure_openai',
				api_key: 'k',
				model: '',
				endpoint: 'https://e',
				api_version: '2024',
			} )
		).toEqual( {
			provider: 'azure_openai',
			api_key: 'k',
			model: '',
			endpoint: 'https://e',
			api_version: '2024',
		} );
	} );
} );

describe( 'llmChanged', () => {
	const saved = {
		provider: 'openai',
		model: 'gpt-x',
		api_version: null,
		key_set: true,
	};
	const form = {
		provider: 'openai',
		api_key: '',
		model: 'gpt-x',
		endpoint: '',
		api_version: '',
	};

	it( 'is false for the saved values', () => {
		expect( llmChanged( form, saved ) ).toBe( false );
		expect(
			llmChanged(
				{ provider: 'appin' },
				{ provider: 'appin', model: null }
			)
		).toBe( false );
	} );

	it( 'is true for a new provider, key or model', () => {
		expect( llmChanged( { ...form, provider: 'appin' }, saved ) ).toBe(
			true
		);
		expect( llmChanged( { ...form, api_key: 'sk-new' }, saved ) ).toBe(
			true
		);
		expect( llmChanged( { ...form, model: 'gpt-y' }, saved ) ).toBe( true );
	} );
} );

describe( 'recommended model', () => {
	const saved = {
		provider: 'appin',
		model: null,
		default_model: 'gpt-6-luna',
		default_models: { openai: 'gpt-6-luna', anthropic: 'claude-x' },
	};

	it( 'comes from default_models for every own provider', () => {
		expect( recommendedModel( 'anthropic', saved ) ).toBe( 'claude-x' );
		expect( recommendedModel( 'appin', saved ) ).toBe( '' );
		expect( recommendedModel( 'mistral', saved ) ).toBe( '' );
	} );

	it( 'falls back to default_model of the saved provider', () => {
		const old = { provider: 'openai', default_model: 'gpt-6-luna' };

		expect( recommendedModel( 'openai', old ) ).toBe( 'gpt-6-luna' );
		expect( recommendedModel( 'anthropic', old ) ).toBe( '' );
	} );

	it( 'starts the form with the saved model, else the recommended one', () => {
		expect( initialModel( 'anthropic', saved ) ).toBe( 'claude-x' );
		expect(
			initialModel( 'openai', {
				...saved,
				provider: 'openai',
				model: 'gpt-own',
			} )
		).toBe( 'gpt-own' );
	} );

	it( 'is sent as empty, so the store follows the recommendation', () => {
		const form = { provider: 'anthropic', api_key: 'k', model: 'claude-x' };

		expect( llmPayload( form, saved ).model ).toBe( '' );
		expect(
			llmPayload( { ...form, model: 'claude-big' }, saved ).model
		).toBe( 'claude-big' );
	} );

	it( 'does not count as a change', () => {
		const current = { ...saved, provider: 'anthropic', key_set: true };
		const form = { provider: 'anthropic', api_key: '', model: 'claude-x' };

		expect( llmChanged( form, current ) ).toBe( false );
		expect( llmChanged( form, { ...current, model: 'claude-x' } ) ).toBe(
			false
		);
		expect( llmChanged( { ...form, model: 'other' }, current ) ).toBe(
			true
		);
	} );
} );
