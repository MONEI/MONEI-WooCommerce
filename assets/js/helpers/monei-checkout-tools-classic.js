/**
 * WooCommerce classic (shortcode) adapter of the MONEI checkout tools.
 *
 * Contract v1: docs/checkout-tools-contract.md in MONEI/monei-js. monei.js owns
 * the tools, validates every answer and refuses saved cards, wallets and
 * non-MONEI methods before it calls placeOrder. This file only reads and
 * drives the classic checkout.
 *
 * Amounts and flows come from `#monei-checkout-tools-data`, which the plugin
 * prints in the review table with the amounts the gateway charges. WooCommerce
 * sends that table again after each recalculation.
 */
import {
	BUSY_MESSAGE,
	METHOD_CHANGED_MESSAGE,
	NOT_SELECTED_MESSAGE,
	NOT_SHOWN_MESSAGE,
	NO_BUTTON_MESSAGE,
	NO_REACTION_RESULT,
	REACTION_TIMEOUT_MS,
	RECALCULATING_MESSAGE,
	SAVED_CARD_MESSAGE,
	SETTLE_TIMEOUT_MS,
	describeMissingFields,
} from './monei-checkout-tools-shared';

/**
 * How long `update_checkout` counts as a recalculation before its request
 * starts. WooCommerce sends the request after a 5 ms timer, and a place order
 * click in that window cancels the timer, so then no request follows.
 */
const ARMED_MS = 100;

const FORM = 'form.checkout';
const DATA_ELEMENT_ID = 'monei-checkout-tools-data';
const PLACE_ORDER_BUTTON_ID = 'place_order';
/**
 * Set by monei-cc-classic.js while it tokenizes the card, before WooCommerce
 * marks the form `processing`.
 */
const CARD_TOKENIZING_CLASS = 'monei-card-tokenizing';
const CARD_GATEWAY = 'monei';
const NEW_CARD_RADIO_ID = 'wc-monei-payment-token-new';
const ERROR_NOTICES = '.woocommerce-error, .monei-error';

const FAILED_UPDATE_MESSAGE =
	'The store checkout could not recalculate the totals. Reload the page.';

/**
 * Follow the classic recalculation: armed by the `update_checkout` event, then
 * in flight while an `update_order_review` request runs. jQuery events only:
 * WooCommerce's `trigger` dispatches no native event.
 * @param {Function} $ - jQuery
 * @return {Object} Recalculation state
 */
const watchRecalculation = ( $ ) => {
	const requests = new Set();
	const listeners = new Set();
	let isArmed = false;
	let hasFailed = false;
	let armedTimer;

	const notify = () => listeners.forEach( ( listener ) => listener() );
	const isUpdateRequest = ( settings ) =>
		String( settings?.url ).includes( 'update_order_review' );

	$( document.body ).on( 'update_checkout', () => {
		isArmed = true;
		clearTimeout( armedTimer );
		armedTimer = setTimeout( () => {
			isArmed = false;
			notify();
		}, ARMED_MS );
	} );
	$( document ).on( 'ajaxSend', ( event, xhr, settings ) => {
		if ( ! isUpdateRequest( settings ) ) {
			return;
		}
		isArmed = false;
		clearTimeout( armedTimer );
		hasFailed = false;
		requests.add( xhr );
	} );
	$( document ).on( 'ajaxError', ( event, xhr, settings ) => {
		// WooCommerce aborts the previous request before each new one.
		if ( isUpdateRequest( settings ) && xhr.statusText !== 'abort' ) {
			hasFailed = true;
			notify();
		}
	} );
	// After the success callback, so the new review table is in the page.
	$( document ).on( 'ajaxComplete', ( event, xhr, settings ) => {
		if ( isUpdateRequest( settings ) ) {
			requests.delete( xhr );
			notify();
		}
	} );

	return {
		isPending: () => isArmed || requests.size > 0,
		hasFailed: () => hasFailed,
		subscribe: ( listener ) => {
			listeners.add( listener );
			return () => listeners.delete( listener );
		},
	};
};

/**
 * Wait until the totals are settled.
 * @param {Object} recalculation - From watchRecalculation
 * @return {Promise<void>} Rejects after a failed update or at the timeout
 */
const waitForSettledTotals = ( recalculation ) =>
	new Promise( ( resolve, reject ) => {
		/**
		 * @return {boolean} Whether the wait is over: settled or failed
		 */
		const hasEnded = () => {
			if ( recalculation.hasFailed() ) {
				reject( new Error( FAILED_UPDATE_MESSAGE ) );
				return true;
			}
			if ( ! recalculation.isPending() ) {
				resolve();
				return true;
			}
			return false;
		};
		if ( hasEnded() ) {
			return;
		}
		const timer = setTimeout( () => {
			unsubscribe();
			reject( new Error( RECALCULATING_MESSAGE ) );
		}, SETTLE_TIMEOUT_MS );
		const unsubscribe = recalculation.subscribe( () => {
			if ( hasEnded() ) {
				clearTimeout( timer );
				unsubscribe();
			}
		} );
	} );

