import {
	createElement,
	Fragment,
	useEffect,
	useState,
} from '@wordpress/element';
import { SelectControl, Spinner } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { errorMessage, formatNumber } from '../logic/format';
import {
	aiFound,
	analyticsPath,
	clickRate,
	DEFAULT_DAYS,
	foundShare,
	formatPeriod,
	formatRate,
	hasNoSearches,
	trendPercent,
	trendTone,
} from '../logic/analytics';
import ErrorNotice from './ErrorNotice';
import Section from './Section';

/**
 * The change of the searches against the period of the same length before. Up is good news;
 * down is said in grey, never in red: a quieter month is not a failure of the search. Without
 * a comparison the line says why.
 *
 * @param {{current: number, previous: ?number, days: number}} props
 */
function SearchesTrend( { current, previous, days } ) {
	if ( previous === null || previous === undefined ) {
		return (
			<span className="appinio-tile__note">
				{ __(
					'No comparison: search data is kept for 3 months.',
					'appinio-search'
				) }
			</span>
		);
	}

	const percent = trendPercent( current, previous, previous );
	const tone = trendTone( percent );

	if ( tone === null ) {
		return (
			<span className="appinio-tile__note">
				{ sprintf(
					/* translators: %d: number of days. */
					__(
						'No searches in the previous %d days to compare with.',
						'appinio-search'
					),
					days
				) }
			</span>
		);
	}

	const texts = {
		up: sprintf(
			/* translators: 1: percent, 2: number of days. */
			__(
				'%1$s%% more searches than in the previous %2$d days',
				'appinio-search'
			),
			percent,
			days
		),
		down: sprintf(
			/* translators: 1: percent, 2: number of days. */
			__(
				'%1$s%% fewer searches than in the previous %2$d days',
				'appinio-search'
			),
			Math.abs( percent ),
			days
		),
		flat: sprintf(
			/* translators: %d: number of days. */
			__(
				'As many searches as in the previous %d days',
				'appinio-search'
			),
			days
		),
	};
	const arrows = { up: '▲ ', down: '▼ ', flat: '' };

	return (
		<span
			className={ `appinio-tile__trend appinio-tile__trend--${ tone }` }
		>
			<span aria-hidden="true">{ arrows[ tone ] }</span>
			{ texts[ tone ] }
		</span>
	);
}

/**
 * One key figure: a label, a big value, and an optional line under it.
 *
 * @param {{label: string, value: string, children: ?Object}} props
 */
function Tile( { label, value, children } ) {
	return (
		<div className="appinio-tile">
			<span className="appinio-tile__label">{ label }</span>
			<strong className="appinio-tile__value">{ value }</strong>
			{ children }
		</div>
	);
}

/**
 * The same share in the period of the same length before. Said as a plain number, not as a
 * percent of a percent; green when the share went up, grey otherwise.
 *
 * @param {{current: ?number, previous: ?number, days: number}} props
 */
function PreviousRate( { current, previous, days } ) {
	if ( typeof previous !== 'number' ) {
		return null;
	}

	const tone = trendTone( ( current ?? 0 ) - previous );

	return (
		<span
			className={ `appinio-tile__trend appinio-tile__trend--${ tone }` }
		>
			{ sprintf(
				/* translators: 1: number of days, 2: percent, e.g. "18.5%". */
				__( 'Previous %1$d days: %2$s', 'appinio-search' ),
				days,
				formatRate( previous )
			) }
		</span>
	);
}

/**
 * The key figures of the period: the searches, then the two shares that say how the search
 * served them. A share is the big number, the count is the line under it.
 *
 * @param {{analytics: Object}} props
 */
function KeyFigures( { analytics } ) {
	const days = analytics.days;
	const searches = analytics.searches ?? 0;
	const found = searches - ( analytics.zero_result_searches ?? 0 );

	return (
		<div className="appinio-tiles">
			<Tile
				label={ __( 'Searches', 'appinio-search' ) }
				value={ formatNumber( searches ) }
			>
				<SearchesTrend
					current={ searches }
					previous={ analytics.previous_searches }
					days={ days }
				/>
			</Tile>
			<Tile
				label={ __( 'Click-through rate', 'appinio-search' ) }
				value={ formatRate( analytics.click_through_rate ) }
			>
				<span className="appinio-tile__note">
					{ sprintf(
						/* translators: 1: searches with a product click, 2: all searches. */
						__(
							'%1$s of %2$s searches led to a product click',
							'appinio-search'
						),
						formatNumber( analytics.searches_with_click ?? 0 ),
						formatNumber( searches )
					) }
				</span>
				<PreviousRate
					current={ analytics.click_through_rate }
					previous={
						analytics.previous_searches
							? analytics.previous_click_through_rate
							: null
					}
					days={ days }
				/>
			</Tile>
			<Tile
				label={ __( 'Searches with results', 'appinio-search' ) }
				value={ formatRate( foundShare( analytics ) ) }
			>
				<span className="appinio-tile__note">
					{ sprintf(
						/* translators: 1: searches that found products, 2: all searches. */
						__( '%1$s of %2$s searches', 'appinio-search' ),
						formatNumber( found ),
						formatNumber( searches )
					) }
				</span>
			</Tile>
		</div>
	);
}

