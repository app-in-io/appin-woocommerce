import { createElement } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { usagePercent, usageRatio, WARNING_RATIO } from '../logic/usage';
import { formatDate, formatNumber, futureDate } from '../logic/format';

/**
 * One allowance: a bar, or "unlimited" without a limit.
 *
 * @param {{label: string, meter: Object, unlimitedText: string}} props
 */
function Meter( { label, meter, unlimitedText } ) {
	const ratio = usageRatio( meter );
	let level = 'ok';

	if ( ratio !== null && ratio >= 1 ) {
		level = 'full';
	} else if ( ratio !== null && ratio >= WARNING_RATIO ) {
		level = 'warning';
	}

	return (
		<div className={ `appinio-meter appinio-meter--${ level }` }>
			<div className="appinio-meter__label">
				<strong>{ label }</strong>
				<span>
					{ ratio === null
						? sprintf(
								/* translators: 1: amount used, 2: explanation, e.g. "unlimited (your own key)". */
								__( '%1$s used, %2$s', 'appinio-search' ),
								formatNumber( meter?.used ?? 0 ),
								unlimitedText
							)
						: sprintf(
								/* translators: 1: amount used, 2: monthly limit, 3: percent used. */
								__( '%1$s of %2$s (%3$s%%)', 'appinio-search' ),
								formatNumber( meter.used ),
								formatNumber( meter.limit ),
								usagePercent( meter )
							) }
				</span>
			</div>
			{ ratio !== null && (
				<div
					className="appinio-progress"
					role="progressbar"
					aria-label={ label }
					aria-valuemin={ 0 }
					aria-valuemax={ 100 }
					aria-valuenow={ usagePercent( meter ) }
				>
					<div
						className="appinio-progress__bar"
						style={ { width: `${ usagePercent( meter ) }%` } }
					/>
				</div>
			) }
		</div>
	);
}

/**
 * Requests and AI tokens of the current quota window. Requests are what a merchant counts;
 * AI tokens are a detail, so they sit behind a toggle, and the Dashboard leaves them out.
 *
 * @param {{usage: Object, byok: boolean, searchesOnly: boolean}} props
 */
export default function UsageBars( { usage, byok, searchesOnly = false } ) {
	return (
		<div className="appinio-usage">
			<Meter
				label={ __( 'Searches', 'appinio-search' ) }
				meter={ usage?.requests }
				unlimitedText={ __( 'unlimited', 'appinio-search' ) }
			/>
			<p className="description">
				{ __(
					'Each search a visitor runs counts as one. If you also use the Appinio chat, each chat message counts too. Syncing products does not count.',
					'appinio-search'
				) }
			</p>
			{ ! searchesOnly && (
				<details className="appinio-details">
					<summary>{ __( 'AI tokens', 'appinio-search' ) }</summary>
					<Meter
						label={ __( 'AI tokens', 'appinio-search' ) }
						meter={ usage?.tokens }
						unlimitedText={
							byok
								? __(
										'unlimited (your own key)',
										'appinio-search'
									)
								: __( 'unlimited', 'appinio-search' )
						}
					/>
					<p className="description">
						{ __(
							'The amount of text the AI reads and writes to understand searches and answer in chat. With your own AI key there is no token limit.',
							'appinio-search'
						) }
					</p>
				</details>
			) }
			{ futureDate( usage?.resets_at ) && (
				<p className="description">
					{ sprintf(
						/* translators: %s: date. */
						__( 'The counts start again on %s.', 'appinio-search' ),
						formatDate( usage.resets_at )
					) }
				</p>
			) }
		</div>
	);
}
