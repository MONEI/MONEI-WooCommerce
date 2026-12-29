<?php
/**
 * The order of a subscription renewal shows what happened to the money, also when MONEI answers late or not at all.
 *
 * An authorized or unfinished renewal waits on hold. A refused one, or one without an answer, is failed, and a success
 * that the callback brings later still pays it. A callback that is faster than the answer wins, and the callback of a
 * refusal that the order already shows is not a second failure: WooCommerce Subscriptions counts each failure and
 * plans a retry for it.
 *
 * The answers go through the SDK: only its network client is replaced. A callback before the answer runs in its own
 * process, as in a shop.
 *
 * Run: pnpm exec wp-env run tests-cli --env-cwd=wp-content/plugins/$(basename "$PWD") wp eval-file tests/wp-cli/renewal-result.php
 */

use Monei\Api\PaymentsApi;
use Monei\Configuration;
use Monei\Features\Subscriptions\WooCommerceSubscriptionsHandler;
use Monei\Internal\GuzzleHttp\Client;
use Monei\Internal\GuzzleHttp\Exception\ConnectException;
use Monei\Internal\GuzzleHttp\Handler\MockHandler;
use Monei\Internal\GuzzleHttp\Psr7\Response;
use Monei\MoneiClient;
use Monei\Services\ApiKeyService;
use Monei\Services\payment\MoneiPaymentServices;
use Monei\Services\sdk\MoneiSdkClientFactory;

add_filter( 'pre_wp_mail', '__return_true' );

$network          = new MockHandler();
$client           = new MoneiClient( 'pk_test_renewal_result', new Configuration() );
$client->payments = new PaymentsApi( new Client( array( 'handler' => $network ) ), new Configuration() );
$factory          = new MoneiSdkClientFactory( new ApiKeyService() );
$set              = function ( $instance, string $class_name, string $name, $value ) {
	$property = new ReflectionProperty( $class_name, $name );
	$property->setAccessible( true );
	$property->setValue( $instance, $value );
	return $instance;
};
$set( $factory, MoneiSdkClientFactory::class, 'client', $client );
$services = new MoneiPaymentServices( $factory );
$handler  = new WooCommerceSubscriptionsHandler( $factory );
$pre_auth = $set( new WC_Monei_Pre_Auth(), WC_Monei_Pre_Auth::class, 'moneiPaymentServices', $services );
$ipn      = $set( new WC_Monei_IPN(), WC_Monei_IPN::class, 'moneiPaymentServices', $services );
$process  = new ReflectionMethod( WC_Monei_IPN::class, 'handle_valid_ipn' );
$process->setAccessible( true );