/**
 * A count of products the AI search found. A count with a plus can be higher: the plus has the
 * words in its tooltip, and screen readers read the words.
 *
 * @param {{count: number, more: boolean}} props
 */
function AiFound( { count, more } ) {
	if ( ! more ) {
		return formatNumber( count );
	}

	const words = sprintf(
		/* translators: %s: a number of products. */
		__( 'At least %s', 'appinio-search' ),
		formatNumber( count )
	);

	return (
		<abbr title={ words } aria-label={ words }>
			{ formatNumber( count ) + '+' }
		</abbr>
	);
}

/**
 * The most frequent searches: how often they were searched and clicked, then the products the
 * AI search and the standard WooCommerce search found for them. The AI count is bold when the
 * WooCommerce search finds nothing for the same words.
 *
 * @param {{queries: Array<Object>}} props
 */
function TopSearches( { queries } ) {
	return (
		<div className="appinio-block">
			<h3 id="appinio-top-searches" className="appinio-card__title">
				{ __( 'Top searches', 'appinio-search' ) }
			</h3>
			<p className="appinio-muted">
				{ __(
					'Found by AI search: the products on your results page, or in the search window (up to 6) when nobody opened the results page. Found by WooCommerce search: what the standard search of your store finds today.',
					'appinio-search'
				) }
			</p>
			<div className="appinio-table-wrap">
				<table
					className="appinio-table appinio-table--list"
					aria-labelledby="appinio-top-searches"
				>
					<thead>
						<tr>
							<th scope="col" className="appinio-table__query">
								{ __( 'Query', 'appinio-search' ) }
							</th>
							<th scope="col" className="appinio-num">
								{ __( 'Searches', 'appinio-search' ) }
							</th>
							<th scope="col" className="appinio-num">
								{ __( 'Click-through rate', 'appinio-search' ) }
							</th>
							<th scope="col" className="appinio-num">
								{ __( 'Found by AI search', 'appinio-search' ) }
							</th>
							<th scope="col" className="appinio-num">
								{ __(
									'Found by WooCommerce search',
									'appinio-search'
								) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ queries.map( ( row ) => {
							const ai = aiFound( row );
							const wins =
								ai.count > 0 && row.standard_results === 0;

							return (
								<tr key={ row.query }>
									<th
										scope="row"
										className="appinio-table__query"
									>
										{ row.query }
									</th>
									<td className="appinio-num">
										{ formatNumber( row.searches ) }
									</td>
									<td className="appinio-num">
										{ formatRate( clickRate( row ) ) }
									</td>
									<td
										className={
											wins
												? 'appinio-num appinio-num--win'
												: 'appinio-num'
										}
									>
										<AiFound { ...ai } />
									</td>
									<td className="appinio-num">
										{ formatNumber( row.standard_results ) }
									</td>
								</tr>
							);
						} ) }
					</tbody>
				</table>
			</div>
			<p className="appinio-muted">
				{ __(
					'A search with no products can still get clicks: the search window then suggests other products.',
					'appinio-search'
				) }
			</p>
		</div>
	);
}

/**
 * A report of queries with one line that says what it lists. Not shown when it has no rows:
 * an empty report says nothing to the owner.
 *
 * @param {{id: string, title: string, note: string, rows: Array<Object>, extra: ?{label: string, value: function(Object): string}}} props
 */
