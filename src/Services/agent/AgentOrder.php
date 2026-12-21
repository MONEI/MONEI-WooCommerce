<?php

namespace Monei\Services\agent;

use Automattic\WooCommerce\Checkout\Helpers\ReserveStockException;
use Monei\ApiException;
use Monei\Model\CreatePaymentRequest;
use Monei\Model\PaymentCustomer;
use Monei\Model\PaymentNextAction;
use Monei\Model\PaymentPaymentMethodBizumInput;
use Monei\Model\PaymentPaymentMethodInput;
use Monei\Services\CallbackVerifier;
use Monei\Services\payment\MoneiPaymentServices;
use RuntimeException;
use Throwable;
use WC_Order;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;

class AgentOrder {
	public const CHECKOUT_META = '_monei_agent_checkout_id';
	public const MODE_META     = '_monei_agent_mode';
	public const ATTEMPT_META  = '_monei_agent_attempt';
	public const REVIEW_META   = '_monei_agent_payment_review';
	// One key per attempt, so a later rebuild keeps the lines an earlier payment paid for.
	private const LINES_META = '_monei_agent_lines_';
	private const NOT_SENT   = 'notSent';

	private const CALLBACK_IGNORE = 'ignore';
	private const CALLBACK_NOTE   = 'note';
	private const CALLBACK_HOLD   = 'hold';
	private const CALLBACK_APPLY  = 'apply';

	private const CREATE_WINDOW = 40;
	// MONEI opens a new attempt only after its final payment lookup at this age found no payment.
	private const CLOSE_AFTER = 600;

	private AgentAttempts $attempts;
	private AgentCatalog $catalog;
	private MoneiPaymentServices $payments;
	/** @var callable(): int */
	private $clock;

	public function __construct( AgentAttempts $attempts, AgentCatalog $catalog, MoneiPaymentServices $payments, callable $clock ) {
		$this->attempts = $attempts;
		$this->catalog  = $catalog;
		$this->payments = $payments;
		$this->clock    = $clock;
	}

	public function submit( array $request, string $mode, bool $enabled ): array {
		$this->attempts->install();
		$checkout = $request['agentCheckoutId'];
		$attempt  = $request['attempt'];
		$existing = $this->replay( $this->attempts->find( $checkout, $attempt ), $request['mode'] );
		if ( $existing ) {
			return $existing;
		}
		if ( ! $enabled || $mode !== $request['mode'] ) {
			return array( 'error' => 'mode' );
		}
		$prepared = $this->attempts->with_lock( $checkout, fn() => $this->prepare( $request ) );
		$payload  = $prepared['payload'] ?? null;
		if ( ! $payload ) {
			return $prepared;
		}

		$order_ref = $payload->getOrderId();
		if ( ( $this->clock )() >= $request['submitBefore'] ) {
			$result = self::refusal( 'unknown', $order_ref );
			if ( isset( $prepared['blocked'] ) ) {
				// A blocked attempt is never closed, so it gets its duplicate refusal back, not a closed record.
				$this->attempts->finish( $checkout, $attempt, 'blocked', $prepared['blocked'] );
			} else {
				$this->finish_and_release_stock( $checkout, $attempt, 'unknown', $result + array( self::NOT_SENT => true ), $order_ref );
			}
			return $result;
		}
		$release_stock = false;
		try {
			$payment       = $this->payments->create_payment( $payload, $mode );
			$release_stock = self::releases_stock( (string) $payment->getStatus() );
			$result        = $payment->getId()
				? array(
					'paymentId' => $payment->getId(),
					'amount'    => $payment->getAmount(),
					'currency'  => $payment->getCurrency(),
					'orderRef'  => $order_ref,
				)
				: self::refusal( 'unknown', $order_ref );
		} catch ( ApiException $e ) {
			$result = self::create_error( $e, $order_ref );
		} catch ( Throwable $e ) {
			$result = self::refusal( 'unknown', $order_ref );
		}

		$state = 'finished';
		if ( 'unknown' === ( $result['error'] ?? null ) ) {
			$state = 'unknown';
		} elseif ( in_array( $result['error'] ?? null, array( 'already_paid', 'pending_processing' ), true ) ) {
			$state = 'blocked';
		}
		if ( $release_stock || 'create_failed' === ( $result['error'] ?? null ) ) {
			$this->finish_and_release_stock( $checkout, $attempt, $state, $result, $order_ref );
		} else {
			$this->attempts->finish( $checkout, $attempt, $state, $result );
		}
		// A fast IPN can settle a payment before the create response reaches us.
		$stored = $this->attempts->find( $checkout, $attempt );
		return 'finished' === ( $stored['state'] ?? null )
			? $this->replay( $stored, $mode )
			: $this->order_details( $result );
	}

