<?php
/**
 * MONEI can add a payment status, a payment method, a card brand or a wallet before the plugin knows it.
 * An unknown status leaves the order and its stock as they are, in the callback, the buyer's return, a capture and a
 * refund, and a later success still counts. A paid payment pays the order, whatever the buyer paid with.
 *
 * A subscription keeps the sequence ID of its first payment, which each renewal needs, also without a card.
 *
 * The answers go through the SDK: only its network client is replaced.
 *
 * Run: pnpm exec wp-env run tests-cli --env-cwd=wp-content/plugins/$(basename "$PWD") wp eval-file tests/wp-cli/unknown-values.php
 */

use Monei\Api\PaymentsApi;
use Monei\Configuration;
use Monei\Core\ContainerProvider;
use Monei\Features\Subscriptions\WooCommerceSubscriptionsHandler;
use Monei\Features\Subscriptions\YithSubscriptionPluginHandler;
use Monei\Internal\GuzzleHttp\Client;
use Monei\Internal\GuzzleHttp\Handler\MockHandler;
use Monei\Internal\GuzzleHttp\Psr7\Response;
use Monei\MoneiClient;
use Monei\Services\ApiKeyService;
use Monei\Services\payment\MoneiPaymentServices;
use Monei\Services\sdk\MoneiSdkClientFactory;

add_filter( 'pre_wp_mail', '__return_true' );
if ( ! function_exists( 'ywsbs_get_subscription' ) ) {
	function ywsbs_get_subscription( $subscription ) {
		return $subscription;
	}
}
if ( ! class_exists( 'WC_Monei_Redirect_Hooks' ) ) {
	require_once dirname( __DIR__, 2 ) . '/includes/class-wc-monei-redirect-hooks.php';
}

$network          = new MockHandler();
$client           = new MoneiClient( 'pk_test_unknown_values', new Configuration() );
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

$ipn      = $set( new WC_Monei_IPN(), WC_Monei_IPN::class, 'moneiPaymentServices', $services );
$pre_auth = $set( new WC_Monei_Pre_Auth(), WC_Monei_Pre_Auth::class, 'moneiPaymentServices', $services );
$gateway  = WC()->payment_gateways()->payment_gateways()['monei'];
$callback = new ReflectionMethod( WC_Monei_IPN::class, 'handle_valid_ipn' );
$callback->setAccessible( true );
$return = new ReflectionMethod( WC_Monei_Redirect_Hooks::class, 'verify_and_complete_order' );
$return->setAccessible( true );
$redirect = new WC_Monei_Redirect_Hooks();

$product = new WC_Product_Simple();
$product->set_name( 'Unknown values' );
$product->set_regular_price( '10' );
$product->set_manage_stock( true );
$product->set_stock_quantity( 5 );
$product->save();

$orders = array();
$order  = function ( string $status, string $stored = '' ) use ( &$orders, $product ): WC_Order {
	$order = wc_create_order();
	if ( ! $order instanceof WC_Order ) {
		WP_CLI::error( 'unknown values: cannot create the order' );
	}
	$orders[] = $order;
	$order->add_product( $product, 1, array( 'total' => 10 ) );
	$order->set_payment_method( 'monei' );
	$order->set_total( 10 );
	$order->set_status( $status );
	if ( $stored ) {
		$order->update_meta_data( '_payment_order_number_monei', 'payment' );
		$order->update_meta_data( '_payment_order_status_monei', $stored );
	}
	if ( 'AUTHORIZED' === $stored ) {
		$order->update_meta_data( '_payment_not_captured_monei', 1 );
	}
	$order->save();
	return $order;
};
$body   = function ( WC_Order $order, string $status, array $payment_method = array() ): array {
	return array(
		'id'            => 'payment',
		'orderId'       => (string) $order->get_id(),
		'amount'        => 1000,
		'currency'      => 'EUR',
		'livemode'      => false,
		'status'        => $status,
		'paymentMethod' => $payment_method ? $payment_method : array( 'method' => 'bizum' ),
	);
};
$answer = function ( array $payment ) use ( $network ): void {
	$network->append( new Response( 200, array( 'Content-Type' => 'application/json' ), (string) wp_json_encode( $payment ) ) );
};
$state  = function ( WC_Order $order ) use ( $product ): array {
	$after = wc_get_order( $order->get_id() );
	return array( $after->get_status(), (string) $after->get_meta( '_payment_order_status_monei', true ), wc_get_product( $product->get_id() )->get_stock_quantity() );
};
$fails  = array();
$same   = function ( string $name, $expected, $actual ) use ( &$fails ): void {
	if ( $expected !== $actual ) {
		$fails[] = $name . ': ' . wp_json_encode( $actual ) . ', expected ' . wp_json_encode( $expected );
	}
};
$notes  = function ( WC_Order $order ): string {
	return implode( ' ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' ) );
};

