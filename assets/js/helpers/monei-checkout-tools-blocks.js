/**
 * WooCommerce Blocks adapter of the MONEI checkout tools.
 *
 * Contract v1: docs/checkout-tools-contract.md in MONEI/monei-js. monei.js owns
 * the tools, validates every answer and refuses saved cards, wallets and
 * non-MONEI methods before it calls placeOrder. This file only reads and
 * drives the Blocks checkout.
 */

/**
 * The contract's limits: getCheckout waits at most 10 s for settled totals,
 * placeOrder waits at most 15 s for a clear reaction. monei.js stops at 20 s.
 */
const SETTLE_TIMEOUT_MS = 10000;
const REACTION_TIMEOUT_MS = 15000;
const SELECT_TIMEOUT_MS = 5000;

const PLACE_ORDER_BUTTON = '.wc-block-components-checkout-place-order-button';
const CHECKOUT_BLOCK = '.wp-block-woocommerce-checkout';
const TERMS_CHECKBOX_ID = 'terms-and-conditions';

const BUSY = 'The store checkout is busy. Try again in a moment.';

/**
 * Blocks payment method name of each MONEI gateway, with its settings key and
 * the MONEI payment methods it offers. One gateway serves Apple Pay and Google
 * Pay; the contract reports it as `applePay`, the first entry.
 */
const GATEWAYS = {
	monei: {
		settingsKey: 'monei_data',
		methods: [ 'card' ],
		getFlow: ( settings ) =>
			settings.redirect === 'yes' ? 'redirect' : 'embedded',
	},
	monei_bizum: {
		settingsKey: 'monei_bizum_data',
		methods: [ 'bizum' ],
		getFlow: ( settings ) =>
			settings.redirectFlow ? 'redirect' : 'embedded',
	},
	monei_paypal: {
		settingsKey: 'monei_paypal_data',
		methods: [ 'paypal' ],
		getFlow: ( settings ) =>
			settings.redirectFlow ? 'redirect' : 'click',
	},
	monei_mbway: {
		settingsKey: 'monei_mbway_data',
		methods: [ 'mbway' ],
		getFlow: () => 'redirect',
	},
	monei_multibanco: {
		settingsKey: 'monei_multibanco_data',
		methods: [ 'multibanco' ],
		getFlow: () => 'redirect',
	},
	monei_apple_google: {
		settingsKey: 'monei_apple_google_data',
		methods: [ 'applePay', 'googlePay' ],
		getFlow: () => 'click',
	},
};

const getStores = () => ( {
	checkout: wp.data.select( 'wc/store/checkout' ),
	cart: wp.data.select( 'wc/store/cart' ),
	payment: wp.data.select( 'wc/store/payment' ),
	validation: wp.data.select( 'wc/store/validation' ),
} );

/**
 * Call a store selector that older WooCommerce versions may not have.
 * @param {Object} store - Selectors of a data store
 * @param {string} name  - Selector name
 * @return {*} Its result, or undefined when the selector is missing
 */
const callSelector = ( store, name ) =>
	typeof store?.[ name ] === 'function' ? store[ name ]() : undefined;

/**
 * Whether Blocks is still recalculating the totals. A missing selector counts
 * as not busy.
 * @return {boolean}
 */
const isRecalculating = () => {
	const { checkout, cart } = getStores();
	const pendingQuantities = callSelector(
		cart,
		'getItemsPendingQuantityUpdate'
	);
	return Boolean(
		callSelector( checkout, 'isCalculating' ) ||
			callSelector( cart, 'isShippingRateBeingSelected' ) ||
			callSelector( cart, 'isCustomerDataUpdating' ) ||
			callSelector( cart, 'isApplyingCoupon' ) ||
			( Array.isArray( pendingQuantities ) && pendingQuantities.length )
	);
};

const isCheckoutIdle = () =>
	getStores().checkout.isIdle() && ! isRecalculating();

