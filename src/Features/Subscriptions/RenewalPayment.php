<?php

namespace Monei\Features\Subscriptions;

use Exception;
use Monei\ApiException;
use Monei\Model\Payment;
use Monei\Model\PaymentStatus;
use Monei\Services\CallbackVerifier;
use Monei\Services\payment\MoneiPaymentServices;
use Monei\Services\sdk\InvalidApiKeyException;
use WC_Monei_Logger;
use WC_Order;

/**
 * Charges a renewal order and records the result, for each subscription plugin.
 *
 * MONEI also sends the result to the callback, which can arrive before the answer or long after it. A success that the
 * callback brings pays an order that this class set to failed or put on hold.
 *
 * WooCommerce Subscriptions plans a retry only for an order that fails while its scheduled action runs. So this class
 * sets the order to failed, and the callback does not. A retry of the same order is not a second charge while MONEI
 * holds the first payment as pending, authorized or paid.
 */
class RenewalPayment {

	/** The payment whose failure the order already shows, or ANY_PAYMENT while its ID is not known. */
	private const FAILURE_META = '_monei_renewal_failure';

	private const ANY_PAYMENT = 'any';

	private const REFUSED = array( PaymentStatus::FAILED, PaymentStatus::CANCELED, PaymentStatus::EXPIRED );

	private MoneiPaymentServices $moneiPaymentServices;

	public function __construct( MoneiPaymentServices $moneiPaymentServices ) {
		$this->moneiPaymentServices = $moneiPaymentServices;
	}

	/**
	 * Whether the callback of a refusal must change nothing, because charge() records that failure.
	 */
	public static function absorb_refusal( WC_Order $order, string $payment_id ): bool {
		$failure = $order->get_meta( self::FAILURE_META, true );
		if ( self::ANY_PAYMENT === $failure ) {
			$order->update_meta_data( self::FAILURE_META, $payment_id );
			$order->save();
			return true;
		}
		return $payment_id === $failure;
	}

	/**
	 * @param string|false|null $sequence_id
	 * @param mixed             $amount_to_charge
	 */
	public function charge( $sequence_id, $amount_to_charge, WC_Order $renewal_order ): void {
		$payload = array(
			'orderId'     => (string) $renewal_order->get_id(),
			'amount'      => monei_price_format( $amount_to_charge ),
			'description' => get_bloginfo( 'name' ) . ' - #' . (string) $renewal_order->get_id() . ' - Subscription Renewal',
			'callbackUrl' => esc_url_raw( WC_Monei()->get_ipn_url() ),
		);

		$recorded_before = $this->read_recorded_payment( $renewal_order );
		$renewal_order->update_meta_data( self::FAILURE_META, self::ANY_PAYMENT );
		$renewal_order->save();

		$payment = null;
		$error   = null;
		try {
			$payment = $this->moneiPaymentServices->recurring_payment( $sequence_id, $payload );
		} catch ( Exception $e ) {
			WC_Monei_Logger::logError( $e );
			$error = $e;
		}

		if ( $recorded_before !== $this->read_recorded_payment( $renewal_order ) ) {
			$renewal_order->delete_meta_data( self::FAILURE_META );
			$renewal_order->save();
			// The object still has the status from before the callback.
			$renewal_order = new WC_Order( $renewal_order->get_id() );
			$result        = $renewal_order->is_paid() ? 'success' : 'not_succeeded';
			do_action( "wc_gateway_monei_scheduled_subscription_payment_$result", $renewal_order, $amount_to_charge );
			return;
		}

		if ( $error ) {
			do_action( 'wc_gateway_monei_scheduled_subscription_payment_error', $error, $renewal_order, $amount_to_charge );
			$this->record_failure( $renewal_order, $error->getMessage(), ! $this->may_have_charged( $error ) );
			$renewal_order->save();
			if ( $renewal_order->has_status( 'failed' ) ) {
				$this->notify_buyer( $error->getMessage(), 'error' );
			}
			return;
		}

		$this->record( $payment, $renewal_order );
		$result = PaymentStatus::SUCCEEDED === (string) $payment->getStatus() ? 'success' : 'not_succeeded';
		do_action( "wc_gateway_monei_scheduled_subscription_payment_$result", $renewal_order, $amount_to_charge );
		$renewal_order->save();
	}