// WooCommerce completes a paid order without a product.
$orders = array();
$order  = function () use ( &$orders ): WC_Order {
	$order = wc_create_order();
	if ( ! $order instanceof WC_Order ) {
		WP_CLI::error( 'renewal result: cannot create the order' );
	}
	$orders[] = $order;
	$order->set_payment_method( 'monei' );
	$order->set_total( 10 );
	$order->update_meta_data( '_monei_sequence_id', 'sequence' );
	$order->save();
	return $order;
};
$body   = function ( WC_Order $order, string $status, string $id = 'renewal' ): array {
	return array(
		'id'            => $id,
		'orderId'       => (string) $order->get_id(),
		'amount'        => 1000,
		'currency'      => 'EUR',
		'livemode'      => false,
		'status'        => $status,
		'statusMessage' => 'Message of MONEI',
		'paymentMethod' => array( 'method' => 'bizum' ),
	);
};
$answer = function ( array $payment ): Response {
	return new Response( 200, array( 'Content-Type' => 'application/json' ), (string) wp_json_encode( $payment ) );
};
$renew  = function ( WC_Order $order, $result ) use ( $network, $handler ): void {
	$network->reset();
	$network->append( $result );
	$handler->scheduled_subscription_payment( 10, $order );
};
$lost   = function ( $request ): void {
	throw new ConnectException( 'The answer is lost', $request );
};
$status = function ( WC_Order $order ): string {
	clean_post_cache( $order->get_id() );
	return wc_get_order( $order->get_id() )->get_status();
};
// The callback fetches the payment to show its method.
$callback = function ( array $payment ) use ( $network, $answer, $ipn, $process ): void {
	$network->reset();
	$network->append( $answer( $payment ) );
	$process->invoke( $ipn, $payment );
};
// The other process has no network client to fetch the payment, and does not need it.
$fast_callback = function ( array $payment ): void {
	$code = sprintf(
		'putenv( "HTTPS_PROXY=http://127.0.0.1:9" ); $_SERVER["HTTPS_PROXY"] = "http://127.0.0.1:9"; add_filter( "pre_wp_mail", "__return_true" );'
		. ' $p = new ReflectionMethod( "WC_Monei_IPN", "handle_valid_ipn" ); $p->setAccessible( true ); $p->invoke( new WC_Monei_IPN(), json_decode( base64_decode( "%s" ), true ) );',
		base64_encode( (string) wp_json_encode( $payment ) ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	);
	WP_CLI::launch_self( 'eval', array( $code ), array(), true, true );
};
$fails = array();
$same  = function ( string $name, $expected, $actual ) use ( &$fails ): void {
	if ( $expected !== $actual ) {
		$fails[] = $name . ': ' . wp_json_encode( $actual ) . ', expected ' . wp_json_encode( $expected );
	}
};

try {
	$paid = $order();
	$renew( $paid, $answer( $body( $paid, 'SUCCEEDED' ) ) );
	$sent = json_decode( (string) $network->getLastRequest()->getBody(), true );
	$same( 'paid', 'completed', $status( $paid ) );
	// Without the stored status, a callback of this success pays the order again after the merchant cancelled it.
	$same( 'stored status', 'SUCCEEDED', wc_get_order( $paid->get_id() )->get_meta( '_payment_order_status_monei', true ) );
	$same( 'callback address', WC()->api_request_url( 'monei_ipn' ), $sent['callbackUrl'] ?? null );

	$authorized = $order();
	$renew( $authorized, $answer( $body( $authorized, 'AUTHORIZED' ) ) );
	$same( 'authorized', 'on-hold', $status( $authorized ) );
	$network->append( $answer( $body( $authorized, 'SUCCEEDED' ) ) );
	$pre_auth->capture_payment_when_pre_auth( $authorized->get_id() );
	$same( 'captured payment', '/v1/payments/renewal/capture', $network->getLastRequest()->getUri()->getPath() );

	foreach ( array( 'PENDING', 'NEW_STATUS' ) as $unfinished ) {
		$waiting = $order();
		$renew( $waiting, $answer( $body( $waiting, $unfinished ) ) );
		$same( $unfinished, 'on-hold', $status( $waiting ) );
		$callback( $body( $waiting, 'SUCCEEDED' ) );
		$same( "$unfinished, then paid", 'completed', $status( $waiting ) );
	}

	$refused = $order();
	$renew( $refused, $answer( $body( $refused, 'FAILED' ) ) );
	$same( 'refused', 'failed', $status( $refused ) );
	// WooCommerce Subscriptions sets the order back to pending until the retry.
	$refused->update_status( 'pending' );
	$callback( $body( $refused, 'FAILED' ) );
	$same( 'callback of the same refusal', 'pending', $status( $refused ) );
	$callback( $body( $refused, 'FAILED', 'retry' ) );
	$same( 'callback of another refusal', 'failed', $status( $refused ) );

	$unanswered = $order();
	$renew( $unanswered, $lost );
	$same( 'lost answer', 'failed', $status( $unanswered ) );
	$callback( $body( $unanswered, 'SUCCEEDED' ) );
	$same( 'lost answer, then paid', 'completed', $status( $unanswered ) );

	$faster = $order();
	$renew(
		$faster,
		function ( $request ) use ( $faster, $body, $fast_callback, $lost ) {
			$fast_callback( $body( $faster, 'SUCCEEDED' ) );
			$lost( $request );
		}
	);
	$same( 'paid by the callback, then a lost answer', 'completed', $status( $faster ) );

	$faster = $order();
	$renew(
		$faster,
		function () use ( $faster, $body, $fast_callback, $answer ) {
			$fast_callback( $body( $faster, 'SUCCEEDED' ) );
			return $answer( $body( $faster, 'PENDING' ) );
		}
	);
	$same( 'paid by the callback, then an old answer', 'completed', $status( $faster ) );
} finally {
	foreach ( $orders as $made ) {
		$made->delete( true );
	}
}

if ( $fails ) {
	WP_CLI::error( 'renewal result: ' . implode( '; ', $fails ) );
}
WP_CLI::success( 'renewal result: each renewal order shows what happened to the money' );
