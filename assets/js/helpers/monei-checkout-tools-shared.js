/**
 * What the Blocks and classic adapters of the MONEI checkout tools share: the
 * contract's time limits and the texts the agent reads.
 */

/**
 * getCheckout waits at most 10 s for settled totals, placeOrder waits at most
 * 15 s for a clear reaction. monei.js stops at 20 s.
 */
export const SETTLE_TIMEOUT_MS = 10000;
export const REACTION_TIMEOUT_MS = 15000;

export const BUSY_MESSAGE =
	'The store checkout is busy. Try again in a moment.';
export const METHOD_CHANGED_MESSAGE =
	'The payment method selected on the page changed. Read the summary again.';
export const SAVED_CARD_MESSAGE =
	'A saved card is selected on the page. The buyer must confirm it.';
export const NOT_SHOWN_MESSAGE =
	'This payment method is not shown on the store checkout.';
export const NO_BUTTON_MESSAGE =
	'The place order button is not available. Read the page.';
export const NOT_SELECTED_MESSAGE =
	'The store did not select this payment method. Read the page.';
export const RECALCULATING_MESSAGE =
	'The store checkout is still recalculating. Reload the page.';
export const REFUSED_MESSAGE = 'The store refused the order. Read the page.';
export const NO_REACTION_RESULT = {
	status: 'unknown',
	message:
		'No clear reaction from the store. Read the page and do not submit again.',
};

/**
 * @param {Array<{label: string}>} missing - Missing fields
 * @return {string} What the agent must fill
 */
export const describeMissingFields = ( missing ) =>
	`Fill these fields first: ${ missing
		.map( ( entry ) => entry.label )
		.join( ', ' ) }.`;