try {
	// The signed callback does not use the SDK to read the body.
	$new = $order( 'pending', 'PENDING' );
	$answer( $body( $new, 'NEW_STATUS' ) );
	$callback->invoke( $ipn, $body( $new, 'NEW_STATUS' ) );
	$same( 'callback', array( 'pending', 'PENDING', 5 ), $state( $new ) );
	$network->reset();

	$new = $order( 'pending', 'PENDING' );
	$answer( $body( $new, 'NEW_STATUS' ) );
	$return->invoke( $redirect, $new->get_id(), $services->get_payment( 'payment' ) );
	$same( 'return', array( 'pending', 'PENDING', 5 ), $state( $new ) );

	$authorized = $order( 'on-hold', 'AUTHORIZED' );
	$stock      = $state( $authorized )[2];
	$answer( $body( $authorized, 'NEW_STATUS' ) );
	$pre_auth->capture_payment_when_pre_auth( $authorized->get_id() );
	$same( 'capture', array( 'on-hold', 'AUTHORIZED', $stock ), $state( $authorized ) );
	$same( 'capture note', true, false !== strpos( $notes( $authorized ), 'NEW_STATUS' ) );

	$paid  = $order( 'processing', 'SUCCEEDED' );
	$stock = $state( $paid )[2];
	$answer( $body( $paid, 'NEW_STATUS' ) );
	$same( 'refund answer', false, $gateway && $set( clone $gateway, get_class( $gateway ), 'moneiPaymentServices', $services )->process_refund( $paid->get_id(), 10 ) );
	$same( 'refund', array( 'processing', 'SUCCEEDED', $stock ), $state( $paid ) );
	$same( 'refund note', true, false !== strpos( $notes( $paid ), 'NEW_STATUS' ) );

	$methods = array(
		'method' => array( 'method' => 'newMethod' ),
		'brand'  => array(
			'method' => 'card',
			'card'   => array(
				'brand' => 'newBrand',
				'last4' => '4242',
			),
		),
		'wallet' => array(
			'method' => 'card',
			'card'   => array(
				'brand'              => 'visa',
				'last4'              => '4242',
				'tokenizationMethod' => 'newWallet',
			),
		),
	);
	foreach ( $methods as $name => $payment_method ) {
		foreach ( array( 'callback', 'return' ) as $path ) {
			$new     = $order( 'pending' );
			$payment = $body( $new, 'SUCCEEDED', $payment_method );
			$answer( $payment );
			if ( 'callback' === $path ) {
				$callback->invoke( $ipn, $payment );
			} else {
				$return->invoke( $redirect, $new->get_id(), $services->get_payment( 'payment' ) );
			}
			$same( "$path with an unknown $name", array( 'processing', 'SUCCEEDED' ), array_slice( $state( $new ), 0, 2 ) );
			$same( "$path with an unknown $name, shown in the order", true, '' !== (string) wc_get_order( $new->get_id() )->get_meta( '_monei_payment_method_display', true ) );
		}
	}

	foreach ( array( WooCommerceSubscriptionsHandler::class, YithSubscriptionPluginHandler::class ) as $handler ) {
		$subscription = new class() {
			/** @var array<string, mixed> */
			public array $meta = array();
			public function update_meta_data( string $key, $value ): void {
				$this->meta[ $key ] = $value;
			}
			public function update_subscription_meta( array $meta ): void {
				$this->meta = $meta;
			}
			public function save_meta_data(): void {}
		};
		$answer( array( 'sequenceId' => 'sequence' ) + $body( $new, 'SUCCEEDED', array( 'method' => 'newMethod' ) ) );
		ContainerProvider::getContainer()->get( $handler )->update_subscription_meta_data( array( $subscription ), $services->get_payment( 'payment' ) );
		$same( "$handler sequence", 'sequence', $subscription->meta['_monei_sequence_id'] ?? null );
	}
} finally {
	foreach ( $orders as $made ) {
		$made->delete( true );
	}
	$product->delete( true );
}

if ( $fails ) {
	WP_CLI::error( 'unknown values: ' . implode( '; ', $fails ) );
}
WP_CLI::success( 'unknown values: an unknown status changes no order, and an unknown method pays it' );
