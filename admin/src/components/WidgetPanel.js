import {
	createElement,
	createInterpolateElement,
	Fragment,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	ColorPalette,
	Notice,
	RadioControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import {
	hasChanges,
	needsButton,
	savePatch,
	setupSummary,
	SHOW_ALL_AI,
	SHOW_ALL_STANDARD,
	windowStyle,
} from '../logic/widget';

/** The button colours when the merchant chose none (the defaults of the widget's button.ts). */
const DEFAULT_BACKGROUND = '#37b7ff';
const DEFAULT_TEXT = '#ffffff';

/** The search window colours when the merchant chose none (the widget's search/widget.ts). */
const WINDOW_DEFAULTS = {
	light: { accent: '#37b7ff', background: '#ffffff', text: '#1e293b' },
	dark: { accent: '#37b7ff', background: '#1e293b', text: '#f1f5f9' },
};

/** The shortcode of the AI search button (Frontend\SearchButton::SHORTCODE). */
const SHORTCODE = '[appinio_search_button]';

/** The ids of the cards that links on the tab scroll to. */
const OPEN_CARD = 'appinio-open';
const BUTTON_CARD = 'appinio-button';

/**
 * Scroll a card of this tab into view.
 *
 * @param {string} id The card id.
 */
function showCard( id ) {
	document
		.getElementById( id )
		?.scrollIntoView( { behavior: 'smooth', block: 'start' } );
}

/**
 * A shortcode with a "Copy" button. Without the Clipboard API (an http admin), the click
 * selects the text, so the merchant can copy it with the keyboard.
 *
 * @param {{text: string}} props
 */
function CopyCode( { text } ) {
	const [ copied, setCopied ] = useState( false );
	const code = useRef( null );

	const copy = async () => {
		try {
			await window.navigator.clipboard.writeText( text );
			setCopied( true );
			window.setTimeout( () => setCopied( false ), 2000 );
		} catch {
			const node = code.current;
			const range = node.ownerDocument.createRange();
			const selection = node.ownerDocument.defaultView.getSelection();

			range.selectNodeContents( node );
			selection.removeAllRanges();
			selection.addRange( range );
		}
	};

	return (
		<span className="appinio-copy">
			<code ref={ code }>{ text }</code>
			<Button size="small" variant="secondary" onClick={ copy }>
				{ copied
					? __( 'Copied', 'appinio-search' )
					: __( 'Copy', 'appinio-search' ) }
			</Button>
		</span>
	);
}

/**
 * The sentence for each fact of `setupSummary()`.
 *
 * @return {Object<string, string>} Fact key => sentence.
 */
function summaryTexts() {
	return {
		field_opens_ai: __(
			'A click in the search field opens the AI search.',
			'appinio-search'
		),
		field_standard: __(
			'The search field keeps your standard search. It does not open the AI search.',
			'appinio-search'
		),
		button: __(
			'The AI search button opens the AI search wherever you add it.',
			'appinio-search'
		),
		form_results_ai: __(
			'A search from the search field (Enter) shows AI results.',
			'appinio-search'
		),
		form_results_standard: __(
			'A search from the search field (Enter) shows the standard results of your store.',
			'appinio-search'
		),
		show_all_ai: __(
			'"Show all results" in the AI search window shows AI results.',
			'appinio-search'
		),
		show_all_standard: __(
			'"Show all results" in the AI search window shows the standard results of your store.',
			'appinio-search'
		),
	};
}

/**
 * The colour to store: '' while it is the default, so the button follows the widget's
 * default when that changes.
 *
 * @param {?string} value    The picked colour; undefined after "Clear".
 * @param {string}  fallback The default colour.
 * @return {string} Colour or ''.
 */
function ownColour( value, fallback ) {
	return ! value || value.toLowerCase() === fallback ? '' : value;
}

/**
 * The line below a colour field with no stored colour: the default applies. The field
 * itself reads "No color selected" (ColorPalette without a value).
 *
 * @param {{value: string, fallback: ?string}} props The stored colour ('' when none) and
 *                                                   the default; null when it depends on
 *                                                   the store ("Auto").
 */
function DefaultHint( { value, fallback } ) {
	if ( value ) {
		return null;
	}

	return (
		<p className="description">
			{ fallback
				? sprintf(
						/* translators: %s: a colour code, e.g. #1E293B. */
						__(
							'No colour set. The default applies: %s.',
							'appinio-search'
						),
						fallback.toUpperCase()
					)
				: __(
						'No colour set. The theme colour applies.',
						'appinio-search'
					) }
		</p>
	);
}

/**
 * Pick an image from the media library for the button icon. `wp.media` comes from
 * `wp_enqueue_media()` on this screen.
 *
 * @param {Function} onSelect Called with `{id, url}`.
 */
function chooseIcon( onSelect ) {
	const media = window.wp?.media;

	if ( ! media ) {
		return;
	}

	const frame = media( {
		title: __( 'Button icon', 'appinio-search' ),
		button: { text: __( 'Use this icon', 'appinio-search' ) },
		library: { type: 'image' },
		multiple: false,
	} );

	frame.on( 'select', () => {
		const attachment = frame.state().get( 'selection' ).first().toJSON();
		const url = attachment.sizes?.thumbnail?.url ?? attachment.url;

		onSelect( { id: attachment.id, url } );
	} );
	frame.open();
}

/**
 * A small sample of the search window, in the widget's own light or dark colours and the
 * owner's window colours. The first card shows the pointer state.
 *
 * @param {{theme: string, values: Object}} props
 */
function WindowSample( { theme, values } ) {
	return (
		<div
			className={ `appinio-window appinio-window--${ theme }` }
			style={ windowStyle( values ) }
		>
			<div className="appinio-window__bar">
				<svg
					width="14"
					height="14"
					viewBox="0 0 24 24"
					aria-hidden="true"
				>
					<circle
						cx="11"
						cy="11"
						r="7"
						fill="none"
						stroke="currentColor"
						strokeWidth="2"
					/>
					<path
						d="M20 20l-4-4"
						stroke="currentColor"
						strokeWidth="2"
						strokeLinecap="round"
					/>
				</svg>
				{ __( 'warm winter jacket', 'appinio-search' ) }
			</div>
			{ [ 0, 1, 2 ].map( ( row ) => (
				<div
					className={ `appinio-window__card${
						row === 0 ? ' is-hover' : ''
					}` }
					key={ row }
				>
					<span className="appinio-window__img" />
					<span className="appinio-window__lines">
						<span />
						<span className="is-short" />
					</span>
					<span className="appinio-window__price" />
				</div>
			) ) }
			<span className="appinio-window__all">
				{ __( 'Show all results', 'appinio-search' ) }
			</span>
		</div>
	);
}

/**
 * A picture of the AI search button in the saved colours, label and icon.
 *
 * @param {{values: Object, iconOnly: boolean}} props
 */
function ButtonSample( { values, iconOnly = false } ) {
	return (
		<span
			className={ `appinio-preview__button${
				iconOnly ? ' appinio-preview__button--icon' : ''
			}` }
			style={ {
				background: values.appinio_button_color || DEFAULT_BACKGROUND,
				color: values.appinio_button_text_color || DEFAULT_TEXT,
			} }
		>
			{ values.icon_url ? (
				<img src={ values.icon_url } alt="" width="16" height="16" />
			) : (
				<span className="appinio-preview__sparkle">✦</span>
			) }
			{ ! iconOnly &&
				( values.appinio_button_label ||
					__( 'AI search', 'appinio-search' ) ) }
		</span>
	);
}

/**
 * The two things this tab changes, each with a label: the search window (theme) and the
 * optional AI search button (label, colours, icon). Plain pictures, not the real widget.
 *
 * @param {{values: Object, compact: boolean}} props
 */
function Preview( { values, compact } ) {
	const theme = values.appinio_widget_theme;

	return (
		<div className="appinio-samples" aria-hidden="true">
			<div className="appinio-sample">
				<strong className="appinio-sample__label">
					{ __( 'Search window', 'appinio-search' ) }
				</strong>
				{ theme === 'auto' ? (
					<div className="appinio-sample__pair">
						<WindowSample theme="light" values={ values } />
						<WindowSample theme="dark" values={ values } />
					</div>
				) : (
					<WindowSample
						theme={ theme === 'dark' ? 'dark' : 'light' }
						values={ values }
					/>
				) }
				<span className="description">
					{ needsButton( values )
						? __(
								'Opens only from the AI search button.',
								'appinio-search'
							)
						: __(
								'Opens from the search field and from the AI search button.',
								'appinio-search'
							) }{ ' ' }
					{ theme === 'auto' &&
						__(
							'Light on a light store, dark on a dark store.',
							'appinio-search'
						) }
				</span>
			</div>
			{ ! compact && (
				<div className="appinio-sample">
					<strong className="appinio-sample__label">
						{ __( 'AI search button', 'appinio-search' ) }
					</strong>
					<div className="appinio-sample__stage appinio-sample__styles">
						<span className="appinio-sample__style">
							<ButtonSample values={ values } />
							<span className="description">
								{ __( 'Icon and text', 'appinio-search' ) }
							</span>
						</span>
						<span className="appinio-sample__style">
							<ButtonSample values={ values } iconOnly />
							<span className="description">
								{ __( 'Icon only', 'appinio-search' ) }
							</span>
						</span>
					</div>
					<span className="description">
						{ __(
							'Shows only where you add it. A click opens the same search window.',
							'appinio-search'
						) }
					</span>
				</div>
			) }
		</div>
	);
}

/**
 * "How the search works now": the setup the values on the tab give, in plain sentences.
 *
 * @param {{values: Object}} props
 */
function SetupSummary( { values } ) {
	const texts = summaryTexts();

	return (
		<Card className="appinio-summary">
			<CardHeader>
				<h2 className="appinio-card__title">
					{ __( 'How the search works now', 'appinio-search' ) }
				</h2>
			</CardHeader>
			<CardBody>
				<ul className="appinio-list">
					{ setupSummary( values ).map( ( fact ) => (
						<li key={ fact }>{ texts[ fact ] }</li>
					) ) }
				</ul>
			</CardBody>
		</Card>
	);
}

/**
 * A link button that scrolls to the card "Add the AI search button".
 *
 * @param {{children: Object}} props
 */
function ToButtonCard( { children } ) {
	return (
		<Button variant="link" onClick={ () => showCard( BUTTON_CARD ) }>
			{ children }
		</Button>
	);
}

/**
 * The widget settings. Used by the Widget tab and by the last wizard step. The order follows
 * the owner's decisions: how visitors open the AI search, which results they see, how to add
 * the button, and last the look.
 *
 * @param {Object}   props
 * @param {Object}   props.settings  Saved values from `GET /settings`.
 * @param {Function} props.onSave    Saves a patch; returns a promise.
 * @param {string}   props.saveLabel Text on the save button.
 * @param {boolean}  props.compact   The wizard shows only the way to open and the theme.
 */
export default function WidgetPanel( {
	settings,
	onSave,
	saveLabel,
	compact = false,
} ) {
	const [ values, setValues ] = useState( settings );
	const [ selectorMode, setSelectorMode ] = useState(
		settings.appinio_search_selector ? 'custom' : 'auto'
	);
	const [ busy, setBusy ] = useState( false );

	useEffect( () => setValues( settings ), [ settings ] );

	const set = ( patch ) => setValues( { ...values, ...patch } );
	const onlyButton = needsButton( values );
	const changed = hasChanges( savePatch( values, selectorMode ), settings );

	const save = async () => {
		setBusy( true );

		try {
			await onSave( savePatch( values, selectorMode ) );
		} finally {
			setBusy( false );
		}
	};

	const card = ( title, children, id = undefined ) => (
		<Card id={ id } className="appinio-anchor">
			<CardHeader>
				<h2 className="appinio-card__title">{ title }</h2>
			</CardHeader>
			<CardBody className="appinio-stack">{ children }</CardBody>
		</Card>
	);

	const windowDefaults =
		WINDOW_DEFAULTS[
			values.appinio_widget_theme === 'dark' ? 'dark' : 'light'
		];

	/**
	 * The default of a search window colour under the current theme. Null with "Auto" when
	 * the light and the dark default differ: then the store decides.
	 *
	 * @param {string} key accent, background or text.
	 * @return {?string} Colour or null.
	 */
	const windowDefault = ( key ) =>
		values.appinio_widget_theme === 'auto' &&
		WINDOW_DEFAULTS.light[ key ] !== WINDOW_DEFAULTS.dark[ key ]
			? null
			: windowDefaults[ key ];

	/**
	 * A colour field of the search window. Only "Clear" stores '' (the default). A picked
	 * colour is stored even when it equals the default of the current theme: it applies to
	 * the light and the dark theme, so white stays white on a dark store too.
	 *
	 * @param {string}  option   The option name.
	 * @param {?string} fallback The default colour of the current theme, named while empty.
	 * @param {string}  legend   The field label.
	 * @param {string}  help     The text below the field.
	 */
	const windowColour = ( option, fallback, legend, help ) => (
		<fieldset className="appinio-color">
			<legend>{ legend }</legend>
			<ColorPalette
				colors={ [] }
				value={ values[ option ] || undefined }
				onChange={ ( value ) => set( { [ option ]: value || '' } ) }
				clearable
			/>
			<DefaultHint value={ values[ option ] } fallback={ fallback } />
			<p className="description">{ help }</p>
		</fieldset>
	);

	const resultOptions = ( ai, standard ) => [
		{ value: ai, label: __( 'AI results', 'appinio-search' ) },
		{ value: standard, label: __( 'Standard results', 'appinio-search' ) },
	];

	return (
		<div className="appinio-panel appinio-widget">
			<div className="appinio-widget__form appinio-cards">
				{ card(
					__( 'How visitors open the AI search', 'appinio-search' ),
					<Fragment>
						<RadioControl
							__nextHasNoMarginBottom
							label={ __(
								'Choose how visitors open the AI search window',
								'appinio-search'
							) }
							hideLabelFromVision
							selected={ onlyButton ? 'button' : 'both' }
							options={ [
								{
									value: 'both',
									label: __(
										'Search field and AI search button',
										'appinio-search'
									),
									description: __(
										'A click in the search field of your store opens the AI search. The plugin finds the search field of most themes by itself. The AI search button also opens it, wherever you add it.',
										'appinio-search'
									),
								},
								{
									value: 'button',
									label: __(
										'Only the AI search button',
										'appinio-search'
									),
									description: __(
										'The search field of your store keeps your standard search, as before. Visitors open the AI search with the AI search button.',
										'appinio-search'
									),
								},
							] }
							onChange={ ( value ) =>
								set( { appinio_field_opens: value === 'both' } )
							}
						/>
						{ onlyButton && (
							<Notice status="warning" isDismissible={ false }>
								{ compact
									? __(
											'Add the AI search button later on the Widget tab. Without it, visitors cannot open the AI search.',
											'appinio-search'
										)
									: createInterpolateElement(
											__(
												'Add the AI search button to your pages. Without it, visitors cannot open the AI search. <a>How to add the button</a>',
												'appinio-search'
											),
											{ a: <ToButtonCard /> }
										) }
							</Notice>
						) }
						{ compact && ! onlyButton && (
							<p className="description">
								{ __(
									'Later, on the Widget tab, you can also add an AI search button to your pages.',
									'appinio-search'
								) }
							</p>
						) }
						{ ! onlyButton && (
							<details
								className="appinio-details"
								open={ selectorMode === 'custom' }
							>
								<summary>
									{ __(
										'The AI search does not open?',
										'appinio-search'
									) }
								</summary>
								<p className="description">
									{ __(
										'Some themes hide their search field from the plugin. Then there are two fixes.',
										'appinio-search'
									) }
								</p>
								<ol className="appinio-list">
									<li>
										{ compact
											? __(
													'The easiest: add the AI search button. You can do it later on the Widget tab.',
													'appinio-search'
												)
											: createInterpolateElement(
													__(
														'The easiest: add the AI search button. <a>How to add the button</a>',
														'appinio-search'
													),
													{ a: <ToButtonCard /> }
												) }
									</li>
									<li>
										{ __(
											'Or enter the CSS selector of your search field below. Ask your web developer for it.',
											'appinio-search'
										) }
									</li>
								</ol>
								<RadioControl
									__nextHasNoMarginBottom
									label={ __(
										'How the plugin finds the field',
										'appinio-search'
									) }
									selected={ selectorMode }
									options={ [
										{
											value: 'auto',
											label: __(
												'Find it automatically',
												'appinio-search'
											),
										},
										{
											value: 'custom',
											label: __(
												'Custom CSS selector',
												'appinio-search'
											),
										},
									] }
									onChange={ setSelectorMode }
								/>
								{ selectorMode === 'custom' && (
									<TextControl
										__next40pxDefaultSize
										__nextHasNoMarginBottom
										label={ __(
											'CSS selector',
											'appinio-search'
										) }
										help={ __(
											'For example: #search-input or .header .search-field',
											'appinio-search'
										) }
										value={ values.appinio_search_selector }
										onChange={ ( value ) =>
											set( {
												appinio_search_selector: value,
											} )
										}
									/>
								) }
							</details>
						) }
					</Fragment>,
					OPEN_CARD
				) }

				{ ! compact &&
					card(
						__( 'Search results', 'appinio-search' ),
						<Fragment>
							<p className="description">
								{ __(
									'Choose which results visitors see on the search results page. AI results: products from the AI search, and pages and posts from your standard search. Standard results: the page your store shows without this plugin.',
									'appinio-search'
								) }
							</p>
							<RadioControl
								__nextHasNoMarginBottom
								label={ __(
									'After a search from the search field (Enter)',
									'appinio-search'
								) }
								help={ __(
									'Choose standard results when another plugin builds this page, or when you keep your standard search.',
									'appinio-search'
								) }
								selected={
									values.appinio_results_page === false
										? 'standard'
										: 'ai'
								}
								options={ resultOptions( 'ai', 'standard' ) }
								onChange={ ( value ) =>
									set( {
										appinio_results_page: value === 'ai',
									} )
								}
							/>
							<RadioControl
								__nextHasNoMarginBottom
								label={ __(
									'After "Show all results" in the AI search window',
									'appinio-search'
								) }
								help={ __(
									'AI results show the same products as the AI search window.',
									'appinio-search'
								) }
								selected={
									values.appinio_show_all ===
									SHOW_ALL_STANDARD
										? SHOW_ALL_STANDARD
										: SHOW_ALL_AI
								}
								options={ resultOptions(
									SHOW_ALL_AI,
									SHOW_ALL_STANDARD
								) }
								onChange={ ( value ) =>
									set( { appinio_show_all: value } )
								}
							/>
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Show AI results in the search lists of your theme',
									'appinio-search'
								) }
								help={ __(
									'Some themes, for example Jupiter X, do not use the standard list on the search results page. They search again and make their own list of products. That list shows only products whose name or description contains the exact words of the visitor. A small typo then shows "No results", although the AI search found products. When this setting is on, the lists of your theme show the same products as the AI search. Keep it on. Turn it off only if the search results page shows wrong products after you turn it on.',
									'appinio-search'
								) }
								checked={ values.appinio_theme_lists !== false }
								onChange={ ( value ) =>
									set( { appinio_theme_lists: value } )
								}
							/>
						</Fragment>
					) }

				{ ! compact &&
					card(
						__( 'Add the AI search button', 'appinio-search' ),
						<Fragment>
							<p className="description">
								{ __(
									'A button that opens the AI search. It shows only where you add it. Add it in one of these ways:',
									'appinio-search'
								) }
							</p>
							<ol className="appinio-list">
								<li>
									{ __(
										'Pages and posts in the block editor: click +, search for "AI search button" and add the block.',
										'appinio-search'
									) }
								</li>
								<li>
									{ __(
										'The header of a block theme: go to Appearance → Editor, open the header and add the block "AI search button".',
										'appinio-search'
									) }
								</li>
								<li>
									{ __(
										'Classic editor, widget areas and page builders: paste this shortcode where the button goes.',
										'appinio-search'
									) }{ ' ' }
									<CopyCode text={ SHORTCODE } />
								</li>
							</ol>
							<details className="appinio-details">
								<summary>
									{ __(
										'Button styles and shortcode options',
										'appinio-search'
									) }
								</summary>
								<ul className="appinio-list">
									<li>
										{ __(
											'Icon and text: the icon and the label. This is the default.',
											'appinio-search'
										) }
									</li>
									<li>
										{ __(
											'Icon only: a small button with the icon. Visitors see the label when they point at the button, and screen readers read it.',
											'appinio-search'
										) }
									</li>
								</ul>
								<p className="description">
									{ __(
										'Choose the style of each button in the block settings (Style). With the shortcode, add variant="icon":',
										'appinio-search'
									) }
								</p>
								<code className="appinio-code">
									[appinio_search_button
									variant=&quot;icon&quot;]
								</code>
								<p className="description">
									{ __(
										'One button with its own label: set Label in the block settings, or add it to the shortcode:',
										'appinio-search'
									) }
								</p>
								<code className="appinio-code">
									[appinio_search_button label=&quot;Find a
									product&quot;]
								</code>
							</details>
						</Fragment>,
						BUTTON_CARD
					) }

				{ card(
					__( 'Search window look', 'appinio-search' ),
					<Fragment>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Widget theme', 'appinio-search' ) }
							help={ __(
								'The light or dark look of the search window. "Auto" follows the background of your store. The theme does not change the AI search button.',
								'appinio-search'
							) }
							value={ values.appinio_widget_theme }
							options={ [
								{
									value: 'light',
									label: __( 'Light', 'appinio-search' ),
								},
								{
									value: 'dark',
									label: __( 'Dark', 'appinio-search' ),
								},
								{
									value: 'auto',
									label: __(
										'Auto (match store background)',
										'appinio-search'
									),
								},
							] }
							onChange={ ( value ) =>
								set( { appinio_widget_theme: value } )
							}
						/>
						{ ! compact && (
							<Fragment>
								<div className="appinio-colors">
									{ windowColour(
										'appinio_widget_accent_color',
										windowDefault( 'accent' ),
										__( 'Accent colour', 'appinio-search' ),
										__(
											'Prices, links and the product under the pointer. The default is blue.',
											'appinio-search'
										)
									) }
									{ windowColour(
										'appinio_widget_background_color',
										windowDefault( 'background' ),
										__(
											'Background colour',
											'appinio-search'
										),
										__(
											'The background of the search window. The default follows the theme.',
											'appinio-search'
										)
									) }
									{ windowColour(
										'appinio_widget_text_color',
										windowDefault( 'text' ),
										__( 'Text colour', 'appinio-search' ),
										__(
											'The text of the search window. The default follows the theme.',
											'appinio-search'
										)
									) }
								</div>
								<p className="description">
									{ __(
										'These colours apply to the light and the dark theme. Clear a colour to go back to the default. Make sure that the text and the accent are easy to read on the background. The preview shows the result.',
										'appinio-search'
									) }
								</p>
							</Fragment>
						) }
					</Fragment>
				) }

				{ ! compact &&
					card(
						__( 'AI search button look', 'appinio-search' ),
						<Fragment>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __( 'Button label', 'appinio-search' ) }
								help={ __(
									'Leave empty to show "AI search" in the language of the visitor.',
									'appinio-search'
								) }
								value={ values.appinio_button_label }
								onChange={ ( value ) =>
									set( { appinio_button_label: value } )
								}
							/>
							<div className="appinio-colors">
								<fieldset className="appinio-color">
									<legend>
										{ __(
											'Button colour',
											'appinio-search'
										) }
									</legend>
									<ColorPalette
										colors={ [] }
										value={
											values.appinio_button_color ||
											undefined
										}
										onChange={ ( value ) =>
											set( {
												appinio_button_color: ownColour(
													value,
													DEFAULT_BACKGROUND
												),
											} )
										}
										clearable
									/>
									<DefaultHint
										value={ values.appinio_button_color }
										fallback={ DEFAULT_BACKGROUND }
									/>
									<p className="description">
										{ __(
											'The default is blue. Clear the colour to go back to it.',
											'appinio-search'
										) }
									</p>
								</fieldset>
								<fieldset className="appinio-color">
									<legend>
										{ __(
											'Button text colour',
											'appinio-search'
										) }
									</legend>
									<ColorPalette
										colors={ [] }
										value={
											values.appinio_button_text_color ||
											undefined
										}
										onChange={ ( value ) =>
											set( {
												appinio_button_text_color:
													ownColour(
														value,
														DEFAULT_TEXT
													),
											} )
										}
										clearable
									/>
									<DefaultHint
										value={
											values.appinio_button_text_color
										}
										fallback={ DEFAULT_TEXT }
									/>
									<p className="description">
										{ __(
											'The default is white. Clear the colour to go back to it.',
											'appinio-search'
										) }
									</p>
								</fieldset>
							</div>
							<fieldset className="appinio-icon">
								<legend>
									{ __( 'Button icon', 'appinio-search' ) }
								</legend>
								<div className="appinio-actions">
									<Button
										__next40pxDefaultSize
										variant="secondary"
										onClick={ () =>
											chooseIcon( ( { id, url } ) =>
												set( {
													appinio_button_icon: id,
													icon_url: url,
												} )
											)
										}
									>
										{ __(
											'Choose icon',
											'appinio-search'
										) }
									</Button>
									{ values.appinio_button_icon > 0 && (
										<Button
											__next40pxDefaultSize
											variant="link"
											isDestructive
											onClick={ () =>
												set( {
													appinio_button_icon: 0,
													icon_url: '',
												} )
											}
										>
											{ __( 'Remove', 'appinio-search' ) }
										</Button>
									) }
								</div>
								<p className="description">
									{ __(
										'Replaces the sparkle icon. A small square image, shown at 16 × 16 pixels.',
										'appinio-search'
									) }
								</p>
							</fieldset>
						</Fragment>
					) }

				<div
					className={ `appinio-actions${
						compact ? '' : ' appinio-savebar'
					}` }
				>
					<Button
						__next40pxDefaultSize
						variant="primary"
						onClick={ save }
						isBusy={ busy }
						disabled={ busy }
					>
						{ saveLabel }
					</Button>
					{ ! compact && changed && (
						<span className="appinio-savebar__note">
							{ __(
								'You have unsaved changes.',
								'appinio-search'
							) }
						</span>
					) }
				</div>
			</div>
			<div className="appinio-widget__side">
				{ ! compact && <SetupSummary values={ values } /> }
				<Card className="appinio-widget__preview">
					<CardHeader>
						<h2 className="appinio-card__title">
							{ __( 'Preview', 'appinio-search' ) }
						</h2>
					</CardHeader>
					<CardBody className="appinio-stack">
						<Preview values={ values } compact={ compact } />
						<p className="description">
							{ __(
								'Simplified pictures. Open your store to try the real search.',
								'appinio-search'
							) }
						</p>
					</CardBody>
				</Card>
			</div>
		</div>
	);
}