/**
 * @return {Object} What the plugin printed for the current totals
 */
const readCheckoutData = () => {
	const element = document.getElementById( DATA_ELEMENT_ID );
	if ( ! element ) {
		throw new Error( 'The store checkout shows no MONEI data.' );
	}
	return JSON.parse( element.textContent );
};

const getForm = () => document.querySelector( FORM );

const getCheckedGateway = () =>
	getForm().querySelector( 'input[name="payment_method"]:checked' )?.value ??
	null;

const isSavedCardChecked = () => {
	const token = document.querySelector(
		'input[name="wc-monei-payment-token"]:checked'
	);
	return (
		getCheckedGateway() === CARD_GATEWAY &&
		Boolean( token ) &&
		token.value !== 'new'
	);
};

const isFormBusy = () => {
	const { classList } = getForm();
	return (
		classList.contains( 'processing' ) ||
		classList.contains( CARD_TOKENIZING_CLASS )
	);
};

const isFieldEmpty = ( field ) =>
	field.type === 'checkbox' ? ! field.checked : ! field.value.trim();

/**
 * The text of a field's label, without the required or optional mark.
 * @param {Element} label - Label element, or null
 * @param {Element} field - The field
 * @return {string} Label
 */
const readFieldLabel = ( label, field ) => {
	if ( label ) {
		const copy = label.cloneNode( true );
		copy.querySelectorAll( '.required, .optional' ).forEach( ( mark ) =>
			mark.remove()
		);
		const text = copy.textContent.trim();
		if ( text ) {
			return text;
		}
	}
	return field.getAttribute( 'aria-label' ) || field.placeholder || field.id;
};

/**
 * Required fields with no value, touched or not: the visible required rows of
 * the form (the terms checkbox is one of them) and the visible required inputs
 * of the selected payment method, such as the MONEI cardholder name. A hidden
 * section (shipping to the billing address, a saved card) is not required.
 * @param {Function} $ - jQuery
 * @return {Array<{field: string, label: string}>} Missing fields
 */
const findMissingFields = ( $ ) => {
	const form = getForm();
	const rows = [ ...form.querySelectorAll( '.validate-required' ) ]
		.filter( ( row ) => $( row ).is( ':visible' ) )
		.map( ( row ) => ( {
			field: row.querySelector(
				'input:not([type="hidden"]), select, textarea'
			),
			label: row.querySelector( 'label' ),
		} ) );
	const paymentInputs = [
		...form.querySelectorAll(
			`.payment_box.payment_method_${ getCheckedGateway() } :is(input, select, textarea)[required]`
		),
	]
		.filter( ( field ) => $( field ).is( ':visible' ) )
		.map( ( field ) => ( { field, label: field.labels?.[ 0 ] ?? null } ) );

	return [ ...rows, ...paymentInputs ]
		.filter( ( { field } ) => field && isFieldEmpty( field ) )
		.map( ( { field, label } ) => ( {
			field: field.id || field.name,
			label: readFieldLabel( label, field ),
		} ) );
};

/**
 * Read the checkout as the contract's StoreCheckout. Call it only with
 * settled totals.
 * @param {Function}            $        - jQuery
 * @param {{testMode: boolean}} settings - From the plugin, printed by PHP
 * @return {Object} StoreCheckout
 */
const readCheckout = ( $, { testMode } ) => {
	const data = readCheckoutData();
	const gateway = getCheckedGateway();
	const selected = data.paymentMethods.find(
		( entry ) => entry.gateway === gateway
	);

	return {
		currency: data.currency,
		amountTotal: data.amountTotal,
		amountShipping: data.amountShipping,
		amountTax: data.amountTax,
		lineItems: data.lineItems,
		paymentMethods: data.paymentMethods.map( ( { method, flow } ) => ( {
			method,
			flow,
		} ) ),
		selectedPaymentMethod: selected ? selected.method : null,
		isSavedCardSelected: isSavedCardChecked(),
		testMode,
		missing: findMissingFields( $ ),
	};
};

/**
 * Why the page must not be submitted for `expected`, read in the same tick as
 * the click: the buyer can change the page while monei.js reads the summary.
 * @param {Function}         $             - jQuery
 * @param {Object}           recalculation - From watchRecalculation
 * @param {{method: string}} expected      - What monei.js validated
 * @return {string|null} The reason, or null when the click may go ahead
 */