/**
 * Wait until a condition on the stores holds.
 * @param {Function} hasReached - Condition, read after each store change
 * @param {number}   timeoutMs  - How long to wait
 * @return {Promise<boolean>} True when it held, false at the timeout
 */
const waitForStores = ( hasReached, timeoutMs ) =>
	new Promise( ( resolve ) => {
		if ( hasReached() ) {
			resolve( true );
			return;
		}
		let unsubscribe = () => {};
		const timer = setTimeout( () => {
			unsubscribe();
			resolve( false );
		}, timeoutMs );
		unsubscribe = wp.data.subscribe( () => {
			if ( hasReached() ) {
				clearTimeout( timer );
				unsubscribe();
				resolve( true );
			}
		} );
	} );

/**
 * Convert a Store API amount to the integer the gateway sends to MONEI.
 *
 * The gateway charges `monei_price_format( $order->get_total() )`, which is
 * `(int) (string) ( $total * 100 )`: PHP casts the float to a string with 14
 * significant digits, then truncates. This is its exact twin. Not
 * `currency_minor_unit` and not `Math.round`: a store with 0 decimals still
 * charges 20.00 as 2000, and one with 3 decimals charges 19.995 as 1999.
 * @param {string|number} storeAmount - Amount in the store's minor unit
 * @param {number}        minorUnit   - The store's price decimals
 * @return {number} Amount MONEI charges
 */
const toMoneiAmount = ( storeAmount, minorUnit ) => {
	const total = Number( storeAmount ) / 10 ** minorUnit;
	return Math.trunc( Number( ( total * 100 ).toPrecision( 14 ) ) );
};

/**
 * Store API names carry HTML entities. A textarea decodes them as text only.
 * @param {string} text - Encoded text
 * @return {string} Decoded text
 */
const decodeEntities = ( text ) => {
	const element = document.createElement( 'textarea' );
	element.innerHTML = text;
	return element.value;
};

const getGatewaySettings = ( gateway ) =>
	wc.wcSettings.getSetting( GATEWAYS[ gateway ].settingsKey, {} ) || {};

const isFieldEmpty = ( field ) =>
	field.type === 'checkbox' ? ! field.checked : ! field.value.trim();

const readFieldLabel = ( field ) =>
	field.labels?.[ 0 ]?.textContent.trim() ||
	field.getAttribute( 'aria-label' ) ||
	field.placeholder ||
	field.id ||
	field.name;

/**
 * Required fields with no value, touched or not, and the unticked terms. The
 * MONEI cardholder name is a required input of the embedded card form, so it
 * is one of them while that form shows.
 * @return {Array<{field: string, label: string}>} Missing fields
 */
const findMissingFields = () => {
	const form = document.querySelector( CHECKOUT_BLOCK );
	const missing = [
		...form.querySelectorAll(
			'input[required], select[required], textarea[required]'
		),
	]
		.filter(
			( field ) =>
				field.id !== TERMS_CHECKBOX_ID &&
				field.type !== 'radio' &&
				isFieldEmpty( field )
		)
		.map( ( field ) => ( {
			field: field.id || field.name,
			label: readFieldLabel( field ),
		} ) );

	const terms = document.getElementById( TERMS_CHECKBOX_ID );
	if ( terms && ! terms.checked ) {
		missing.push( {
			field: TERMS_CHECKBOX_ID,
			label: readFieldLabel( terms ),
		} );
	}
	return missing;
};

/**
 * The MONEI payment methods the buyer can pick, with their flow.
 * @return {Array<{method: string, flow: string, gateway: string}>} Methods
 */
const listMoneiMethods = () =>
	Object.keys( getStores().payment.getAvailablePaymentMethods() || {} )
		.filter( ( gateway ) => GATEWAYS[ gateway ] )
		.flatMap( ( gateway ) => {
			const flow = GATEWAYS[ gateway ].getFlow(
				getGatewaySettings( gateway )
			);
			return GATEWAYS[ gateway ].methods.map( ( method ) => ( {
				method,
				flow,
				gateway,
			} ) );
		} );

