/**
 * External dependencies
 */
import { act, fireEvent, render } from '@testing-library/react';
import * as React from 'react';
import { createPortal } from 'react-dom';

// The components destructure `wp` at module scope, so the global must exist
// before they are required. `useSelect` reads the cart total of the store.
global.wp = {
	element: { ...React, createPortal },
	data: { useSelect: () => ( { cartTotals: { total_price: '3600' } } ) },
};

/**
 * Internal dependencies
 */
const { MoneiCCGroupContent } = require( './monei-cc-group-component' );
const { MoneiCCContent } = require( './monei-cc-component' );

const TOKEN_ERROR = 'MONEI token could not be generated.';
const STILL_LOADING = 'The card form is still loading. Please try again.';

/**
 * Render a card form and place the order as the Blocks checkout does.
 * @param {Function} Content - Card form component
 * @param {Function} submit  - `submit()` of the monei.js card component
 * @return {Promise<Object>} The answer of the card form to the checkout
 */
const placeOrder = async ( Content, submit ) => {
	const createComponent = () => ( {
		submit,
		render() {},
		destroy() {},
		updateProps: () => Promise.resolve(),
	} );
	global.monei = {
		CardGroup: createComponent,
		CardInput: createComponent,
		CardNumber: createComponent,
		CardExpiry: createComponent,
		CardCvc: createComponent,
	};
	let validate;
	const { container } = render(
		<Content
			amount={ 3600 }
			emitResponse={ {
				responseTypes: { SUCCESS: 'success', ERROR: 'error' },
				noticeContexts: { PAYMENTS: 'payments' },
			} }
			eventRegistration={ {
				onCheckoutValidation( callback ) {
					validate = callback;
					return () => {};
				},
				onPaymentSetup: () => () => {},
				onCheckoutSuccess: () => () => {},
			} }
			moneiData={ {
				accountId: 'acc_123',
				sessionId: 'sess_123',
				redirect: 'no',
				cardErrorString: 'Please check your card details.',
				tokenErrorString: TOKEN_ERROR,
			} }
		/>
	);
	fireEvent.change( container.querySelector( '#cardholder_name' ), {
		target: { value: 'Ana Garcia' },
	} );
	act( () => jest.advanceTimersByTime( 500 ) );

	let answer;
	await act( async () => {
		answer = await validate();
	} );
	return answer;
};

describe.each( [
	[ 'split', MoneiCCGroupContent ],
	[ 'single', MoneiCCContent ],
] )( 'notice of a refused order, %s layout', ( layout, Content ) => {
	beforeEach( () => {
		jest.useFakeTimers();
	} );

	afterEach( () => {
		jest.useRealTimers();
		delete global.monei;
	} );

	// Bug: every returned error told the buyer to check the card, also when
	// the card was fine and the fields had not loaded yet.
	it( 'shows the error that monei.js returned', async () => {
		expect(
			await placeOrder( Content, async () => ( {
				error: STILL_LOADING,
			} ) )
		).toEqual( { type: 'error', errorMessage: STILL_LOADING } );
	} );

	it( 'shows the store text when the token request fails', async () => {
		expect(
			await placeOrder( Content, async () => {
				throw new Error( 'Failed to fetch' );
			} )
		).toEqual( { type: 'error', errorMessage: TOKEN_ERROR } );
	} );
} );