	private static function releases_stock( string $status ): bool {
		return in_array( $status, array( 'FAILED', 'CANCELED', 'EXPIRED' ), true );
	}

	private function finish_and_release_stock( string $checkout, int $attempt, string $state, array $result, string $order_ref ): void {
		$this->attempts->with_lock(
			$checkout,
			function () use ( $checkout, $attempt, $state, $result, $order_ref ) {
				$record = $this->attempts->find( $checkout, $attempt );
				if ( 'creating' === ( $record['state'] ?? null ) ) {
					$this->attempts->finish( $checkout, $attempt, $state, $result );
					wc_release_stock_for_order( (int) $order_ref );
				}
			}
		);
	}

	/**
	 * Contract "Payment callback rules" and "Earlier attempt success" for a verified payment of an agent order.
	 * It records a payment that matches its attempt on that attempt, releases the stock of a failed current payment,
	 * and adds the review note or holds the order for review.
	 *
	 * @return bool Whether the caller applies the payment status as for any order.
	 */
	public function handle_callback( WC_Order $order, array $payment ): bool {
		$decision = $this->decide_callback( $order, $payment );
		if ( self::CALLBACK_HOLD === $decision['action'] ) {
			$order->update_meta_data( self::REVIEW_META, 'yes' );
			$order->save();
			$order->add_order_note( $decision['note'] );
			$order->update_status( 'on-hold' );
		} elseif ( self::CALLBACK_NOTE === $decision['action'] ) {
			$order->add_order_note( $decision['note'] );
		}
		return self::CALLBACK_APPLY === $decision['action'];
	}

