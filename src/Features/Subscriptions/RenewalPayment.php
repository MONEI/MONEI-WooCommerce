<?php

namespace Monei\Features\Subscriptions;

use Exception;
use Monei\Model\Payment;
use Monei\Model\PaymentStatus;
use Monei\Services\CallbackVerifier;
use Monei\Services\payment\MoneiPaymentServices;
use WC_Monei_Logger;
use WC_Order;

/**
 * Charges a renewal order and records the result, for each subscription plugin.
 *
 * MONEI also sends the result to the callback, which can arrive before the answer or long after it. The callback pays
 * an order that this class put on hold or set to failed.
 */
class RenewalPayment {

	/** The payment whose refusal the order already shows. Its callback must not count as a second failure. */
	public const REFUSED_META = '_monei_refused_renewal_payment';

	private const REFUSED = array( PaymentStatus::FAILED, PaymentStatus::CANCELED, PaymentStatus::EXPIRED );

	private MoneiPaymentServices $moneiPaymentServices;

	public function __construct( MoneiPaymentServices $moneiPaymentServices ) {
		$this->moneiPaymentServices = $moneiPaymentServices;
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

		$recorded_before = $this->get_recorded_payment_id( $renewal_order );
		try {
			$payment = $this->moneiPaymentServices->recurring_payment( $sequence_id, $payload );
			if ( $recorded_before === $this->get_recorded_payment_id( $renewal_order ) ) {
				$this->record( $payment, $renewal_order );
			}
			$result = PaymentStatus::SUCCEEDED === (string) $payment->getStatus() ? 'success' : 'not_succeeded';
			do_action( "wc_gateway_monei_scheduled_subscription_payment_$result", $renewal_order, $amount_to_charge );
			$renewal_order->save();
		} catch ( Exception $e ) {
			do_action( 'wc_gateway_monei_scheduled_subscription_payment_error', $e, $renewal_order, $amount_to_charge );
			WC_Monei_Logger::logError( $e );
			if ( $recorded_before !== $this->get_recorded_payment_id( $renewal_order ) ) {
				return;
			}
			// A retry is safe after a lost answer: MONEI refuses a second payment of an order that is pending or paid.
			$renewal_order->update_status( 'failed' );
			$renewal_order->add_order_note( __( 'Error Renewal scheduled_subscription_payment. Reason: ', 'monei' ) . $e->getMessage() );
			$renewal_order->save();
			if ( isset( $_REQUEST['process_early_renewal'] ) && ! wp_doing_cron() ) {  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wc_add_notice( $e->getMessage(), 'error' );
			}
		}
	}

	private function record( Payment $payment, WC_Order $renewal_order ): void {
		$status = (string) $payment->getStatus();
		$notes  = __( 'MONEI Transaction id: ', 'monei' ) . $payment->getId() . '. <br><br>';
		$notes .= __( 'MONEI Status Message: ', 'monei' ) . $payment->getStatusMessage();

		if ( in_array( $status, self::REFUSED, true ) ) {
			$renewal_order->update_meta_data( self::REFUSED_META, $payment->getId() );
			$renewal_order->update_status( 'failed' );
			$renewal_order->add_order_note( __( 'Error Renewal scheduled_subscription_payment. Reason: ', 'monei' ) . '<br>' . $notes );
			return;
		}

		$renewal_order->update_meta_data( '_payment_order_number_monei', $payment->getId() );
		// The callback fetch path moves an order only forward from this stored status.
		if ( CallbackVerifier::is_known_status( $status ) ) {
			$renewal_order->update_meta_data( '_payment_order_status_monei', $status );
		}

		if ( PaymentStatus::SUCCEEDED === $status ) {
			$renewal_order->payment_complete( $payment->getId() );
			$renewal_order->add_order_note( __( 'Success Renewal scheduled_subscription_payment.', 'monei' ) . '<br>' . $notes );
			return;
		}

		$is_authorized = PaymentStatus::AUTHORIZED === $status;
		if ( $is_authorized ) {
			$renewal_order->update_meta_data( '_payment_not_captured_monei', 1 );
		}
		$renewal_order->add_order_note( $notes . ' ' . $status );
		$renewal_order->update_status( 'on-hold', $is_authorized ? __( 'Order On-Hold by MONEI', 'monei' ) : __( 'Payment pending confirmation', 'monei' ) );
	}

	/**
	 * The callback runs in another request, so only the database shows whether it recorded a payment.
	 */
	private function get_recorded_payment_id( WC_Order $renewal_order ): string {
		$renewal_order->read_meta_data( true );
		return (string) $renewal_order->get_meta( '_payment_order_number_monei', true );
	}
}
