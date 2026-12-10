import {
	createElement,
	Fragment,
	useEffect,
	useState,
} from '@wordpress/element';
import {
	Button,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import {
	AZURE_PROVIDER,
	endpointRequired,
	initialModel,
	keyRequired,
	llmChanged,
	llmPayload,
	PLATFORM_PROVIDER,
	recommendedModel,
} from '../logic/llm';
import { errorMessage, fieldErrors } from '../logic/format';
import ErrorNotice from './ErrorNotice';

/** Provider values of the API's `LlmProvider` enum. Names are brands; they stay as they are. */
const PROVIDERS = [
	{ value: 'openai', label: 'OpenAI' },
	{ value: 'azure_openai', label: 'Azure OpenAI' },
	{ value: 'anthropic', label: 'Anthropic' },
	{ value: 'gemini', label: 'Google Gemini' },
	{ value: 'mistral', label: 'Mistral' },
];

/**
 * "AI provider": the AI in the plan, or the store's own LLM key (BYOK).
 *
 * @param {{onChanged: Function}} props
 */
export default function LlmSection( { onChanged } ) {
	const [ saved, setSaved ] = useState( null );
	const [ form, setForm ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ done, setDone ] = useState( false );

	const fill = ( settings ) => {
		setSaved( settings );
		setForm( {
			provider: settings.provider,
			api_key: '',
			model: initialModel( settings.provider, settings ),
			endpoint: '',
			api_version: settings.api_version ?? '',
		} );
	};

	useEffect( () => {
		api( '/llm' )
			.then( fill )
			.catch( ( failure ) =>
				setError(
					errorMessage(
						failure,
						__(
							'Could not load the AI provider.',
							'appinio-search'
						)
					)
				)
			);
	}, [] );

	if ( ! form ) {
		return error ? (
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>
		) : (
			<Spinner />
		);
	}

	const set = ( patch ) => {
		setDone( false );
		setForm( { ...form, ...patch } );
	};

	const save = async () => {
		setBusy( true );
		setError( null );
		setErrors( {} );

		try {
			fill( await api( '/llm', llmPayload( form, saved ), 'PUT' ) );
			setDone( true );
			onChanged();
		} catch ( failure ) {
			setErrors( fieldErrors( failure ) );
			setError(
				errorMessage(
					failure,
					__( 'Could not save the AI provider.', 'appinio-search' )
				)
			);
		} finally {
			setBusy( false );
		}
	};

	const own = form.provider !== PLATFORM_PROVIDER;
	const sameProvider = form.provider === saved.provider;

	return (
		<div className="appinio-llm appinio-stack">
			<p className="description">
				{ __(
					'The AI search uses Appinio AI, which your plan includes. Most stores keep it. To use your own AI account instead, choose its provider and enter its API key. Then your provider bills the AI costs, and the AI token limit no longer applies.',
					'appinio-search'
				) }
			</p>
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>
			{ done && (
				<Notice status="success" onRemove={ () => setDone( false ) }>
					{ __( 'AI provider saved.', 'appinio-search' ) }
				</Notice>
			) }
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'AI provider', 'appinio-search' ) }
				value={ form.provider }
				options={ [
					{
						value: PLATFORM_PROVIDER,
						label: __(
							'Appinio AI (included in the plan)',
							'appinio-search'
						),
					},
					...PROVIDERS,
				] }
				onChange={ ( provider ) =>
					set( {
						provider,
						api_key: '',
						endpoint: '',
						model: initialModel( provider, saved ),
					} )
				}
			/>
			{ own && (
				<Fragment>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={
							keyRequired( form, saved )
								? __( 'API key (required)', 'appinio-search' )
								: __( 'API key', 'appinio-search' )
						}
						type="password"
						autoComplete="off"
						value={ form.api_key }
						onChange={ ( value ) => set( { api_key: value } ) }
						help={
							errors.api_key ??
							( sameProvider && saved.key_last4
								? sprintf(
										/* translators: %s: last four characters of the saved key. */
										__(
											'A key ending in …%s is saved. Leave empty to keep it. Appinio checks a new key before it saves it.',
											'appinio-search'
										),
										saved.key_last4
									)
								: __(
										'Appinio checks the key with your provider before it saves it. The key is stored encrypted and is never shown again.',
										'appinio-search'
									) )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Model', 'appinio-search' ) }
						value={ form.model }
						onChange={ ( value ) => set( { model: value } ) }
						help={
							errors.model ??
							( recommendedModel( form.provider, saved )
								? sprintf(
										/* translators: %s: model name. */
										__(
											'Appinio recommends %s for this provider. Change it only when you need another model of your provider.',
											'appinio-search'
										),
										recommendedModel( form.provider, saved )
									)
								: __(
										'Leave empty for the default model of the provider.',
										'appinio-search'
									) )
						}
					/>
					{ form.provider === AZURE_PROVIDER && (
						<Fragment>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={
									endpointRequired( form, saved )
										? __(
												'Endpoint (required)',
												'appinio-search'
											)
										: __( 'Endpoint', 'appinio-search' )
								}
								type="url"
								value={ form.endpoint }
								placeholder="https://your-resource.openai.azure.com"
								onChange={ ( value ) =>
									set( { endpoint: value } )
								}
								help={
									errors.endpoint ??
									( sameProvider && saved.endpoint_set
										? __(
												'An endpoint is saved. Leave empty to keep it. A new endpoint also needs the key again.',
												'appinio-search'
											)
										: __(
												'The https address of your Azure OpenAI resource.',
												'appinio-search'
											) )
								}
							/>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __( 'API version', 'appinio-search' ) }
								value={ form.api_version }
								onChange={ ( value ) =>
									set( { api_version: value } )
								}
								help={
									errors.api_version ??
									__(
										'Leave empty for the default version.',
										'appinio-search'
									)
								}
							/>
						</Fragment>
					) }
				</Fragment>
			) }
			{ llmChanged( form, saved ) && (
				<div className="appinio-actions">
					<Button
						__next40pxDefaultSize
						variant="primary"
						onClick={ save }
						isBusy={ busy }
						disabled={ busy }
					>
						{ __( 'Save AI provider', 'appinio-search' ) }
					</Button>
				</div>
			) }
		</div>
	);
}
