/**
 * Plan status from `GET /account` (`plan.status`), and the wait after a paid Stripe Checkout.
 */

/** Stripe took the payment; the API has not applied the subscription yet. */
export const ACTIVATING = 'activating';

/** Plan statuses the plan card has a label for. */
export const PLAN_STATUSES = [
	'trialing',
	'active',
	'past_due',
	'canceling',
	ACTIVATING,
];

/** How often the plan card reads the account again while the plan activates (ms). */
export const ACTIVATION_POLL = 5000;

/** How long the plan card waits for the activation before it gives up (ms). */
export const ACTIVATION_LIMIT = 120000;

/**
 * What the plan card does next for this status.
 *
 * @param {?string} status    `plan.status`.
 * @param {number}  startedAt When the card first saw `activating` (ms).
 * @param {number}  now       Now (ms).
 * @return {('poll'|'timeout'|'none')} `poll`: read the account again after ACTIVATION_POLL;
 *                                      `timeout`: stop and say it takes longer; `none`: not activating.
 */
export function activationStep( status, startedAt, now ) {
	if ( status !== ACTIVATING ) {
		return 'none';
	}

	return now - startedAt < ACTIVATION_LIMIT ? 'poll' : 'timeout';
}