function QueryReport( { id, title, note, rows, extra } ) {
	if ( rows.length === 0 ) {
		return null;
	}

	return (
		<div className="appinio-block">
			<h3 id={ id } className="appinio-card__title">
				{ title }
			</h3>
			<p className="appinio-muted">{ note }</p>
			<div className="appinio-table-wrap">
				<table
					className="appinio-table appinio-table--list"
					aria-labelledby={ id }
				>
					<thead>
						<tr>
							<th scope="col" className="appinio-table__query">
								{ __( 'Query', 'appinio-search' ) }
							</th>
							<th scope="col" className="appinio-num">
								{ __( 'Searches', 'appinio-search' ) }
							</th>
							{ extra && (
								<th scope="col" className="appinio-num">
									{ extra.label }
								</th>
							) }
						</tr>
					</thead>
					<tbody>
						{ rows.map( ( row ) => (
							<tr key={ row.query }>
								<th
									scope="row"
									className="appinio-table__query"
								>
									{ row.query }
								</th>
								<td className="appinio-num">
									{ formatNumber( row.searches ) }
								</td>
								{ extra && (
									<td className="appinio-num">
										{ extra.value( row ) }
									</td>
								) }
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
		</div>
	);
}

/**
 * What the figures count: the period's dates, the searches that count, and the searches of the
 * results page that are counted apart.
 *
 * @param {{analytics: ?Object}} props
 */
function Scope( { analytics } ) {
	const period = formatPeriod( analytics?.from, analytics?.to );
	const resultsPage = analytics?.results_page_searches ?? 0;

	return (
		<Fragment>
			{ period && <p className="appinio-muted">{ period }</p> }
			<p className="appinio-muted">
				{ __(
					'Only searches in the AI search window count. A search the visitor replaced while still typing is not counted.',
					'appinio-search'
				) }
			</p>
			{ resultsPage > 0 && (
				<p className="appinio-muted">
					{ sprintf(
						/* translators: %s: the number of searches on the store's results page. */
						_n(
							'Your results page also served %s search. It is not in the figures below, because clicks there are not tracked.',
							'Your results page also served %s searches. They are not in the figures below, because clicks there are not tracked.',
							resultsPage,
							'appinio-search'
						),
						formatNumber( resultsPage )
					) }
				</p>
			) }
		</Fragment>
	);
}

/**
 * The search analytics of the Dashboard: what visitors searched in the AI search window and
 * what they clicked, for the last 7, 30 or 90 days. Read from the API on every visit (the
 * WooCommerce search counts are kept for an hour).
 */
export default function SearchAnalytics() {
	const [ days, setDays ] = useState( DEFAULT_DAYS );
	const [ analytics, setAnalytics ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		let current = true;

		setLoading( true );
		setError( null );
		// Never show the numbers of the previous period under the new one.
		setAnalytics( null );
		api( analyticsPath( days ) )
			.then( ( answer ) => current && setAnalytics( answer ) )
			.catch(
				( failure ) =>
					current &&
					setError(
						errorMessage(
							failure,
							__(
								'Could not load the search analytics.',
								'appinio-search'
							)
						)
					)
			)
			.finally( () => current && setLoading( false ) );

		// A later period wins: drop the answer of a period the owner already left.
		return () => {
			current = false;
		};
	}, [ days ] );

	return (
		<Section title={ __( 'Search analytics', 'appinio-search' ) }>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Period', 'appinio-search' ) }
				value={ String( days ) }
				options={ [
					{
						value: '7',
						label: __( 'Last 7 days', 'appinio-search' ),
					},
					{
						value: '30',
						label: __( 'Last 30 days', 'appinio-search' ),
					},
					{
						value: '90',
						label: __( 'Last 90 days', 'appinio-search' ),
					},
				] }
				onChange={ ( value ) => setDays( Number( value ) ) }
			/>
			<Scope analytics={ analytics } />
			<ErrorNotice
				message={ error }
				onRemove={ () => setError( null ) }
			/>
			<div
				className={ loading ? 'appinio-analytics--loading' : undefined }
				aria-busy={ loading }
			>
				{ loading && (
					<p role="status">
						<Spinner />
						<span className="screen-reader-text">
							{ __(
								'Loading the search analytics…',
								'appinio-search'
							) }
						</span>
					</p>
				) }
				{ ! loading && analytics && hasNoSearches( analytics ) && (
					<p>
						{ __(
							'No searches in this period yet. Searches in the AI search window show up here.',
							'appinio-search'
						) }
					</p>
				) }
				{ ! loading && analytics && ! hasNoSearches( analytics ) && (
					<Fragment>
						<KeyFigures analytics={ analytics } />
						<TopSearches queries={ analytics.top_queries ?? [] } />
						<QueryReport
							id="appinio-no-results"
							title={ __(
								'Searches with no results',
								'appinio-search'
							) }
							note={ __(
								'The search found no matching products for these queries. Shoppers may have seen suggested products instead.',
								'appinio-search'
							) }
							rows={ analytics.missed_queries ?? [] }
						/>
						<QueryReport
							id="appinio-no-clicks"
							title={ __(
								'Searches without a click',
								'appinio-search'
							) }
							note={ __(
								'These searches showed products, but no shopper clicked one.',
								'appinio-search'
							) }
							rows={ analytics.no_click_queries ?? [] }
							extra={ {
								label: __( 'Products shown', 'appinio-search' ),
								value: ( row ) =>
									formatNumber( row.avg_results ),
							} }
						/>
					</Fragment>
				) }
			</div>
		</Section>
	);
}
