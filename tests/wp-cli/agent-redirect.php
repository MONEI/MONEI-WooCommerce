<?php
/**
 * The buyer's return to completeUrl must not pay an agent order: only the verified IPN does.
 * A pending agent order with no review hold, whose total equals a SUCCEEDED payment, stays unpaid.
 *
 * Run: pnpm exec wp-env run tests-cli --env-cwd=wp-content/plugins/$(basename "$PWD") wp eval-file tests/wp-cli/agent-redirect.php
 */

use Monei\Model\Payment;
use Monei\Services\agent\AgentOrder;

if ( ! class_exists( 'WC_Monei_Redirect_Hooks' ) ) {
	require_once dirname( __DIR__, 2 ) . '/includes/class-wc-monei-redirect-hooks.php';
}

$order = wc_create_order();
if ( ! $order instanceof WC_Order ) {
	WP_CLI::error( 'agent redirect: cannot create the order' );
}
$order->set_payment_method( 'monei' );
$order->set_total( 10 );
$order->update_meta_data( AgentOrder::CHECKOUT_META, 'ucs_' . bin2hex( random_bytes( 16 ) ) );
$order->update_meta_data( AgentOrder::MODE_META, 'test' );
$order->save();

$payment = new Payment(
	array(
		'id'       => 'agent_redirect_' . $order->get_id(),
		'amount'   => 1000,
		'currency' => $order->get_currency(),
		'status'   => 'SUCCEEDED',
		'order_id' => (string) $order->get_id(),
	)
);

try {
	$verify = new ReflectionMethod( WC_Monei_Redirect_Hooks::class, 'verify_and_complete_order' );
	$verify->setAccessible( true );
	$verify->invoke( new WC_Monei_Redirect_Hooks(), $order->get_id(), $payment );

	$after = wc_get_order( $order->get_id() );
	$fails = array();
	if ( $after->is_paid() || 'pending' !== $after->get_status() ) {
		$fails[] = 'the order is ' . $after->get_status();
	}
	if ( '' !== (string) $after->get_meta( '_payment_order_number_monei', true ) ) {
		$fails[] = 'the redirect recorded the payment';
	}
} finally {
	$order->delete( true );
}

if ( $fails ) {
	WP_CLI::error( 'agent redirect: ' . implode( '; ', $fails ) );
}
WP_CLI::success( 'agent redirect: the redirect leaves the agent order unpaid' );