	/**
	 * @return array{action: string, note?: string}
	 */
	private function decide_callback( WC_Order $order, array $payment ): array {
		$record = $this->callback_attempt( $order, $payment );
		if ( ! $record ) {
			return array( 'action' => self::CALLBACK_IGNORE );
		}
		$id         = (string) $payment['id'];
		$status     = (string) $payment['status'];
		$winning_id = (string) $order->get_meta( '_payment_order_number_monei', true );
		$is_success = in_array( $status, array( 'SUCCEEDED', 'AUTHORIZED' ), true )
			|| CallbackVerifier::is_lost_success( $status, $id, $winning_id, (string) $order->get_meta( '_payment_order_status_monei', true ) );
		$matches    = (int) $record['amount'] === ( $payment['amount'] ?? null ) && $record['currency'] === ( $payment['currency'] ?? null );
		// A payment that differs from its attempt can only hold the order, below, and is never written to the attempt.
		if ( ! $matches && ! $is_success ) {
			return array( 'action' => self::CALLBACK_IGNORE );
		}
		if ( $matches ) {
			$this->remember_callback( $record, $payment );
		}

		if ( $order->is_paid() && ( $id !== $winning_id || $is_success || in_array( $status, array( 'PENDING', 'EXPIRED' ), true ) ) ) {
			return in_array( $status, array( 'SUCCEEDED', 'PAID_OUT' ), true ) && $id !== $winning_id
				? self::callback_with_note(
					self::CALLBACK_NOTE,
					/* translators: %s: MONEI payment ID. */
					__( 'An additional MONEI payment (%s) succeeded on this paid order. Review for a possible duplicate charge and refund.', 'monei' ),
					$id
				)
				: array( 'action' => self::CALLBACK_IGNORE );
		}
		$is_earlier = (int) $record['attempt'] !== (int) $order->get_meta( self::ATTEMPT_META, true );
		if ( $is_earlier && ! $is_success ) {
			return array( 'action' => self::CALLBACK_IGNORE );
		}
		if ( self::releases_stock( $status ) ) {
			wc_release_stock_for_order( $order );
		}
		// Before any hold: a hold puts a cancelled order back on-hold.
		if ( 'cancelled' === $order->get_status() ) {
			return $is_success
				? self::callback_with_note(
					self::CALLBACK_NOTE,
					/* translators: %s: MONEI payment ID. */
					__( 'MONEI payment %s succeeded or was authorized after this order was cancelled. Review the payment and refund if needed.', 'monei' ),
					$id
				)
				: array( 'action' => self::CALLBACK_IGNORE );
		}
		if ( $is_earlier && 'AUTHORIZED' === $status ) {
			return self::callback_with_note(
				self::CALLBACK_HOLD,
				/* translators: %s: MONEI payment ID. */
				__( 'MONEI payment %s was authorized for an earlier checkout attempt. Review it against the current order before fulfillment.', 'monei' ),
				$id
			);
		}
		if ( $order->get_meta( self::REVIEW_META, true ) ) {
			return $is_success
				? self::callback_with_note(
					self::CALLBACK_NOTE,
					/* translators: %s: MONEI payment ID. */
					__( 'MONEI payment %s received while the order is held for review. Review the payments before fulfillment.', 'monei' ),
					$id
				)
				: array( 'action' => self::CALLBACK_IGNORE );
		}
		if ( $is_success && ( ! $matches
			|| $order->get_currency() !== $record['currency']
			|| AgentCatalog::minor( $order->get_total(), $order->get_currency() ) !== (int) $record['amount'] ) ) {
			return self::callback_with_note(
				self::CALLBACK_HOLD,
				/* translators: %s: MONEI payment ID. */
				__( 'MONEI payment %s differs from its checkout attempt or from the current order total or currency. Review it before fulfillment.', 'monei' ),
				$id
			);
		}
		if ( $is_earlier && ! self::matches_attempt_lines( $order, (int) $record['attempt'] ) ) {
			return self::callback_with_note(
				self::CALLBACK_HOLD,
				/* translators: %s: MONEI payment ID. */
				__( 'MONEI payment %s succeeded for an earlier checkout attempt whose items or shipping differ from the current order. Review it before fulfillment.', 'monei' ),
				$id
			);
		}
		return array( 'action' => self::CALLBACK_APPLY );
	}

	private static function callback_with_note( string $action, string $format, string $id ): array {
		return array(
			'action' => $action,
			'note'   => sprintf( $format, $id ),
		);
	}

	/**
	 * Find the reservation of the verified payment, even when a later attempt repriced the order.
	 */
	private function callback_attempt( WC_Order $order, array $payment ): ?array {
		$metadata = (array) ( $payment['metadata'] ?? array() );
		$checkout = (string) $order->get_meta( self::CHECKOUT_META, true );
		$attempt  = $metadata['attempt'] ?? null;
		if ( is_string( $attempt ) && preg_match( '/^[0-9]+\z/', $attempt ) ) {
			$attempt = filter_var( ltrim( $attempt, '0' ), FILTER_VALIDATE_INT );
		}
		$mode = $order->get_meta( self::MODE_META, true );
		if ( $checkout !== ( $metadata['agentCheckoutId'] ?? null ) || ! is_int( $attempt ) || $attempt < 1
			|| ( 'live' === $mode ) !== ( $payment['livemode'] ?? null ) ) {
			return null;
		}
		$record = $this->attempts->find( $checkout, $attempt );
		$result = json_decode( (string) ( $record['result'] ?? '' ), true );
		if ( ! $record || $mode !== $record['mode'] || $order->get_id() !== (int) $record['order_id']
			|| ( isset( $result['paymentId'] ) && $result['paymentId'] !== $payment['id'] ) ) {
			return null;
		}
		return $record;
	}

	private function remember_callback( array $record, array $payment ): void {
		if ( in_array( $record['state'], array( 'creating', 'unknown' ), true ) ) {
			$this->attempts->finish(
				$record['checkout_id'],
				(int) $record['attempt'],
				'finished',
				array(
					'paymentId' => $payment['id'],
					'amount'    => $payment['amount'],
					'currency'  => $payment['currency'],
					'orderRef'  => (string) $record['order_id'],
				),
				$record['state']
			);
		}
	}

