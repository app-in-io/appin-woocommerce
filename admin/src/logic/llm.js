/**
 * The AI provider form (own LLM key). Mirrors the API's rule (UpdateLlmRequest): a key
 * provider needs a new key when the provider changes, when no key is saved, or when the
 * Azure endpoint changes. The saved key never goes to a host it was not entered for.
 */

/** Providers that need no key: the AI included in the plan. */
export const PLATFORM_PROVIDER = 'appin';

/** The provider that also needs an endpoint (and has an API version). */
export const AZURE_PROVIDER = 'azure_openai';

/**
 * @param {Object} form  Values in the form: provider, endpoint.
 * @param {Object} saved `GET /llm`: provider, key_set, endpoint_set.
 * @return {boolean} The form must carry a new key.
 */
export function keyRequired( form, saved ) {
	if ( form.provider === PLATFORM_PROVIDER ) {
		return false;
	}

	if ( form.provider !== saved?.provider || ! saved?.key_set ) {
		return true;
	}

	// The API only knows that an endpoint is saved, not which one: a typed endpoint is new.
	return form.provider === AZURE_PROVIDER && Boolean( form.endpoint?.trim() );
}

/**
 * @param {Object} form
 * @param {Object} saved
 * @return {boolean} The form must carry an endpoint.
 */
export function endpointRequired( form, saved ) {
	return (
		form.provider === AZURE_PROVIDER &&
		( form.provider !== saved?.provider || ! saved?.endpoint_set )
	);
}

/**
 * The model Appinio recommends for a provider: `default_models` from `GET /llm`, else
 * `default_model` when it is the saved provider, else ''.
 *
 * @param {string}  provider
 * @param {?Object} saved    `GET /llm`.
 * @return {string} Model or ''.
 */
export function recommendedModel( provider, saved ) {
	if ( provider === PLATFORM_PROVIDER ) {
		return '';
	}

	return (
		saved?.default_models?.[ provider ] ??
		( provider === saved?.provider ? saved?.default_model : '' ) ??
		''
	);
}

/**
 * The model the form starts with for a provider: the saved model of that provider, else
 * the recommended one.
 *
 * @param {string}  provider
 * @param {?Object} saved    `GET /llm`.
 * @return {string} Model or ''.
 */
export function initialModel( provider, saved ) {
	if ( provider === saved?.provider && saved?.model ) {
		return saved.model;
	}

	return recommendedModel( provider, saved );
}

/**
 * The model to send: '' while it is the recommended one, so the store follows Appinio's
 * recommendation when it changes.
 *
 * @param {Object}  form
 * @param {?Object} saved `GET /llm`.
 * @return {string} Model or ''.
 */
function modelToSend( form, saved ) {
	const model = form.model?.trim() ?? '';

	return model === recommendedModel( form.provider, saved ) ? '' : model;
}

/**
 * The body for `PUT /llm`. Empty key or endpoint means "keep the saved one".
 *
 * @param {Object}  form
 * @param {?Object} saved `GET /llm`.
 * @return {Object} Request body.
 */
export function llmPayload( form, saved = null ) {
	if ( form.provider === PLATFORM_PROVIDER ) {
		return { provider: PLATFORM_PROVIDER };
	}

	const payload = {
		provider: form.provider,
		model: modelToSend( form, saved ),
	};

	if ( form.api_key?.trim() ) {
		payload.api_key = form.api_key.trim();
	}

	if ( form.provider === AZURE_PROVIDER ) {
		if ( form.endpoint?.trim() ) {
			payload.endpoint = form.endpoint.trim();
		}
		payload.api_version = form.api_version?.trim() ?? '';
	}

	return payload;
}

/**
 * The form differs from the saved settings, so "Save" has something to do.
 *
 * @param {Object} form
 * @param {Object} saved `GET /llm`.
 * @return {boolean} Something changed.
 */
export function llmChanged( form, saved ) {
	if ( ! saved || form.provider !== saved.provider ) {
		return true;
	}

	if ( form.provider === PLATFORM_PROVIDER ) {
		return false;
	}

	return (
		Boolean( form.api_key?.trim() ) ||
		Boolean( form.endpoint?.trim() ) ||
		modelToSend( form, saved ) !==
			modelToSend(
				{ provider: saved.provider, model: saved.model },
				saved
			) ||
		( form.api_version?.trim() ?? '' ) !== ( saved.api_version ?? '' )
	);
}