	/**
	 * Whether MONEI can have the payment although it gave no usable answer.
	 */
	private function may_have_charged( Exception $error ): bool {
		if ( ! $error instanceof ApiException || $error instanceof InvalidApiKeyException ) {
			return false;
		}
		$status = (int) $error->getCode();
		return $status < 400 || 408 === $status || $status >= 500;
	}

	private function record( Payment $payment, WC_Order $renewal_order ): void {
		$status = (string) $payment->getStatus();
		$notes  = __( 'MONEI Transaction id: ', 'monei' ) . $payment->getId() . '. <br><br>';
		$notes .= __( 'MONEI Status Message: ', 'monei' ) . $payment->getStatusMessage();

		if ( in_array( $status, self::REFUSED, true ) ) {
			$this->record_failure( $renewal_order, '<br>' . $notes, true, $payment->getId() );
			return;
		}

		$renewal_order->update_meta_data( '_payment_order_number_monei', $payment->getId() );
		// The callback fetch path moves an order only forward from this stored status.
		if ( CallbackVerifier::is_known_status( $status ) ) {
			$renewal_order->update_meta_data( '_payment_order_status_monei', $status );
		}

		if ( PaymentStatus::SUCCEEDED === $status ) {
			$renewal_order->delete_meta_data( self::FAILURE_META );
			$renewal_order->payment_complete( $payment->getId() );
			$renewal_order->add_order_note( __( 'Success Renewal scheduled_subscription_payment.', 'monei' ) . '<br>' . $notes );
			if ( 'completed' === monei_get_settings( 'orderdo', monei_get_option_key_from_order( $renewal_order ) ) ) {
				$renewal_order->update_status( 'completed', __( 'Order Completed by MONEI', 'monei' ) );
			}
			return;
		}

		if ( PaymentStatus::AUTHORIZED === $status ) {
			$renewal_order->delete_meta_data( self::FAILURE_META );
			$renewal_order->update_meta_data( '_payment_not_captured_monei', 1 );
			$renewal_order->add_order_note( $notes );
			$renewal_order->update_status( 'on-hold', __( 'Order On-Hold by MONEI', 'monei' ) );
			return;
		}

		$this->record_failure( $renewal_order, '<br>' . $notes . ' ' . $status, false, $payment->getId() );
	}

	/**
	 * @param string|null $payment_id Null when MONEI gave no payment.
	 */
	private function record_failure( WC_Order $renewal_order, string $reason, bool $is_refused, ?string $payment_id = null ): void {
		$is_refused = $is_refused || self::ANY_PAYMENT !== $renewal_order->get_meta( self::FAILURE_META, true );

		// WooCommerce Subscriptions deletes an early renewal order that is failed and asks the buyer to pay a new one,
		// which MONEI cannot connect to this payment.
		if ( ! $is_refused && $renewal_order->get_meta( '_subscription_renewal_early', true ) ) {
			$message = __( 'Payment pending confirmation', 'monei' );
			$renewal_order->delete_meta_data( self::FAILURE_META );
			$renewal_order->update_status( 'on-hold', $message );
			$renewal_order->add_order_note( $reason );
			$this->notify_buyer( $message, 'notice' );
			return;
		}

		if ( null !== $payment_id ) {
			$renewal_order->update_meta_data( self::FAILURE_META, $payment_id );
		}
		$renewal_order->update_status( 'failed' );
		$renewal_order->add_order_note( __( 'Error Renewal scheduled_subscription_payment. Reason: ', 'monei' ) . $reason );
	}

	private function notify_buyer( string $message, string $type ): void {
		if ( isset( $_REQUEST['process_early_renewal'] ) && ! wp_doing_cron() ) {  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wc_add_notice( $message, $type );
		}
	}

	/**
	 * The callback runs in another request, so only the database shows whether it recorded a payment.
	 */
	private function read_recorded_payment( WC_Order $renewal_order ): string {
		$renewal_order->read_meta_data( true );
		return $renewal_order->get_meta( '_payment_order_number_monei', true ) . ' ' . $renewal_order->get_meta( '_payment_order_status_monei', true );
	}
}