	private function prepare( array $request ): array {
		$checkout = $request['agentCheckoutId'];
		$attempt  = $request['attempt'];
		$record   = $this->attempts->find( $checkout, $attempt );
		$replay   = $this->replay( $record, $request['mode'] );
		if ( $replay ) {
			return $replay;
		}
		$latest = $this->attempts->latest( $checkout );
		if ( $latest && $request['mode'] !== $latest['mode'] ) {
			return array( 'error' => 'mode' );
		}

		// The deterministic, private order key also recovers a Woo order saved before the reservation was inserted.
		$digest    = hash_hmac( 'sha256', $checkout, wp_salt( 'auth' ), true );
		$order_key = 'wc_order_' . substr( strtr( base64_encode( $digest ), '+/', '-_' ), 0, 13 );
		$order_id  = (int) ( $latest['order_id'] ?? wc_get_order_id_by_order_key( $order_key ) );
		$order     = $order_id ? wc_get_order( $order_id ) : null;
		if ( $order_id && ! ( $order instanceof WC_Order ) ) {
			return self::refusal( 'unknown', (string) $order_id );
		}
		if ( $order && $request['mode'] !== $order->get_meta( self::MODE_META, true ) ) {
			return array( 'error' => 'mode' );
		}
		if ( $order && $order->get_meta( self::REVIEW_META, true ) && ! $order->is_paid() ) {
			return self::refusal( 'pending_processing', (string) $order_id );
		}
		if ( $latest && (int) $latest['attempt'] > $attempt ) {
			return self::refusal( $order && $order->is_paid() ? 'already_paid' : 'pending_processing', (string) $order_id );
		}
		if ( $order && $order->is_paid() ) {
			return self::refusal( 'already_paid', (string) $order->get_id() );
		}
		if ( $latest && $order ) {
			// A duplicate refusal can be replayed for the same attempt if its predecessor has cleared.
			$prior   = (int) $latest['attempt'] === $attempt ? $this->attempts->latest( $checkout, $attempt ) : $latest;
			$blocked = false;
			// A blocked attempt was refused for a payment the shop has no record of, so it never closes.
			// An attempt with no payment says nothing about the payments before it.
			while ( $prior && ( 'blocked' === $prior['state'] || $this->has_no_payment( $prior ) ) ) {
				$blocked = $blocked || 'blocked' === $prior['state'];
				$prior   = $this->attempts->latest( $checkout, (int) $prior['attempt'] );
			}
			$refusal = $prior ? $this->earlier_payment_refusal( $order, $prior ) : ( $blocked ? 'pending_processing' : null );
			if ( $refusal ) {
				return self::refusal( $refusal, (string) $order_id );
			}
		}
		if ( $order && 'cancelled' === $order->get_status() ) {
			return self::create_failed( 'order_cancelled', 'order_cancelled' );
		}
		if ( ! AgentCatalog::is_supported_currency( $request['currency'] ) || ! AgentCatalog::is_supported_currency( get_woocommerce_currency() ) ) {
			return array( 'error' => 'total_changed' );
		}
		if ( ! self::is_gateway_enabled( self::gateway_id( $request ) ) ) {
			return self::create_failed( 'method_unavailable', 'method_unavailable' );
		}
		if ( ( $this->clock )() >= $request['submitBefore'] ) {
			$order  = $order ?: $this->new_order( $request, $order_key );
			$unsent = self::refusal( 'unknown', (string) $order->get_id() );
			// A blocked attempt is never closed, so only a new attempt records that it sent no create.
			if ( ! $record ) {
				$values = array(
					'order_id'   => $order->get_id(),
					'mode'       => $request['mode'],
					'amount'     => $request['expectedTotal'],
					'currency'   => $request['currency'],
					'started_at' => ( $this->clock )(),
				);
				if ( ! $this->attempts->reserve( $checkout, $attempt, $values, false ) ) {
					return $this->replay( $this->attempts->find( $checkout, $attempt ), $request['mode'] ) ?? $unsent;
				}
				$this->attempts->finish( $checkout, $attempt, 'unknown', $unsent + array( self::NOT_SENT => true ) );
			}
			return $unsent;
		}

		$calculated = $this->catalog->calculate( array( 'orderId' => $order_id ) + $request );
		$quote      = $calculated['quote'];
		$codes      = array_column( $quote['messages'], 'code' );
		if ( array_intersect( $codes, array( 'out_of_stock', 'not_found' ) ) ) {
			return array(
				'error'   => 'out_of_stock',
				'message' => __( 'A requested item or quantity is unavailable.', 'monei' ),
			);
		}
		if ( ( $calculated['needsShipping'] && empty( $request['selectedShipping'] ) ) || in_array( 'no_shipping', $codes, true ) ) {
			return array(
				'error'   => 'total_changed',
				'message' => __( 'Choose an available shipping option.', 'monei' ),
			);
		}
		if ( $quote['totals']['total'] !== $request['expectedTotal'] || $quote['currency'] !== $request['currency'] ) {
			return array( 'error' => 'total_changed' );
		}

		$order = $order ?: $this->new_order( $request, $order_key );
		$this->rebuild_order( $order, $calculated['order'], $request );
		$payload = $this->payment_request( $order, $request );
		if ( $payload->getAmount() !== $request['expectedTotal'] || $payload->getCurrency() !== $request['currency'] ) {
			return array( 'error' => 'total_changed' );
		}
		$order_ref = (string) $order->get_id();
		// A blocked attempt is never closed, so its late retry keeps the row instead of recording a create it did not send.
		if ( $record && ( $this->clock )() >= $request['submitBefore'] ) {
			return self::refusal( 'unknown', $order_ref );
		}
		try {
			// WooCommerce upserts the new product holds but leaves rows for removed products.
			if ( $order_id ) {
				wc_release_stock_for_order( $order );
			}
			wc_reserve_stock_for_order( $order );
		} catch ( ReserveStockException $e ) {
			return array(
				'error'   => 'out_of_stock',
				'message' => $e->getMessage(),
			);
		}
		$values = array(
			'order_id'   => $order->get_id(),
			'mode'       => $request['mode'],
			'amount'     => $payload->getAmount(),
			'currency'   => $payload->getCurrency(),
			'started_at' => ( $this->clock )(),
		);
		if ( ! $this->attempts->reserve( $checkout, $attempt, $values, null !== $record ) ) {
			wc_release_stock_for_order( $order );
			return $this->replay( $this->attempts->find( $checkout, $attempt ), $request['mode'] ) ?? self::refusal( 'unknown', $order_ref );
		}
		return array(
			'payload' => $payload,
			'blocked' => $record ? json_decode( (string) $record['result'], true ) : null,
		);
	}

