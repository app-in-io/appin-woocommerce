import { createElement } from '@wordpress/element';
import { Notice } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { extraCause, storeHealth } from '../logic/sync';
import { formatNumber } from '../logic/format';
import { SUPPORT_EMAIL } from '../boot';

/**
 * One sentence above the tabs: does the AI search work, and the one thing to do if not.
 *
 * @param {{sync: Object, storeUrl: string, onSettingsChange: function(Object): Promise<boolean>}} props
 */
export default function StatusLine( { sync, storeUrl, onSettingsChange } ) {
	const { status, busy } = sync;
	const health = storeHealth( status );

	if ( health === 'loading' ) {
		return null;
	}

	const published = formatNumber( status.published );
	const indexed = formatNumber( status.indexed );
	const syncAll = {
		label: __( 'Sync all products', 'appinio-search' ),
		variant: 'primary',
		disabled: busy,
		onClick: () => sync.run( '/sync' ),
	};

	// Why the search has more products than the store, and the one step that fixes it.
	const extraLine = () => {
		const counts = sprintf(
			/* translators: 1: products in the search, 2: published products. */
			__(
				'The AI search has %1$s products, but your store has %2$s published products.',
				'appinio-search'
			),
			indexed,
			published
		);
		const support = {
			label: __( 'Write to support', 'appinio-search' ),
			url: `mailto:${ SUPPORT_EMAIL }`,
		};

		switch ( extraCause( status ) ) {
			case 'auto_sync_off':
				return [
					'warning',
					`${ counts } ${ __(
						'The setting "Sync products automatically" is off, so products that you unpublished or deleted stayed in the search, and shoppers can still find them. Turn the setting on and sync all products: the sync also removes the products that are not published.',
						'appinio-search'
					) }`,
					[
						{
							label: __(
								'Turn the setting on and sync all products',
								'appinio-search'
							),
							variant: 'primary',
							disabled: busy,
							onClick: async () => {
								const saved = await onSettingsChange( {
									appinio_auto_sync: true,
								} );

								if ( saved ) {
									sync.run( '/sync' );
								}
							},
						},
					],
				];
			case 'not_cleaned':
				return [
					'warning',
					`${ counts } ${ __(
						'Shoppers can still find products that are no longer published. Sync all products: the sync also removes them from the search.',
						'appinio-search'
					) }`,
					[ syncAll ],
				];
			default:
				return [
					'warning',
					`${ counts } ${ __(
						'The last full sync removed every product that is not published. The other old products were deleted from your store while the plugin or the setting "Sync products automatically" was off, so the plugin cannot find them any more. Appinio support can remove them.',
						'appinio-search'
					) }`,
					[ support, { ...syncAll, variant: 'secondary' } ],
				];
		}
	};

	const lines = {
		ok: [
			'success',
			sprintf(
				/* translators: %s: number of published products. */
				__(
					'The AI search works. Shoppers can find all %s of your published products.',
					'appinio-search'
				),
				published
			),
			storeUrl
				? [
						{
							label: __( 'Open your store', 'appinio-search' ),
							url: storeUrl,
						},
					]
				: [],
		],
		syncing: [
			'info',
			__(
				'Your products are being synced with the AI search: published products are added, products that are not published are removed. This takes a few minutes. You can leave this page.',
				'appinio-search'
			),
			[],
		],
		removing: [
			'info',
			__(
				'Your products are being removed from the AI search.',
				'appinio-search'
			),
			[],
		],
		unknown: [
			'warning',
			__(
				'Appinio did not answer, so this page cannot show if the AI search works. Try again in a few minutes.',
				'appinio-search'
			),
			[
				{
					label: __( 'Check again', 'appinio-search' ),
					onClick: () => sync.refresh(),
				},
			],
		],
		problem: [
			'warning',
			__(
				'The last update of the AI search did not finish. Some products can be missing in the search.',
				'appinio-search'
			),
			[ syncAll ],
		],
		missing: [
			'warning',
			sprintf(
				/* translators: 1: products in the search, 2: published products. */
				__(
					'Shoppers can find %1$s of your %2$s published products. The other products are not in the AI search yet.',
					'appinio-search'
				),
				indexed,
				published
			),
			[ syncAll ],
		],
		extra: extraLine(),
		empty: [
			'info',
			__(
				'Your store has no published products yet. Products come into the AI search when you publish them.',
				'appinio-search'
			),
			[],
		],
	};

	const [ kind, text, actions ] = lines[ health ];

	return (
		<Notice
			status={ kind }
			isDismissible={ false }
			actions={ actions }
			className="appinio-status"
		>
			{ text }
		</Notice>
	);
}