const findGatewayOfMethod = ( method ) =>
	Object.keys( GATEWAYS ).find( ( gateway ) =>
		GATEWAYS[ gateway ].methods.includes( method )
	);

/**
 * Read the checkout as the contract's StoreCheckout. Call it only with
 * settled totals.
 * @param {{testMode: boolean}} settings - From the plugin, printed by PHP
 * @return {Object} StoreCheckout
 */
const readCheckout = ( { testMode } ) => {
	const { cart, payment } = getStores();
	const totals = cart.getCartTotals();
	const minorUnit = totals.currency_minor_unit;
	const methods = listMoneiMethods();
	const activeGateway = payment.getActivePaymentMethod();
	const selected = methods.find(
		( entry ) => entry.gateway === activeGateway
	);

	return {
		currency: totals.currency_code,
		amountTotal: toMoneiAmount( totals.total_price, minorUnit ),
		// Gross, like the lines: lines plus shipping make the total.
		amountShipping: toMoneiAmount(
			Number( totals.total_shipping ) +
				Number( totals.total_shipping_tax ),
			minorUnit
		),
		amountTax: toMoneiAmount( totals.total_tax, minorUnit ),
		lineItems: cart.getCartData().items.map( ( item ) => ( {
			name: decodeEntities( item.name ),
			quantity: item.quantity,
			amountTotal: toMoneiAmount(
				Number( item.totals.line_total ) +
					Number( item.totals.line_total_tax ),
				minorUnit
			),
		} ) ),
		paymentMethods: methods.map( ( { method, flow } ) => ( {
			method,
			flow,
		} ) ),
		selectedPaymentMethod: selected ? selected.method : null,
		isSavedCardSelected: Boolean( payment.getActiveSavedToken() ),
		testMode,
		missing: findMissingFields(),
	};
};

/**
 * Why the page must not be submitted for `expected`, read in the same tick as
 * the click: the buyer can change the page while monei.js reads the summary.
 * @param {{method: string}} expected - What monei.js validated
 * @return {string|null} The reason, or null when the click may go ahead
 */
const findPlaceOrderProblem = ( expected ) => {
	if ( ! isCheckoutIdle() ) {
		return BUSY;
	}
	const { payment } = getStores();
	const gateway = payment.getActivePaymentMethod();
	if ( ! GATEWAYS[ gateway ]?.methods.includes( expected.method ) ) {
		return 'The payment method selected on the page changed. Read the summary again.';
	}
	if ( payment.getActiveSavedToken() ) {
		return 'A saved card is selected on the page. The buyer must confirm it.';
	}
	const missing = findMissingFields();
	if ( missing.length ) {
		return `Fill these fields first: ${ missing
			.map( ( entry ) => entry.label )
			.join( ', ' ) }.`;
	}
	const button = document.querySelector( PLACE_ORDER_BUTTON );
	if ( ! button || button.disabled ) {
		return 'The place order button is not available. Read the page.';
	}
	return null;
};

const countVisibleValidationErrors = () =>
	Object.values( getStores().validation.getValidationErrors() || {} ).filter(
		( error ) => ! error.hidden
	).length;

/**
 * The error the buyer sees: checkout notices and inline field errors.
 * @return {string} Error text
 */
const readErrorText = () => {
	const texts = [
		...document.querySelectorAll(
			`${ CHECKOUT_BLOCK } .wc-block-components-notice-banner.is-error, ${ CHECKOUT_BLOCK } .wc-block-components-validation-error`
		),
	]
		.map( ( element ) => element.textContent.trim() )
		.filter( Boolean );
	return (
		[ ...new Set( texts ) ].join( ' ' ) ||
		'The store refused the order. Read the page.'
	);
};