const findPlaceOrderProblem = ( $, recalculation, expected ) => {
	if ( isFormBusy() || recalculation.isPending() ) {
		return BUSY_MESSAGE;
	}
	const gateway = getCheckedGateway();
	const isExpectedMethod = readCheckoutData().paymentMethods.some(
		( entry ) =>
			entry.gateway === gateway && entry.method === expected.method
	);
	if ( ! isExpectedMethod ) {
		return METHOD_CHANGED_MESSAGE;
	}
	if ( isSavedCardChecked() ) {
		return SAVED_CARD_MESSAGE;
	}
	const missing = findMissingFields( $ );
	if ( missing.length ) {
		return describeMissingFields( missing );
	}
	const button = document.getElementById( PLACE_ORDER_BUTTON_ID );
	if ( ! button || button.disabled ) {
		return NO_BUTTON_MESSAGE;
	}
	return null;
};

/**
 * Resolve with the first reaction of the checkout to the click.
 *
 * WooCommerce marks the form `processing` before it sends the order request:
 * `submitted`. So a refusal by the server (an invalid postcode) also answers
 * `submitted`, and the agent reads the store error on the page. Before that,
 * the MONEI card step may tokenize; an error it shows means nothing was sent:
 * `error`.
 * @return {Promise<Object>} PlaceOrderResult
 */
const watchPlaceOrderReaction = () =>
	new Promise( ( resolve ) => {
		const form = getForm();
		const noticesBefore = new Set( form.querySelectorAll( ERROR_NOTICES ) );
		let isSettled = false;
		let timer;

		const findNewErrorText = () =>
			[ ...form.querySelectorAll( ERROR_NOTICES ) ]
				.filter( ( notice ) => ! noticesBefore.has( notice ) )
				.map( ( notice ) => notice.textContent.trim() )
				.filter( Boolean )
				.join( ' ' );

		const settle = ( result ) => {
			if ( isSettled ) {
				return;
			}
			isSettled = true;
			clearTimeout( timer );
			observer.disconnect();
			window.removeEventListener( 'pagehide', onPageHide );
			resolve( result );
		};
		const onPageHide = () => settle( { status: 'submitted' } );
		const readReaction = () => {
			if ( form.classList.contains( 'processing' ) ) {
				settle( { status: 'submitted' } );
				return;
			}
			const errorText = findNewErrorText();
			if ( errorText ) {
				settle( { status: 'error', message: errorText } );
			}
		};
		const observer = new MutationObserver( readReaction );

		observer.observe( form, {
			attributes: true,
			attributeFilter: [ 'class' ],
			childList: true,
			subtree: true,
		} );
		window.addEventListener( 'pagehide', onPageHide );
		timer = setTimeout(
			() => settle( NO_REACTION_RESULT ),
			REACTION_TIMEOUT_MS
		);
	} );

/**
 * Build the adapter, or nothing when this page has no classic checkout form.
 * @param {{testMode: boolean}} settings - From the plugin, printed by PHP
 * @return {Object|null} CheckoutToolsAdapter
 */
export const createClassicCheckoutAdapter = ( { testMode } ) => {
	const $ = window.jQuery;
	if ( ! $ || ! getForm() ) {
		return null;
	}
	const recalculation = watchRecalculation( $ );

	return {
		version: 1,
		getCheckout: async () => {
			await waitForSettledTotals( recalculation );
			return readCheckout( $, { testMode } );
		},
		selectPaymentMethod: async ( method ) => {
			if ( isFormBusy() || recalculation.isPending() ) {
				return { error: BUSY_MESSAGE };
			}
			const entry = readCheckoutData().paymentMethods.find(
				( candidate ) => candidate.method === method
			);
			const radio =
				entry &&
				document.getElementById( `payment_method_${ entry.gateway }` );
			if ( ! radio ) {
				return { error: NOT_SHOWN_MESSAGE };
			}
			// A click, as the buyer: WooCommerce and the MONEI scripts listen to
			// its change event.
			radio.click();
			const newCard = document.getElementById( NEW_CARD_RADIO_ID );
			if (
				entry.gateway === CARD_GATEWAY &&
				newCard &&
				! newCard.checked
			) {
				newCard.click();
			}
			return radio.checked && ! isSavedCardChecked()
				? { ok: true }
				: { error: NOT_SELECTED_MESSAGE };
		},
		placeOrder: ( expected ) => {
			const problem = findPlaceOrderProblem( $, recalculation, expected );
			if ( problem ) {
				return Promise.resolve( { status: 'error', message: problem } );
			}
			// Observing before the click, so no reaction is missed.
			const reaction = watchPlaceOrderReaction();
			document.getElementById( PLACE_ORDER_BUTTON_ID ).click();
			return reaction;
		},
	};
};