	private function earlier_payment_refusal( WC_Order $order, array $prior ): ?string {
		$id = json_decode( (string) $prior['result'], true )['paymentId'] ?? null;
		if ( ! $id || in_array( $prior['state'], array( 'creating', 'unknown' ), true ) ) {
			return 'pending_processing';
		}

		try {
			$this->payments->set_order( $order );
			$payment = $this->payments->get_payment( $id );
		} catch ( Throwable $e ) {
			return 'pending_processing';
		}
		$status = (string) $payment->getStatus();
		if ( in_array( $status, array( 'SUCCEEDED', 'AUTHORIZED', 'PAID_OUT' ), true ) ) {
			return 'already_paid';
		}
		if ( in_array( $status, array( 'FAILED', 'CANCELED', 'EXPIRED', 'REFUNDED', 'PARTIALLY_REFUNDED' ), true ) ) {
			return null;
		}
		// Payments-service permits replacement of an unconfirmed PENDING payment.
		if ( 'PENDING' === $status && PaymentNextAction::TYPE_CONFIRM === $payment->getNextAction()?->getType() ) {
			return null;
		}
		return 'pending_processing';
	}

	/**
	 * Contract "Closed attempt": the attempt sent no create, its create got `create_failed`, or it has no known
	 * payment past the cutoff.
	 */
	private function has_no_payment( array $record ): bool {
		$result = json_decode( (string) $record['result'], true );
		if ( in_array( $record['state'], array( 'creating', 'unknown' ), true ) ) {
			return ! empty( $result[ self::NOT_SENT ] ) || ( $this->clock )() >= (int) $record['started_at'] + self::CLOSE_AFTER;
		}
		return empty( $result['paymentId'] ) && 'create_failed' === ( $result['error'] ?? null );
	}