/**
 * Resolve with the first reaction of the checkout to the click.
 *
 * Processing means validation passed, the MONEI card token included, and the
 * order request follows: `submitted`. A return to idle with an error, or a new
 * inline field error, before that means nothing was sent: `error`.
 * @return {Promise<Object>} PlaceOrderResult
 */
const watchPlaceOrderReaction = () =>
	new Promise( ( resolve ) => {
		const visibleErrorsBefore = countVisibleValidationErrors();
		let hasLeftIdle = false;
		let isSettled = false;
		let unsubscribe = () => {};
		let timer;

		const settle = ( result ) => {
			if ( isSettled ) {
				return;
			}
			isSettled = true;
			clearTimeout( timer );
			unsubscribe();
			window.removeEventListener( 'pagehide', onPageHide );
			resolve( result );
		};
		const settleWithError = () =>
			// Notices render after the store change.
			setTimeout(
				() => settle( { status: 'error', message: readErrorText() } ),
				100
			);
		const onPageHide = () => settle( { status: 'submitted' } );

		const readReaction = () => {
			const { checkout } = getStores();
			if (
				checkout.isProcessing() ||
				checkout.isAfterProcessing() ||
				checkout.isComplete()
			) {
				settle( { status: 'submitted' } );
				return;
			}
			if ( ! checkout.isIdle() ) {
				hasLeftIdle = true;
				return;
			}
			if (
				( hasLeftIdle && checkout.hasError() ) ||
				countVisibleValidationErrors() > visibleErrorsBefore
			) {
				unsubscribe();
				settleWithError();
			}
		};

		window.addEventListener( 'pagehide', onPageHide );
		timer = setTimeout(
			() =>
				settle( {
					status: 'unknown',
					message:
						'No clear reaction from the store. Read the page and do not submit again.',
				} ),
			REACTION_TIMEOUT_MS
		);
		unsubscribe = wp.data.subscribe( readReaction );
	} );

/**
 * Build the adapter, or nothing when this page has no Blocks checkout stores.
 * @param {{testMode: boolean}} settings - From the plugin, printed by PHP
 * @return {Object|null} CheckoutToolsAdapter
 */
export const createBlocksCheckoutAdapter = ( { testMode } ) => {
	const stores = window.wp?.data ? getStores() : {};
	if ( ! stores.checkout || ! stores.cart || ! stores.payment ) {
		return null;
	}

	return {
		version: 1,
		getCheckout: async () => {
			const isSettled = await waitForStores(
				() => ! isRecalculating(),
				SETTLE_TIMEOUT_MS
			);
			if ( ! isSettled ) {
				throw new Error(
					'The store checkout is still recalculating. Reload the page.'
				);
			}
			return readCheckout( { testMode } );
		},
		selectPaymentMethod: async ( method ) => {
			if ( ! isCheckoutIdle() ) {
				return { error: BUSY };
			}
			const gateway = findGatewayOfMethod( method );
			const radio = document.getElementById(
				`radio-control-wc-payment-method-options-${ gateway }`
			);
			if ( ! radio ) {
				return {
					error: 'This payment method is not shown on the store checkout.',
				};
			}
			radio.click();
			const isSelected = await waitForStores( () => {
				const { payment } = getStores();
				return (
					payment.getActivePaymentMethod() === gateway &&
					! payment.getActiveSavedToken()
				);
			}, SELECT_TIMEOUT_MS );
			return isSelected
				? { ok: true }
				: {
						error: 'The store did not select this payment method. Read the page.',
				  };
		},
		placeOrder: ( expected ) => {
			const problem = findPlaceOrderProblem( expected );
			if ( problem ) {
				return Promise.resolve( { status: 'error', message: problem } );
			}
			// Subscribed before the click, so no reaction is missed.
			const reaction = watchPlaceOrderReaction();
			document.querySelector( PLACE_ORDER_BUTTON ).click();
			return reaction;
		},
	};
};