	private function new_order( array $request, string $order_key ): WC_Order {
		$order = new WC_Order();
		$order->set_created_via( 'monei_agent' );
		$order->set_customer_id( 0 );
		$order->set_order_key( $order_key );
		$order->update_meta_data( self::CHECKOUT_META, $request['agentCheckoutId'] );
		$order->update_meta_data( self::MODE_META, $request['mode'] );
		$order->save();
		if ( ! $order->get_id() ) {
			throw new RuntimeException( 'Cannot save the MONEI agent order.' );
		}
		return $order;
	}

	private function rebuild_order( WC_Order $order, WC_Order $quote, array $request ): void {
		$order->remove_order_items();
		$order->set_prices_include_tax( $quote->get_prices_include_tax() );
		$order->set_currency( $quote->get_currency() );
		$order->set_status( 'pending' );
		$order->set_address( $quote->get_address( 'shipping' ), 'shipping' );
		$order->set_address( $quote->get_address( 'billing' ), 'billing' );

		$buyer = $request['buyer'];
		$names = preg_split( '/\s+/', trim( $buyer['name'] ), 2 );
		if ( ! $order->get_billing_first_name() ) {
			$order->set_billing_first_name( wc_clean( $names[0] ) );
		}
		if ( ! $order->get_billing_last_name() ) {
			$order->set_billing_last_name( wc_clean( $names[1] ?? '' ) );
		}
		$order->set_billing_email( $buyer['email'] );
		$order->set_billing_phone( $buyer['phone'] ?? $order->get_billing_phone() );

		$order->set_payment_method( self::gateway_id( $request ) );
		$order->set_payment_method_title( ! empty( $request['bizumPhone'] ) ? 'MONEI Bizum' : 'MONEI' );
		$order->update_meta_data( self::ATTEMPT_META, $request['attempt'] );
		foreach ( $quote->get_items( array( 'line_item', 'shipping' ) ) as $item ) {
			$order->add_item( $item );
		}
		$order->calculate_totals();
		$order->update_meta_data( self::LINES_META . $request['attempt'], self::fingerprint_lines( $order ) );
		$order->save();
	}

	/**
	 * Whether the order still holds the lines the attempt was created for. An attempt with no stored lines never matches.
	 */
	private static function matches_attempt_lines( WC_Order $order, int $attempt ): bool {
		$stored = (string) $order->get_meta( self::LINES_META . $attempt, true );
		return '' !== $stored && $stored === self::fingerprint_lines( $order );
	}

	/**
	 * Every part is a string: WooCommerce gives ints in memory and strings after a database load.
	 */
	private static function fingerprint_lines( WC_Order $order ): string {
		$parts = array();
		foreach ( $order->get_items() as $item ) {
			/** @var WC_Order_Item_Product $item */
			$parts[] = 'item:' . (string) ( $item->get_variation_id() ?: $item->get_product_id() ) . ':' . (string) $item->get_quantity();
		}
		// The label tells apart two options of one method at one price.
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			/** @var WC_Order_Item_Shipping $item */
			$parts[] = 'shipping:' . wp_json_encode( array( (string) $item->get_method_id(), (string) $item->get_instance_id(), (string) $item->get_name() ) );
		}
		sort( $parts, SORT_STRING );
		return hash( 'sha256', implode( "\n", $parts ) );
	}

	private function payment_request( WC_Order $order, array $request ): CreatePaymentRequest {
		$order_ref = (string) $order->get_id();
		$payload   = new CreatePaymentRequest(
			array(
				'amount'           => AgentCatalog::minor( $order->get_total(), $order->get_currency() ),
				'currency'         => $order->get_currency(),
				'order_id'         => $order_ref,
				'callback_url'     => WC_Monei()->get_ipn_url(),
				'complete_url'     => $order->get_checkout_order_received_url(),
				'transaction_type' => 'SALE',
				'auto_recover'     => false,
				'customer'         => new PaymentCustomer(
					array(
						'name'  => $request['buyer']['name'],
						'email' => $request['buyer']['email'],
						'phone' => $order->get_billing_phone() ?: null,
					)
				),
				'metadata'         => (object) array(
					'agentCheckoutId' => $request['agentCheckoutId'],
					'attempt'         => $request['attempt'],
				),
			)
		);
		if ( ! empty( $request['bizumPhone'] ) ) {
			$payload->setAllowedPaymentMethods( array( 'bizum' ) );
			$payload->setPaymentMethod(
				new PaymentPaymentMethodInput(
					array( 'bizum' => new PaymentPaymentMethodBizumInput( array( 'phone_number' => $request['bizumPhone'] ) ) )
				)
			);
		} else {
			$payload->setAllowedPaymentMethods( array( 'card' ) );
			$payload->setSessionId( $request['sessionId'] );
		}
		return $payload;
	}

	private function replay( ?array $record, string $mode ): ?array {
		if ( $record && $mode !== $record['mode'] ) {
			return array( 'error' => 'mode' );
		}
		if ( ! $record || 'blocked' === $record['state'] ) {
			return null;
		}
		$order_ref = (string) $record['order_id'];
		if ( 'creating' === $record['state'] ) {
			return self::refusal( $this->still_creating( $record ) ? 'in_flight' : 'unknown', $order_ref );
		}
		$result = json_decode( (string) $record['result'], true ) ?: self::refusal( 'unknown', $order_ref );
		unset( $result[ self::NOT_SENT ] );
		return $this->order_details( $result );
	}

	private static function gateway_id( array $request ): string {
		return MONEI_GATEWAY_ID . ( ! empty( $request['bizumPhone'] ) ? '_bizum' : '' );
	}

	/**
	 * Read the merchant's switch only: is_available() also reads the visitor session and MONEI.
	 */
	private static function is_gateway_enabled( string $gateway_id ): bool {
		$gateways = WC()->payment_gateways()->payment_gateways();
		return 'yes' === ( $gateways[ $gateway_id ]->enabled ?? null );
	}

	private function still_creating( array $record ): bool {
		return ( $this->clock )() < (int) $record['started_at'] + self::CREATE_WINDOW;
	}

	private function order_details( array $result ): array {
		if ( isset( $result['paymentId'], $result['orderRef'] ) ) {
			$order = wc_get_order( (int) $result['orderRef'] );
			if ( $order instanceof WC_Order ) {
				// An order paid by hand records no succeeded payment, so any replay of it completes. PAID_OUT follows SUCCEEDED.
				$is_paid_by_other    = in_array( $order->get_meta( '_payment_order_status_monei', true ), array( 'SUCCEEDED', 'PAID_OUT' ), true )
					&& $result['paymentId'] !== $order->get_meta( '_payment_order_number_monei', true );
				$result['orderPaid'] = $order->is_paid() && ! $is_paid_by_other;
				$result['orderUrl']  = $order->get_checkout_order_received_url();
			}
		}
		return $result;
	}

	private static function refusal( string $code, string $order_ref ): array {
		return array(
			'error'    => $code,
			'orderRef' => $order_ref,
		);
	}

	private static function create_failed( string $code, string $status_code ): array {
		return array(
			'error'      => 'create_failed',
			'code'       => $code,
			'statusCode' => $status_code,
		);
	}

	private static function create_error( ApiException $e, string $order_ref ): array {
		$status = (int) $e->getCode();
		if ( $status < 400 || 408 === $status || $status >= 500 ) {
			return self::refusal( 'unknown', $order_ref );
		}
		$raw     = $e->getResponseBody();
		$body    = is_string( $raw ) ? json_decode( $raw, true ) : (array) $raw;
		$body    = is_array( $body ) ? $body : array();
		$message = strtolower( (string) ( $body['message'] ?? '' ) );
		if ( preg_match( '/has already been (?:paid|authorized)\b/', $message ) ) {
			return self::refusal( 'already_paid', $order_ref );
		}
		if ( false !== strpos( $message, 'is pending processing' ) ) {
			return self::refusal( 'pending_processing', $order_ref );
		}
		// Every other 4xx is final: a throttled or refused request creates no payment.
		return self::create_failed(
			is_string( $body['status'] ?? null ) && '' !== $body['status'] ? $body['status'] : (string) $status,
			(string) $status
		);
	}
}
