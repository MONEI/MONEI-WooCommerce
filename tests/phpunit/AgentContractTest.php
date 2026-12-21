<?php

namespace Monei\Tests;

require_once __DIR__ . '/AgentWooFixture.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-wc-monei-ipn.php';
require_once dirname( __DIR__, 2 ) . '/includes/woocommerce-gateway-monei-core-functions.php';

use Monei\ApiException;
use Monei\Core\Container;
use Monei\Core\ContainerProvider;
use Monei\Model\CreatePaymentRequest;
use Monei\Model\Payment;
use Monei\Model\PaymentNextAction;
use Monei\ObjectSerializer;
use Monei\Services\agent\AgentAttempts;
use Monei\Services\agent\AgentCatalog;
use Monei\Services\agent\AgentFeed;
use Monei\Services\agent\AgentLock;
use Monei\Services\agent\AgentOrder;
use Monei\Services\agent\AgentRegistration;
use Monei\Services\agent\AgentRoutes;
use Monei\Services\agent\AgentSignature;
use Monei\Services\CallbackVerifier;
use Monei\Services\payment\MoneiPaymentServices;
use Monei\Services\PaymentMethodFormatter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use WC_Monei_IPN;
use WC_Order;
use WC_Product;
use WC_Shipping_Rate;
use WP_Rewrite;

class AgentContractTest extends TestCase {
	private const SHOP     = '00000000-0000-4000-8000-000000000001';
	private const CHECKOUT = 'ucs_contract_test';
	private const SECRET   = 'mksec_agent_shop_contract_test';
	// Contract v1.2, "Example answers": a real MONEI 400 body from the dev API.
	private const MONEI_400_BODY = '{"status":"BadRequestError","statusCode":400,"message":"Invalid option: expected one of \"EUR\"|\"USD\"|\"GBP\"|\"JPY\"|\"CHF\"|\"SEK\"|\"DKK\"|\"PLN\"|\"JOD\" at \"body.currency\"","requestId":"03cc62dd-afdc-492b-a390-3dd0fe6d9ef5","requestTime":"2026-12-16T15:57:51Z","details":{"errors":[],"properties":{"body":{"errors":[],"properties":{"currency":{"errors":["Invalid option: expected one of \"EUR\"|\"USD\"|\"GBP\"|\"JPY\"|\"CHF\"|\"SEK\"|\"DKK\"|\"PLN\"|\"JOD\""]}}}}}}';

	private MemoryOptionStore $options;
	private AgentRoutes $routes;
	private AgentFeed $feed;
	private AgentOrder $orders;
	private bool $feed_locked;
	/** @var MoneiPaymentServices&MockObject */
	private MoneiPaymentServices $payments;
	private array $records;
	private int $now;
	private array $create;
	private array $outcomes;
	private array $payment_states;
	private int $reserve_delay;
	/** The AgentRoutes constructor arguments. */
	private array $route_parts;

	protected function setUp(): void {
		WC_Order::$orders = array();
		WC_Order::$adjust_saved_total = null;
		WC_Order::$on_saved_totals = null;
		WC_Order::$store_currency = 'EUR';
		WC_Order::$shipping_rates = array();
		WC_Order::$stock_holds = array();
		WC_Order::$minimum_shipping_subtotal = null;
		WC_Order::$orphan_tax_saves = 0;
		WC_Order::$display_prices_with_tax = false;
		WC_Order::$shipping_enabled = true;
		WC_Order::$gateways = array( 'monei' => 'yes', 'monei_bizum' => 'yes' );
		$this->reserve_delay = 0;
		unset( $GLOBALS['agent_fixture_woo'] );
		$this->feed_locked = false;
		WC_Product::$products = array();
		$GLOBALS['agent_fixture_hooks'] = array();
		$GLOBALS['agent_fixture_hook_priorities'] = array();
		unset( $GLOBALS['wp_rewrite'], $GLOBALS['agent_fixture_home'], $_SERVER['REQUEST_URI'] );
		$GLOBALS['agent_fixture_transients'] = array();
		$GLOBALS['agent_fixture_pages'] = array();
		new WC_Product( 42 );
		$this->now      = 1796040000;
		$this->records  = array();
		$this->create   = array();
		$this->outcomes = array();
		$this->payment_states = array();
		$this->options  = new MemoryOptionStore(
			array(
				AgentRegistration::ENABLED_OPTION => 'yes',
				'monei_apikey_mode'                => 'test',
				'monei_test_signing_secret'        => self::SECRET,
				'monei_live_signing_secret'        => self::SECRET,
				'monei_agent_registration_test'   => array(
					'agentShopId' => self::SHOP,
					'enabled'     => true,
				),
				'monei_agent_registration_live'   => array(
					'agentShopId' => self::SHOP . '-live',
					'enabled'     => true,
				),
			)
		);
		$attempts       = $this->fake_attempts();
		$this->payments = $this->createMock( MoneiPaymentServices::class );
		$this->payments->method( 'create_payment' )->willReturnCallback(
			function ( CreatePaymentRequest $payload, string $mode ) {
				$wire           = json_decode( json_encode( ObjectSerializer::sanitizeForSerialization( $payload ) ), true );
				$this->create[] = $wire + array( 'mode' => $mode );
				$attempt        = $wire['metadata']['attempt'];
				$this->assertSame( 'creating', $this->records[ $wire['metadata']['agentCheckoutId'] ][ $attempt ]['state'] );
				$this->assertSame( $wire['amount'], $this->records[ $wire['metadata']['agentCheckoutId'] ][ $attempt ]['amount'] );
				$this->assertSame( $wire['orderId'], (string) $this->records[ $wire['metadata']['agentCheckoutId'] ][ $attempt ]['order_id'] );
				$outcome = array_shift( $this->outcomes );
				if ( $outcome instanceof ApiException ) {
					throw $outcome;
				}
				return new Payment(
					array(
						'id'          => 'payment-' . count( $this->create ),
						'amount'      => $wire['amount'],
						'currency'    => $wire['currency'],
						'status'      => $outcome['status'] ?? 'PENDING',
						'status_code' => $outcome['statusCode'] ?? null,
					)
				);
			}
		);
		$this->payments->method( 'get_payment' )->willReturnCallback(
			fn( $id ) => new Payment(
				( $this->payment_states[ $id ] ?? array() ) + array(
					'status'      => 'PENDING',
					'next_action' => new PaymentNextAction( array( 'type' => 'CONFIRM' ) ),
				)
			)
		);

		$lock = $this->createMock( AgentLock::class );
		$lock->method( 'run' )->willReturnCallback(
			function ( $name, $work ) {
				if ( $this->feed_locked && str_starts_with( $name, 'feed:' ) ) {
					throw new \RuntimeException( 'Feed rebuild in progress' );
				}
				return $work();
			}
		);
		$registration = new AgentRegistration( $this->options, fn() => array(), 'home_url', fn() => null, $lock );
		$catalog      = new AgentCatalog();
		$this->orders = new AgentOrder( $attempts, $catalog, $this->payments, fn() => $this->now );
		$this->feed   = new AgentFeed( $catalog, $lock );
		$this->route_parts = array(
			$registration,
			new AgentSignature( $registration, fn() => $this->now ),
			$catalog,
			$this->orders,
			$this->feed,
		);
		$this->routes      = new AgentRoutes( ...$this->route_parts );
	}

	public function test_signature_cannot_cross_the_time_route_or_shop_boundary(): void {
		$body = $this->request();
		$this->assertSame( 401, $this->send( $body, 'agent.order', null, 'wrong-secret' )['status'] );
		$this->assertSame( 401, $this->send( $body, 'agent.order', $this->now - 301 )['status'] );
		$this->assertSame( 401, $this->send( $body, 'agent.order', $this->now + 301 )['status'] );
		$this->assertSame( 401, $this->send( array( 'type' => 'agent.quote' ) + $body )['status'] );
		$this->assertSame( 401, $this->send( array( 'agentShopId' => 'other-shop' ) + $body )['status'] );
		foreach ( array( '', 't=nope', 't=1796040000,v1=' . str_repeat( '0', 64 ) ) as $header ) {
			$this->assertSame( 401, $this->routes->dispatch( 'agent.order', json_encode( $body ), $header )['status'] );
		}
		$this->options->delete( 'monei_test_signing_secret' );
		$this->assertSame( 401, $this->send( $body )['status'] );
		$this->assertSame( array(), $this->create );
	}

	public function test_wrong_mode_price_currency_or_stock_cannot_start_a_payment(): void {
		// Contract v1.2, "Example answers": `mode`, `total_changed` and `out_of_stock`.
		$this->assertSame(
			'{"error":"mode"}',
			json_encode(
				$this->answer(
					array(
						'mode'        => 'live',
						'agentShopId' => self::SHOP . '-live',
					)
				)
			)
		);
		$this->assertSame( '{"error":"total_changed"}', json_encode( $this->answer( array( 'expectedTotal' => 999 ) ) ) );
		$this->assertSame( '{"error":"total_changed"}', json_encode( $this->answer( array( 'currency' => 'USD' ) ) ) );
		$this->assertSame(
			'{"error":"out_of_stock","message":"A requested item or quantity is unavailable."}',
			json_encode( $this->answer( array( 'lines' => array( array( 'id' => '42', 'quantity' => 6 ) ) ) ) )
		);
		$this->assertSame( array(), WC_Order::$orders );
		$this->assertSame( array(), $this->create );
	}

	public function test_a_change_during_final_woo_recalculation_cannot_start_a_bizum_push(): void {
		WC_Order::$adjust_saved_total = 1.0;
		// Contract v1.2, "Example answers": `total_changed`.
		$this->assertSame( '{"error":"total_changed"}', json_encode( $this->answer( array( 'bizumPhone' => '+34600000000', 'sessionId' => null ) ) ) );
		$this->assertSame( array(), $this->create );
		$this->assertSame( array(), $this->records );
	}

	/** @dataProvider unsupported_currencies */
	public function test_a_shop_in_jpy_or_jod_refuses_the_quote_and_the_order_before_any_payment( string $currency, int $total ): void {
		WC_Order::$store_currency = $currency;
		$quote = $this->send( array( 'type' => 'agent.quote', 'currency' => $currency ) + $this->request(), 'agent.quote' );
		$this->assertSame( array( array( 'code' => 'price_changed' ) ), $quote['body']['messages'] );
		$order = array( 'currency' => $currency, 'expectedTotal' => $total );
		// Contract v1.2, "Example answers": `total_changed`.
		$this->assertSame( '{"error":"total_changed"}', json_encode( $this->answer( $order ) ) );
		// Order rule 7: the refusal comes before the deadline's `unknown`, which saves an order.
		$this->assertSame( '{"error":"total_changed"}', json_encode( $this->answer( $order + array( 'submitBefore' => $this->now - 1 ) ) ) );
		// A quote accepted in EUR before the shop switched to this currency.
		$this->assertSame( '{"error":"total_changed"}', json_encode( $this->answer( array( 'submitBefore' => $this->now - 1 ) ) ) );
		$this->assertSame( array(), WC_Order::$orders );
		$this->assertSame( array(), $this->records );
		$this->assertSame( array(), $this->create );

		// An attempt that 7.6.0 stored in this currency still replays its payment.
		$stored = new WC_Order();
		$stored->save();
		$payment = array( 'paymentId' => 'stored-' . $currency, 'amount' => $total, 'currency' => $currency, 'orderRef' => (string) $stored->get_id() );
		$this->records[ self::CHECKOUT ][1] = array(
			'checkout_id' => self::CHECKOUT,
			'attempt'     => 1,
			'order_id'    => $stored->get_id(),
			'mode'        => 'test',
			'amount'      => $total,
			'currency'    => $currency,
			'state'       => 'finished',
			'started_at'  => $this->now,
			'result'      => json_encode( $payment ),
		);
		$this->assertSame( $payment, array_intersect_key( $this->answer( $order ), $payment ) );
		$this->assertSame( array(), $this->create );
	}

	/** The totals 7.6.0 charged for one item at 10: JPY with no decimals, JOD with three. */
	public function unsupported_currencies(): array {
		return array(
			'zero-decimal JPY'  => array( 'JPY', 10 ),
			'three-decimal JOD' => array( 'JOD', 10000 ),
		);
	}

	/** @dataProvider instruments */
	public function test_guest_payment_keeps_the_instrument_binding_and_signed_ipn_pays_the_same_order( string $gateway, array $instrument ): void {
		$first = $this->answer( $instrument );
		$order = wc_get_order( $first['orderRef'] );
		$this->assertSame( $gateway, $order->get_payment_method() );
		$this->assertSame( 0, $order->get_customer_id() );
		$this->assertSame( 'Avenida del Prado 1', $order->get_address( 'billing' )['address_1'] );
		$this->assertSame( 'Madrid', $order->get_address( 'billing' )['city'] );
		$this->assertSame( 'guest@example.com', $this->create[0]['customer']['email'] );
		$this->assertSame( array( 'agentCheckoutId' => self::CHECKOUT, 'attempt' => 1 ), $this->create[0]['metadata'] );
		$this->assertSame( $first['orderRef'], $this->create[0]['orderId'] );
		if ( isset( $instrument['bizumPhone'] ) ) {
			$this->assertSame( $instrument['bizumPhone'], $this->create[0]['paymentMethod']['bizum']['phoneNumber'] );
		} else {
			$this->assertSame( 'ucp_bound', $this->create[0]['sessionId'] );
		}
		$this->assertStringContainsString( '/checkout/order-received/', $first['orderUrl'] );
		// Contract v1.2, "Example answers": a success, with `orderPaid` and `orderUrl` once the order exists.
		$success = '{"paymentId":"payment-1","amount":1000,"currency":"EUR","orderRef":"100","orderPaid":%s,"orderUrl":' . json_encode( $first['orderUrl'] ) . '}';
		$this->assertSame( sprintf( $success, 'false' ), json_encode( $first ) );
		$this->assertSame( $first, $this->answer( $instrument ) );

		$this->ipn( $first, 1, 'SUCCEEDED' );
		// Contract v1.2, "Example answers": a success after the callback paid the order.
		$this->assertSame( sprintf( $success, 'true' ), json_encode( $this->answer( $instrument ) ) );
		$this->assertSame( 'payment-1', $order->get_meta( '_payment_order_number_monei', true ) );
		$this->assertCount( 1, $this->create );
	}

	public function instruments(): array {
		return array(
			'card uses the bound session' => array( 'monei', array() ),
			'bizum sends the push number' => array( 'monei_bizum', array( 'bizumPhone' => '+34600000000', 'sessionId' => null ) ),
		);
	}

	public function test_a_retry_after_failure_rebuilds_lines_and_late_signed_failures_cannot_overwrite_the_winner(): void {
		$first = $this->answer();
		$this->ipn( $first, 1, 'FAILED' );
		$order = wc_get_order( $first['orderRef'] );
		$this->assertSame( 'failed', $order->get_status() );

		new WC_Product( 43, array( 'price' => 6 ) );
		$next = array( 'attempt' => 2, 'expectedTotal' => 1200, 'lines' => array( array( 'id' => '43', 'quantity' => 2 ) ) );
		$paid = $this->answer( $next );
		$this->assertSame( $first['orderRef'], $paid['orderRef'] );
		$this->assertNotSame( $first['paymentId'], $paid['paymentId'] );
		$this->assertSame( 1200, $paid['amount'] );
		$this->assertSame( 43, $order->get_items()[0]->get_product_id() );
		$this->assertSame( 2, $order->get_items()[0]->get_quantity() );
		$this->assertCount( 1, WC_Order::$orders );

		$this->ipn( $paid, 2, 'SUCCEEDED' );
		$meta = $order->payment_meta();
		foreach ( array( 'FAILED', 'CANCELED' ) as $late_status ) {
			$this->ipn( $first, 1, $late_status );
			$this->assertSame( 'processing', $order->get_status() );
			$this->assertSame( $meta, $order->payment_meta() );
		}
		$this->assertSame( $paid['paymentId'], $order->get_meta( '_payment_order_number_monei', true ) );
		// Bug: payment_complete() with no ID leaves the order transaction ID empty, so the order shows no MONEI payment.
		$this->assertSame( $paid['paymentId'], $order->get_transaction_id() );
	}

	/** @dataProvider duplicates */
	public function test_a_provider_duplicate_keeps_the_reference_and_can_be_retried_on_the_same_reservation( string $message, string $answer ): void {
		$prior = $this->answer();
		$this->outcomes[] = new ApiException( 'duplicate', 400, array(), json_encode( array( 'message' => $message ) ) );
		$this->assertSame( $answer, json_encode( $this->answer( array( 'attempt' => 2 ) ) ) );
		$this->payment_states[ $prior['paymentId'] ] = array( 'status' => 'FAILED' );
		$this->assertSame( 'payment-3', $this->answer( array( 'attempt' => 2 ) )['paymentId'] );
		$this->assertCount( 2, $this->records[ self::CHECKOUT ] );
	}

	/** Contract v1.2, "Example answers": `already_paid` and `pending_processing`. */
	public function duplicates(): array {
		return array(
			array( 'The order "100" has already been paid', '{"error":"already_paid","orderRef":"100"}' ),
			array( 'The order "100" has already been authorized', '{"error":"already_paid","orderRef":"100"}' ),
			array( 'The order "100" is pending processing', '{"error":"pending_processing","orderRef":"100"}' ),
		);
	}

	public function test_an_unconfirmed_pending_attempt_cannot_block_a_new_payment_and_e703_returns_the_payment_id(): void {
		$first = $this->answer();
		$this->outcomes[] = array( 'status' => 'PENDING', 'statusCode' => 'E703' );
		$second = $this->answer( array( 'attempt' => 2 ) );
		$this->assertSame( $first['orderRef'], $second['orderRef'] );
		$this->assertSame( 'payment-2', $second['paymentId'] );
		$this->assertCount( 2, $this->create );
	}

	/** @dataProvider unsettled_attempts */
	public function test_an_unsettled_attempt_keeps_its_order_lines_when_a_new_attempt_arrives( string $state, string $answer ): void {
		$prior = $this->answer();
		$this->records[ self::CHECKOUT ][1]['state'] = $state;
		new WC_Product( 43, array( 'price' => 6 ) );
		$next = $this->answer( array( 'attempt' => 2, 'expectedTotal' => 1200, 'lines' => array( array( 'id' => '43', 'quantity' => 2 ) ) ) );
		$this->assertSame( $answer, json_encode( $next ) );
		$order = wc_get_order( $prior['orderRef'] );
		$this->assertSame( 42, $order->get_items()[0]->get_product_id() );
		$this->assertSame( 10.0, $order->get_total() );
		$this->assertCount( 1, $this->create );
	}

	/** Contract v1.2, "Errors": `in_flight` is only for this attempt's own create, so an earlier one answers `pending_processing`. */
	public function unsettled_attempts(): array {
		return array(
			array( 'creating', '{"error":"pending_processing","orderRef":"100"}' ),
			array( 'unknown', '{"error":"pending_processing","orderRef":"100"}' ),
			array( 'blocked', '{"error":"pending_processing","orderRef":"100"}' ),
		);
	}

	/** @dataProvider attempts_with_no_known_payment */
	public function test_an_attempt_with_no_known_payment_closes_600_seconds_after_its_reservation( string $state ): void {
		$this->outcomes[] = new ApiException( 'timeout', 0 );
		$this->answer();
		$this->records[ self::CHECKOUT ][1]['state'] = $state;
		$this->now += 599;
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 2 ) ) ) );
		++$this->now;
		$this->assertSame( 'payment-2', $this->answer( array( 'attempt' => 2 ) )['paymentId'] );
	}

	public function attempts_with_no_known_payment(): array {
		return array(
			'create got no answer' => array( 'unknown' ),
			'create still running' => array( 'creating' ),
		);
	}

	public function test_when_every_earlier_attempt_is_blocked_time_never_opens_a_new_one(): void {
		$this->outcomes[] = new ApiException( 'duplicate', 400, array(), json_encode( array( 'message' => 'The order "100" is pending processing' ) ) );
		$this->answer();
		$this->now += 600;
		// Contract v1.2, "Closed attempt" and test 26.
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 2 ) ) ) );
		$this->assertCount( 1, $this->create );
	}

	public function test_an_attempt_that_sent_no_create_is_closed_at_once(): void {
		$this->reserve_delay = 300;
		$unsent = $this->answer();
		$this->reserve_delay = 0;
		// Contract v1.2, "Example answers": `unknown`.
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $unsent ) );
		$this->assertSame( $unsent, $this->answer() );
		$this->assertSame( array(), $this->create );
		$this->assertSame( 'payment-1', $this->answer( array( 'attempt' => 2 ) )['paymentId'] );
	}

	public function test_an_attempt_that_sent_no_create_cannot_hide_the_payment_before_it(): void {
		$open = $this->answer();
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 2, 'submitBefore' => $this->now - 1 ) ) ) );
		$this->payment_states[ $open['paymentId'] ] = array(
			'status'      => 'PENDING',
			'next_action' => new PaymentNextAction( array( 'type' => 'CHALLENGE' ) ),
		);
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 3 ) ) ) );
		$this->assertCount( 1, $this->create );
	}

	/** @dataProvider attempts_with_no_payment */
	public function test_an_attempt_with_no_payment_cannot_hide_the_payment_before_it( ApiException $outcome, int $wait ): void {
		$open = $this->answer();
		$this->outcomes[] = $outcome;
		$this->answer( array( 'attempt' => 2 ) );
		$this->now += $wait;
		$this->payment_states[ $open['paymentId'] ] = array(
			'status'      => 'PENDING',
			'next_action' => new PaymentNextAction( array( 'type' => 'CHALLENGE' ) ),
		);
		// Contract v1.2.1, "Closed attempt": an earlier attempt with no payment is skipped.
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 3, 'submitBefore' => $this->now + 300 ) ) ) );
		$this->payment_states[ $open['paymentId'] ] = array( 'status' => 'FAILED' );
		$this->assertSame( 'payment-3', $this->answer( array( 'attempt' => 3, 'submitBefore' => $this->now + 300 ) )['paymentId'] );
	}

	public function attempts_with_no_payment(): array {
		return array(
			'its create got create_failed'      => array( new ApiException( 'Bad Request', 400, array(), self::MONEI_400_BODY ), 0 ),
			'no known payment past the cutoff' => array( new ApiException( 'timeout', 0 ), 600 ),
		);
	}

	public function test_a_blocked_attempt_after_one_that_sent_no_create_keeps_new_attempts_waiting(): void {
		$this->answer( array( 'submitBefore' => $this->now - 1 ) );
		$this->outcomes[] = new ApiException( 'duplicate', 400, array(), json_encode( array( 'message' => 'The order "100" is pending processing' ) ) );
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 2 ) ) ) );
		// Contract v1.2, "Closed attempt": every earlier attempt that could hold a payment is `blocked`.
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 3 ) ) ) );
		$this->assertCount( 1, $this->create );
	}

	public function test_a_deadline_that_passes_while_the_order_is_rebuilt_records_an_attempt_that_sent_no_create(): void {
		WC_Order::$on_saved_totals = function () {
			$this->now += 300;
		};
		$unsent = $this->answer();
		WC_Order::$on_saved_totals = null;
		// Contract v1.2, order rule 6: `unknown` with `orderRef`, and the attempt records that it sent no create.
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $unsent ) );
		$this->assertSame(
			array( 'unknown', '{"error":"unknown","orderRef":"100","notSent":true}' ),
			array( $this->records[ self::CHECKOUT ][1]['state'], $this->records[ self::CHECKOUT ][1]['result'] )
		);
		$this->assertSame( array(), WC_Order::$stock_holds );
		$this->assertSame( array(), $this->create );
		$this->assertSame( 'payment-1', $this->answer( array( 'attempt' => 2, 'submitBefore' => $this->now + 300 ) )['paymentId'] );
	}

	public function test_a_blocked_attempt_retries_its_own_create(): void {
		$this->outcomes[] = new ApiException( 'duplicate', 400, array(), json_encode( array( 'message' => 'The order "100" is pending processing' ) ) );
		$blocked = $this->answer();
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $blocked ) );
		$retry = $this->answer();
		$this->assertSame( 'payment-2', $retry['paymentId'] );
	}

	public function test_a_blocked_retry_whose_deadline_passes_during_the_rebuild_stays_blocked(): void {
		$this->outcomes[] = new ApiException( 'duplicate', 400, array(), json_encode( array( 'message' => 'The order "100" is pending processing' ) ) );
		$this->answer();
		WC_Order::$on_saved_totals = function () {
			$this->now += 300;
		};
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $this->answer() ) );
		WC_Order::$on_saved_totals = null;
		// Contract v1.2, "Closed attempt": a `blocked` attempt is never closed.
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 2, 'submitBefore' => $this->now + 300 ) ) ) );
		$this->assertCount( 1, $this->create );
	}

	public function test_a_blocked_retry_whose_deadline_passes_after_its_reservation_stays_blocked(): void {
		$this->outcomes[] = new ApiException( 'duplicate', 400, array(), json_encode( array( 'message' => 'The order "100" is pending processing' ) ) );
		$this->answer();
		$this->reserve_delay = 300;
		// Contract v1.2, order rule 6: `unknown` with `orderRef`.
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $this->answer() ) );
		$this->reserve_delay = 0;
		// Contract v1.2, "Closed attempt": a `blocked` attempt is never closed.
		$this->assertSame(
			array( 'blocked', '{"error":"pending_processing","orderRef":"100"}' ),
			array( $this->records[ self::CHECKOUT ][1]['state'], $this->records[ self::CHECKOUT ][1]['result'] )
		);
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 2, 'submitBefore' => $this->now + 300 ) ) ) );
		$this->assertCount( 1, $this->create );
	}

	public function test_a_blocked_retry_that_arrives_after_its_deadline_stays_blocked(): void {
		$this->outcomes[] = new ApiException( 'duplicate', 400, array(), json_encode( array( 'message' => 'The order "100" is pending processing' ) ) );
		$this->answer();
		$this->now += 300;
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $this->answer( array( 'submitBefore' => $this->now - 1 ) ) ) );
		// Contract v1.2, "Closed attempt": a `blocked` attempt is never closed.
		$this->assertSame(
			array( 'blocked', '{"error":"pending_processing","orderRef":"100"}' ),
			array( $this->records[ self::CHECKOUT ][1]['state'], $this->records[ self::CHECKOUT ][1]['result'] )
		);
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 2 ) ) ) );
		$this->assertCount( 1, $this->create );
	}

	public function test_a_first_attempt_after_its_deadline_records_that_it_sent_no_create(): void {
		$late = array( 'submitBefore' => $this->now - 1 );
		// Contract v1.2, order rule 6: `unknown` with `orderRef`, and the attempt records that it sent no create.
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $this->answer( $late ) ) );
		$this->assertSame(
			array( 'unknown', '{"error":"unknown","orderRef":"100","notSent":true}' ),
			array( $this->records[ self::CHECKOUT ][1]['state'], $this->records[ self::CHECKOUT ][1]['result'] )
		);
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $this->answer( $late ) ) );
		$this->assertSame( array(), WC_Order::$stock_holds );
		$this->assertSame( array(), $this->create );
		$this->assertSame( 'payment-1', $this->answer( array( 'attempt' => 2 ) )['paymentId'] );
	}

	/**
	 * A refusal after the rebuild leaves the order on the refused attempt's lines, so an earlier attempt's
	 * late success still goes through the lines check instead of paying for lines the buyer did not buy.
	 *
	 * @dataProvider refusals_after_the_rebuild
	 */
	public function test_a_late_earlier_success_after_a_refusal_that_follows_the_rebuild_holds_the_order( array $next, string $answer ): void {
		new WC_Product( 44, array( 'price' => 11 ) );
		new WC_Product( 43, array( 'price' => $next['price'], 'stock' => 1 ) );
		$this->outcomes[] = new ApiException( 'timeout', 0 );
		$this->answer( array( 'expectedTotal' => 1100, 'lines' => array( array( 'id' => '44', 'quantity' => 1 ) ) ) );
		$this->now += 600;
		if ( 'out_of_stock' === $answer ) {
			$this->answer( array( 'agentCheckoutId' => 'ucs_other_buyer', 'expectedTotal' => 1100, 'lines' => array( array( 'id' => '43', 'quantity' => 1 ) ) ) );
		} else {
			WC_Order::$adjust_saved_total = 1.0;
		}
		$refused = $this->answer( array( 'attempt' => 2, 'expectedTotal' => $next['expectedTotal'], 'lines' => array( array( 'id' => '43', 'quantity' => 1 ) ) ) );
		WC_Order::$adjust_saved_total = null;
		$this->assertSame( $answer, $refused['error'] );

		$this->ipn( array( 'paymentId' => 'late-attempt-1', 'orderRef' => '100', 'amount' => 1100, 'currency' => 'EUR' ), 1, 'SUCCEEDED' );
		// Contract v1.2, "Earlier attempt success": other lines hold the order.
		$order = wc_get_order( 100 );
		$this->assertSame( array( 'on-hold', false ), array( $order->get_status(), $order->is_paid() ) );
	}

	public function refusals_after_the_rebuild(): array {
		return array(
			'another buyer reserved the stock' => array( array( 'price' => 11, 'expectedTotal' => 1100 ), 'out_of_stock' ),
			'the final save changed the total' => array( array( 'price' => 10, 'expectedTotal' => 1000 ), 'total_changed' ),
		);
	}

	public function test_a_blocked_attempt_never_closes_by_time_and_the_attempt_before_it_decides(): void {
		$open = $this->answer( array( 'bizumPhone' => '+34600000000', 'sessionId' => null ) );
		$this->payment_states[ $open['paymentId'] ] = array(
			'status'      => 'PENDING',
			'next_action' => new PaymentNextAction( array( 'type' => 'CHALLENGE' ) ),
		);
		$this->records[ self::CHECKOUT ][2] = array(
			'attempt' => 2,
			'state'   => 'blocked',
			'result'  => json_encode( array( 'error' => 'pending_processing', 'orderRef' => $open['orderRef'] ) ),
		) + $this->records[ self::CHECKOUT ][1];
		$this->now += 600;
		$next = array( 'attempt' => 3 );
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( $next ) ) );
		$this->payment_states[ $open['paymentId'] ] = array( 'status' => 'FAILED' );
		$this->assertSame( 'payment-2', $this->answer( $next )['paymentId'] );
	}

	public function test_an_open_bizum_push_prevents_repricing_until_the_payment_is_terminal(): void {
		$prior = $this->answer( array( 'bizumPhone' => '+34600000000', 'sessionId' => null ) );
		$this->assertSame( 'finished', $this->records[ self::CHECKOUT ][1]['state'] );
		$this->payment_states[ $prior['paymentId'] ] = array(
			'status'      => 'PENDING',
			'next_action' => new PaymentNextAction( array( 'type' => 'CHALLENGE' ) ),
		);
		new WC_Product( 43, array( 'price' => 6 ) );
		$retry = array( 'attempt' => 2, 'expectedTotal' => 1200, 'lines' => array( array( 'id' => '43', 'quantity' => 2 ) ) );
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( $retry ) ) );
		$order = wc_get_order( $prior['orderRef'] );
		$this->assertSame( 42, $order->get_items()[0]->get_product_id() );
		$this->assertCount( 1, $this->create );
		$this->payment_states[ $prior['paymentId'] ] = array( 'status' => 'FAILED' );
		$next = $this->answer( $retry );
		$this->assertSame( 1200, $next['amount'] );
		$this->assertSame( 43, $order->get_items()[0]->get_product_id() );
	}

	public function test_a_new_attempt_cannot_reopen_an_order_the_merchant_cancelled(): void {
		$prior = $this->answer();
		$order = wc_get_order( $prior['orderRef'] );
		$order->update_status( 'cancelled' );
		$this->payment_states[ $prior['paymentId'] ] = array( 'status' => 'FAILED' );
		// Contract v1.2, "Example answers": `order_cancelled`.
		$this->assertSame(
			'{"error":"create_failed","code":"order_cancelled","statusCode":"order_cancelled"}',
			json_encode( $this->answer( array( 'attempt' => 2 ) ) )
		);
		$this->assertSame( 'cancelled', $order->get_status() );
		$this->assertCount( 1, $this->create );

		$this->ipn( $prior, 1, 'FAILED' );
		$this->assertSame( 'cancelled', $order->get_status() );
		$this->ipn( $prior, 1, 'SUCCEEDED' );
		$this->assertSame( 'cancelled', $order->get_status() );
		$this->assertStringContainsString( $prior['paymentId'], $order->notes[0] );
	}

	public function test_a_cancelled_order_waits_for_an_open_earlier_payment(): void {
		$prior = $this->answer();
		wc_get_order( $prior['orderRef'] )->update_status( 'cancelled' );
		$this->payment_states[ $prior['paymentId'] ] = array(
			'status'      => 'PENDING',
			'next_action' => new PaymentNextAction( array( 'type' => 'CHALLENGE' ) ),
		);
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 2 ) ) ) );
	}

	public function test_a_cancelled_order_whose_earlier_payment_succeeded_answers_already_paid(): void {
		$prior = $this->answer();
		$order = wc_get_order( $prior['orderRef'] );
		$order->update_status( 'cancelled' );
		$this->ipn( $prior, 1, 'SUCCEEDED' );
		$this->assertSame( 'cancelled', $order->get_status() );
		$this->assertSame( '{"error":"already_paid","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 2 ) ) ) );
		$this->assertCount( 1, $this->create );
	}

	/** @dataProvider disabled_methods */
	public function test_a_gateway_the_merchant_turned_off_refuses_before_any_order_or_reservation( string $gateway, array $instrument ): void {
		WC_Order::$gateways[ $gateway ] = 'no';
		// Contract v1.2, "Example answers": `method_unavailable`.
		$this->assertSame(
			'{"error":"create_failed","code":"method_unavailable","statusCode":"method_unavailable"}',
			json_encode( $this->answer( $instrument ) )
		);
		$this->assertSame(
			'{"error":"create_failed","code":"method_unavailable","statusCode":"method_unavailable"}',
			json_encode( $this->answer( $instrument + array( 'submitBefore' => $this->now - 1 ) ) )
		);
		$this->assertSame( array(), WC_Order::$orders );
		$this->assertSame( array(), $this->records );
		$this->assertSame( array(), $this->create );
	}

	public function disabled_methods(): array {
		return array(
			'card with the card gateway off'   => array( 'monei', array() ),
			'bizum with the bizum gateway off' => array( 'monei_bizum', array( 'bizumPhone' => '+34600000000', 'sessionId' => null ) ),
		);
	}

	/** @dataProvider earlier_payments_before_local_refusals */
	public function test_an_open_or_succeeded_earlier_payment_answers_before_a_local_refusal( string $cause, string $status, string $answer ): void {
		$bizum = array( 'bizumPhone' => '+34600000000', 'sessionId' => null );
		$prior = $this->answer( $bizum );
		$this->payment_states[ $prior['paymentId'] ] = array(
			'status'      => $status,
			'next_action' => new PaymentNextAction( array( 'type' => 'CHALLENGE' ) ),
		);
		$next = array( 'attempt' => 2 ) + $bizum;
		if ( 'bizum gateway off' === $cause ) {
			WC_Order::$gateways['monei_bizum'] = 'no';
		} elseif ( 'store in JPY' === $cause ) {
			WC_Order::$store_currency = 'JPY';
			$next += array( 'currency' => 'JPY', 'expectedTotal' => 10 );
		} else {
			$next += array( 'submitBefore' => $this->now - 1 );
		}
		$this->assertSame( $answer, json_encode( $this->answer( $next ) ) );
		$this->assertCount( 1, $this->create );
	}

	/** Contract v1.2, order rule 7 and "Example answers": `pending_processing` and `already_paid` come first. */
	public function earlier_payments_before_local_refusals(): array {
		$rows = array();
		foreach ( array( 'bizum gateway off', 'store in JPY', 'past submitBefore' ) as $cause ) {
			$rows[ $cause . ', open Bizum push' ]   = array( $cause, 'PENDING', '{"error":"pending_processing","orderRef":"100"}' );
			$rows[ $cause . ', succeeded payment' ] = array( $cause, 'SUCCEEDED', '{"error":"already_paid","orderRef":"100"}' );
		}
		return $rows;
	}

	public function test_a_card_sale_goes_through_while_only_bizum_is_off(): void {
		WC_Order::$gateways['monei_bizum'] = 'no';
		$this->assertSame( 'payment-1', $this->answer()['paymentId'] );
	}

	public function test_a_paid_attempt_still_replays_while_its_gateway_is_off(): void {
		$paid = $this->answer();
		$this->ipn( $paid, 1, 'SUCCEEDED' );
		WC_Order::$gateways['monei'] = 'no';
		$replay = $this->answer();
		$this->assertSame( $paid['paymentId'], $replay['paymentId'] );
		$this->assertTrue( $replay['orderPaid'] );
	}

	public function test_a_provider_cancelled_payment_does_not_retire_the_agent_order(): void {
		$prior = $this->answer();
		$this->payment_states[ $prior['paymentId'] ] = array( 'status' => 'CANCELED' );
		$this->ipn( $prior, 1, 'CANCELED' );
		$this->assertSame( 'failed', wc_get_order( $prior['orderRef'] )->get_status() );
		$next = $this->answer( array( 'attempt' => 2 ) );
		$this->assertSame( $prior['orderRef'], $next['orderRef'] );
		$this->assertSame( 'payment-2', $next['paymentId'] );
	}

	public function test_two_checkouts_cannot_charge_the_last_unit_and_expiry_releases_it(): void {
		new WC_Product( 42, array( 'stock' => 1 ) );
		$first = $this->answer();
		$other = array( 'agentCheckoutId' => 'ucs_last_unit_other' );
		$this->assertSame( 'out_of_stock', $this->answer( $other )['error'] );
		$this->assertCount( 1, $this->create );
		$this->ipn( $first, 1, 'EXPIRED' );
		$this->assertArrayHasKey( 'paymentId', $this->answer( $other ) );
	}

	public function test_a_definitive_create_failure_releases_the_unit_for_another_checkout(): void {
		new WC_Product( 42, array( 'stock' => 1 ) );
		$this->outcomes[] = new ApiException( 'Bad Request', 400, array(), self::MONEI_400_BODY );
		$this->assertSame( 'create_failed', $this->answer()['error'] );
		$this->assertArrayHasKey( 'paymentId', $this->answer( array( 'agentCheckoutId' => 'ucs_after_decline' ) ) );
	}

	public function test_replacing_unconfirmed_order_lines_releases_the_removed_products(): void {
		new WC_Product( 42, array( 'stock' => 1 ) );
		new WC_Product( 43, array( 'stock' => 1 ) );
		$first = $this->answer();
		$other = array( 'agentCheckoutId' => 'ucs_other_buyer' );
		$this->assertSame( 'out_of_stock', $this->answer( $other )['error'] );

		$next = $this->answer( array( 'attempt' => 2, 'lines' => array( array( 'id' => '43', 'quantity' => 1 ) ) ) );
		$this->assertSame( $first['orderRef'], $next['orderRef'] );
		$this->assertArrayHasKey( 'paymentId', $this->answer( $other ) );
		$this->assertSame(
			'out_of_stock',
			$this->answer( array( 'agentCheckoutId' => 'ucs_other_replacement_buyer', 'lines' => array( array( 'id' => '43', 'quantity' => 1 ) ) ) )['error']
		);
	}

	public function test_a_lower_numbered_attempt_cannot_start_after_a_newer_reservation(): void {
		$payment = $this->answer( array( 'attempt' => 2 ) );
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer() ) );
		$this->assertCount( 1, $this->create );
	}

	public function test_mode_switch_cannot_hide_a_paid_reservation_or_admit_a_new_payment_in_the_old_mode(): void {
		$payment = $this->answer();
		$this->options->set( 'monei_apikey_mode', 'live' );
		$this->ipn( $payment, 1, 'SUCCEEDED' );
		$replay = $this->answer();
		$this->assertSame( $payment['paymentId'], $replay['paymentId'] );
		$this->assertTrue( $replay['orderPaid'] );
		$this->assertSame( $payment['orderUrl'], $replay['orderUrl'] );
		$this->assertSame( 'mode', $this->answer( array( 'attempt' => 2 ) )['error'] );
		$this->assertCount( 1, $this->create );
	}

	public function test_an_earlier_attempts_success_for_the_same_lines_pays_the_order_and_its_replay_completes(): void {
		$prior = $this->answer();
		$this->answer( array( 'attempt' => 2 ) );
		$this->ipn( $prior, 1, 'SUCCEEDED' );
		$order = wc_get_order( $prior['orderRef'] );
		$this->assertSame( 'processing', $order->get_status() );
		// Contract v1.2, "Example answers": a success after the callback paid the order.
		$this->assertSame(
			'{"paymentId":"payment-1","amount":1000,"currency":"EUR","orderRef":"100","orderPaid":true,"orderUrl":' . json_encode( $prior['orderUrl'] ) . '}',
			json_encode( $this->answer() )
		);
	}

	public function test_an_earlier_attempts_authorization_holds_the_order_for_review(): void {
		$prior = $this->answer();
		$this->answer( array( 'attempt' => 2 ) );
		$this->ipn( $prior, 1, 'AUTHORIZED' );
		$order = wc_get_order( $prior['orderRef'] );
		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertSame( 'yes', $order->get_meta( AgentOrder::REVIEW_META, true ) );
		$this->assertSame( '', $order->get_meta( '_payment_order_number_monei', true ) );
		$this->assertStringContainsString( $prior['paymentId'], $order->notes[0] );
	}

	/** Contract v1.2, "Earlier attempt success": the cancelled-order check comes before the hold of an earlier AUTHORIZED. */
	public function test_an_earlier_authorization_only_adds_a_note_to_a_cancelled_order(): void {
		$prior = $this->answer();
		$this->answer( array( 'attempt' => 2 ) );
		$order = wc_get_order( $prior['orderRef'] );
		$order->update_status( 'cancelled' );
		$this->ipn( $prior, 1, 'AUTHORIZED' );
		$this->assertSame(
			array( 'cancelled', '', array( 'MONEI payment payment-1 succeeded or was authorized after this order was cancelled. Review the payment and refund if needed.' ) ),
			array( $order->get_status(), $order->get_meta( AgentOrder::REVIEW_META, true ), $order->notes )
		);
	}

	public function test_a_payment_that_differs_from_its_attempt_is_never_written_to_the_attempt(): void {
		$this->outcomes[] = new ApiException( 'timeout', 0 );
		$unknown = $this->answer();
		$this->ipn( array( 'paymentId' => 'other-amount', 'amount' => 999, 'currency' => 'EUR' ) + $unknown, 1, 'SUCCEEDED' );
		$this->assertSame(
			array( 'unknown', '{"error":"unknown","orderRef":"100"}' ),
			array( $this->records[ self::CHECKOUT ][1]['state'], $this->records[ self::CHECKOUT ][1]['result'] )
		);
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $this->answer() ) );
	}

	public function test_an_earlier_success_is_checked_against_the_lines_of_the_live_order(): void {
		$prior = $this->answer();
		$this->answer( array( 'attempt' => 2 ) );
		$order = wc_get_order( $prior['orderRef'] );
		// A merchant edit at the same price: the stored fingerprints of both attempts still match each other.
		new WC_Product( 43 );
		$order->get_items()[0]->set_product( wc_get_product( 43 ) );
		$this->ipn( $prior, 1, 'SUCCEEDED' );
		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertFalse( $order->is_paid() );
	}

	/** @dataProvider ordinary_successes */
	public function test_an_ordinary_payment_of_another_amount_holds_the_order_before_capture_or_payment( string $status ): void {
		$order = new WC_Order();
		$order->set_total( 10.0 );
		$order->save();
		$this->deliver(
			array(
				'id'       => 'ordinary-payment',
				'orderId'  => (string) $order->get_id(),
				'amount'   => 500,
				'currency' => 'EUR',
				'status'   => $status,
			)
		);
		$this->assertSame( array( 'on-hold', '' ), array( $order->get_status(), $order->get_meta( '_payment_not_captured_monei', true ) ) );
	}

	public function ordinary_successes(): array {
		return array(
			'authorized' => array( 'AUTHORIZED' ),
			'succeeded'  => array( 'SUCCEEDED' ),
			'paid out'   => array( 'PAID_OUT' ),
		);
	}

	/**
	 * Bug: PAID_OUT follows SUCCEEDED on every payment. A payout adds a second "Payment Completed" note to a paid
	 * order, or moves an order the merchant cancelled after payment back to processing.
	 *
	 * @dataProvider orders_after_payment
	 */
	public function test_a_payout_changes_no_paid_or_settled_ordinary_order( bool $succeeded_callback, string $status, int $notes ): void {
		$order = new WC_Order();
		$order->set_total( 10.0 );
		$order->save();
		$payment = array(
			'id'       => 'ordinary-payment',
			'orderId'  => (string) $order->get_id(),
			'amount'   => 1000,
			'currency' => 'EUR',
		);
		if ( $succeeded_callback ) {
			$this->deliver( array( 'status' => 'SUCCEEDED' ) + $payment );
		}
		$order->update_status( $status );
		$this->deliver( array( 'status' => 'PAID_OUT' ) + $payment );
		$this->assertSame( array( $status, $notes ), array( $order->get_status(), count( $order->notes ) ) );
	}

	/**
	 * Bug: a callback of another payment replaced the meta of an order that was paid and then cancelled, so the
	 * payout of the paying payment reads as a lost success and pays the order again.
	 */
	public function test_a_payout_never_pays_again_an_order_that_was_paid_before(): void {
		$order = new WC_Order();
		$order->set_total( 10.0 );
		$order->save();
		$payment = array(
			'id'       => 'ordinary-payment',
			'orderId'  => (string) $order->get_id(),
			'amount'   => 1000,
			'currency' => 'EUR',
		);
		$this->deliver( array( 'status' => 'SUCCEEDED' ) + $payment );
		$order->update_status( 'cancelled' );
		$this->deliver(
			array(
				'id'     => 'other-payment',
				'status' => 'FAILED',
			) + $payment
		);
		$this->assertSame( array( 'failed', 2 ), array( $order->get_status(), count( $order->notes ) ) );
		$this->deliver( array( 'status' => 'PAID_OUT' ) + $payment );
		$this->assertSame( array( 'failed', 2 ), array( $order->get_status(), count( $order->notes ) ) );
	}

	public function orders_after_payment(): array {
		return array(
			'paid'                    => array( true, 'processing', 1 ),
			'cancelled after payment' => array( true, 'cancelled', 1 ),
			'paid by hand'            => array( false, 'processing', 0 ),
		);
	}

	public function test_an_earlier_attempt_with_no_stored_lines_holds_the_order(): void {
		$prior = $this->answer();
		$this->answer( array( 'attempt' => 2 ) );
		$order = wc_get_order( $prior['orderRef'] );
		// Both attempts as 7.6.0 rebuilt them: no lines stored.
		$order->update_meta_data( '_monei_agent_lines_1', '' );
		$order->update_meta_data( '_monei_agent_lines_2', '' );
		$this->ipn( $prior, 1, 'SUCCEEDED' );
		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertFalse( $order->is_paid() );
	}

	public function test_a_late_failure_of_an_earlier_attempt_leaves_the_current_attempts_order_and_stock(): void {
		$prior = $this->answer();
		$this->answer( array( 'attempt' => 2 ) );
		$order = wc_get_order( $prior['orderRef'] );
		$this->ipn( $prior, 1, 'FAILED' );
		$this->assertSame( 'pending', $order->get_status() );
		$this->assertSame( array( 42 => 1 ), WC_Order::$stock_holds[ $order->get_id() ] );
		$this->assertSame( '', $order->get_meta( '_payment_order_number_monei', true ) );
	}

	/** @dataProvider earlier_attempt_mismatches */
	public function test_an_earlier_attempts_success_for_other_lines_holds_the_order_and_its_replay_stays_unpaid( string $first_shipping, array $next ): void {
		new WC_Product( 42, array( 'shipping' => true ) );
		new WC_Product( 43, array( 'shipping' => true ) );
		$rates = array(
			new WC_Shipping_Rate( 'flat_rate:1' ),
			new WC_Shipping_Rate( 'flat_rate:2', 'Standard delivery', 5.00, array( 1 => 1.05 ), 'flat_rate', 2 ),
			new WC_Shipping_Rate( 'table_rate:3:1', 'Standard', 5.00, array( 1 => 1.05 ), 'table_rate', 3 ),
			new WC_Shipping_Rate( 'table_rate:3:2', 'Express', 5.00, array( 1 => 1.05 ), 'table_rate', 3 ),
		);
		foreach ( $rates as $rate ) {
			WC_Order::$shipping_rates[ $rate->get_id() ] = $rate;
		}
		$delivery = array( 'shippingAddress' => array( 'address_country' => 'ES' ), 'expectedTotal' => 1605 );
		$prior    = $this->answer( array( 'selectedShipping' => $first_shipping ) + $delivery );
		$this->answer( $next + array( 'attempt' => 2, 'selectedShipping' => $first_shipping ) + $delivery );
		$this->ipn( $prior, 1, 'SUCCEEDED' );
		$order = wc_get_order( $prior['orderRef'] );
		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertStringContainsString( $prior['paymentId'], $order->notes[0] );
		$replay = $this->answer( array( 'selectedShipping' => $first_shipping ) + $delivery );
		$this->assertSame( $prior['paymentId'], $replay['paymentId'] );
		$this->assertFalse( $replay['orderPaid'] );
	}

	/** Every row but the first keeps attempt 1's total, so only the lines check can hold it. */
	public function earlier_attempt_mismatches(): array {
		return array(
			'a different amount'                    => array( 'flat_rate:1', array( 'lines' => array( array( 'id' => '42', 'quantity' => 2 ) ), 'expectedTotal' => 2605 ) ),
			'other lines at the same total'         => array( 'flat_rate:1', array( 'lines' => array( array( 'id' => '43', 'quantity' => 1 ) ) ) ),
			'another flat rate at the same cost'    => array( 'flat_rate:1', array( 'selectedShipping' => 'flat_rate:2' ) ),
			'one method instance, another label'    => array( 'table_rate:3:1', array( 'selectedShipping' => 'table_rate:3:2' ) ),
		);
	}

	/** @dataProvider orders_closed_to_payment */
	public function test_an_earlier_attempts_success_on_a_cancelled_or_held_order_adds_a_note_and_does_not_pay( string $status ): void {
		$prior = $this->answer();
		$this->answer( array( 'attempt' => 2 ) );
		$order = wc_get_order( $prior['orderRef'] );
		if ( 'on-hold' === $status ) {
			$order->update_meta_data( AgentOrder::REVIEW_META, 'yes' );
		}
		$order->update_status( $status );
		$this->ipn( $prior, 1, 'SUCCEEDED' );
		$this->assertSame( $status, $order->get_status() );
		$this->assertSame( '', $order->get_meta( '_payment_order_number_monei', true ) );
		$this->assertCount( 1, $order->notes );
		$this->assertStringContainsString( $prior['paymentId'], $order->notes[0] );
	}

	public function orders_closed_to_payment(): array {
		return array(
			'cancelled by the merchant' => array( 'cancelled' ),
			'held for review'           => array( 'on-hold' ),
		);
	}

	public function test_a_replay_answers_unpaid_when_the_order_records_another_succeeded_payment(): void {
		$prior   = $this->answer();
		$current = $this->answer( array( 'attempt' => 2 ) );
		$this->ipn( $prior, 1, 'SUCCEEDED' );
		$replay = $this->answer( array( 'attempt' => 2 ) );
		$this->assertSame( $current['paymentId'], $replay['paymentId'] );
		$this->assertFalse( $replay['orderPaid'] );
	}

	public function test_a_replay_stays_unpaid_after_the_winning_payment_is_paid_out(): void {
		$prior   = $this->answer();
		$this->ipn( $prior, 1, 'FAILED' );
		$current = $this->answer( array( 'attempt' => 2 ) );
		$this->ipn( $current, 2, 'SUCCEEDED' );
		$this->ipn( $current, 2, 'PAID_OUT' );
		$this->assertSame( 'PAID_OUT', wc_get_order( $current['orderRef'] )->get_meta( '_payment_order_status_monei', true ) );
		$this->assertFalse( $this->answer()['orderPaid'] );
		$this->assertTrue( $this->answer( array( 'attempt' => 2 ) )['orderPaid'] );
	}

	/** Contract v1.2.1: PAID_OUT counts as SUCCEEDED, and is the only success callback when that one was lost. */
	public function test_a_payout_pays_an_agent_order_whose_success_callback_was_lost(): void {
		$payment = $this->answer();
		$this->ipn( $payment, 1, 'PAID_OUT' );
		$order = wc_get_order( $payment['orderRef'] );
		$this->assertSame( array( 'processing', 'payment-1' ), array( $order->get_status(), $order->get_transaction_id() ) );
		$this->assertTrue( $this->answer()['orderPaid'] );
	}

	public function test_a_payout_that_differs_from_its_attempt_holds_the_agent_order(): void {
		$payment = $this->answer();
		$this->ipn( array( 'amount' => 999 ) + $payment, 1, 'PAID_OUT' );
		$order = wc_get_order( $payment['orderRef'] );
		$this->assertSame( array( 'on-hold', 'yes' ), array( $order->get_status(), $order->get_meta( AgentOrder::REVIEW_META, true ) ) );
		$this->assertFalse( $order->is_paid() );
	}

	public function test_a_replay_answers_paid_when_the_merchant_paid_the_order_by_hand(): void {
		$prior = $this->answer();
		$this->ipn( $prior, 1, 'FAILED' );
		$current = $this->answer( array( 'attempt' => 2 ) );
		$order   = wc_get_order( $prior['orderRef'] );
		$this->assertSame( $prior['paymentId'], $order->get_meta( '_payment_order_number_monei', true ) );
		$order->payment_complete();
		$replay = $this->answer( array( 'attempt' => 2 ) );
		$this->assertSame( $current['paymentId'], $replay['paymentId'] );
		$this->assertTrue( $replay['orderPaid'] );
	}

	/** @dataProvider attempt_mismatches */
	public function test_a_payment_that_differs_from_its_attempt_holds_the_order_with_a_note( array $mismatch ): void {
		$payment = $this->answer();
		$order   = wc_get_order( $payment['orderRef'] );
		$this->ipn( $mismatch + $payment, 1, 'FAILED' );
		$this->assertSame( 'pending', $order->get_status() );
		$this->ipn( $mismatch + $payment, 1, 'SUCCEEDED' );
		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertFalse( $order->is_paid() );
		$this->assertSame( 'yes', $order->get_meta( AgentOrder::REVIEW_META, true ) );
		$this->assertStringContainsString( $payment['paymentId'], $order->notes[0] );
		$this->assertSame( '', $order->get_meta( '_payment_order_number_monei', true ) );
	}

	public function attempt_mismatches(): array {
		return array(
			'amount'   => array( array( 'amount' => 999 ) ),
			'currency' => array( array( 'currency' => 'USD' ) ),
		);
	}

	public function test_a_review_hold_survives_rebuild_requests_and_later_current_payment_success(): void {
		$prior = $this->answer();
		new WC_Product( 43 );
		$current = $this->answer( array( 'attempt' => 2, 'lines' => array( array( 'id' => '43', 'quantity' => 1 ) ) ) );
		$this->payment_states[ $current['paymentId'] ] = array( 'status' => 'FAILED' );
		$this->ipn( $prior, 1, 'SUCCEEDED' );
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( array( 'attempt' => 3 ) ) ) );
		$this->assertCount( 2, $this->create );
		$order = wc_get_order( $prior['orderRef'] );
		$this->assertSame( 'on-hold', $order->get_status() );
		$this->ipn( $current, 2, 'SUCCEEDED' );
		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertFalse( $order->is_paid() );
		$this->assertStringContainsString( $current['paymentId'], $order->notes[1] );
	}

	/** @dataProvider merchant_edits */
	public function test_editing_an_unpaid_agent_orders_total_or_currency_blocks_fulfillment( float $total, string $currency ): void {
		$payment = $this->answer();
		$order = wc_get_order( $payment['orderRef'] );
		$order->set_total( $total );
		$order->set_currency( $currency );
		$this->ipn( $payment, 1, 'SUCCEEDED' );
		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertStringContainsString( $payment['paymentId'], $order->notes[0] );
	}

	public function merchant_edits(): array {
		return array( array( 10.01, 'EUR' ), array( 10.0, 'USD' ) );
	}

	public function test_a_second_successful_payment_is_flagged_for_refund_without_replacing_the_paid_reference(): void {
		$prior   = $this->answer();
		$current = $this->answer( array( 'attempt' => 2 ) );
		$this->ipn( $current, 2, 'SUCCEEDED' );
		$this->ipn( $current, 2, 'SUCCEEDED' );
		$this->ipn( $prior, 1, 'SUCCEEDED' );
		$order = wc_get_order( $current['orderRef'] );
		$this->assertSame( 'processing', $order->get_status() );
		$this->assertSame( $current['paymentId'], $order->get_meta( '_payment_order_number_monei', true ) );
		$this->assertCount( 2, $order->notes );
		$this->assertStringContainsString( $prior['paymentId'], $order->notes[1] );
		$this->assertStringContainsString( 'refund', $order->notes[1] );
	}

	public function test_a_payout_of_another_payment_on_a_paid_order_is_flagged_for_refund(): void {
		$prior   = $this->answer();
		$current = $this->answer( array( 'attempt' => 2 ) );
		$this->ipn( $current, 2, 'SUCCEEDED' );
		$this->ipn( $prior, 1, 'PAID_OUT' );
		$order = wc_get_order( $current['orderRef'] );
		$this->assertSame(
			array( 'processing', 'payment-2', 'An additional MONEI payment (payment-1) succeeded on this paid order. Review for a possible duplicate charge and refund.' ),
			array( $order->get_status(), $order->get_meta( '_payment_order_number_monei', true ), $order->notes[1] ?? null )
		);
	}

	public function test_a_numeric_string_attempt_in_signed_payment_metadata_still_pays_the_order(): void {
		$payment = $this->answer();
		$this->ipn( $payment, '1', 'SUCCEEDED' );
		$this->assertTrue( wc_get_order( $payment['orderRef'] )->is_paid() );
	}

	/** @dataProvider ambiguous_creates */
	public function test_an_ambiguous_create_cannot_send_a_second_push_on_replay( int $status, ?string $body ): void {
		$this->outcomes[] = new ApiException( 'ambiguous', $status, array(), $body );
		$unknown = $this->answer();
		// Contract v1.2, "Example answers": `unknown`.
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $unknown ) );
		$this->assertSame( $unknown, $this->answer() );
		$this->assertCount( 1, $this->create );
	}

	public function ambiguous_creates(): array {
		return array(
			'timeout' => array( 0, null ),
			'request timeout' => array( 408, '' ),
			'server failure' => array( 503, '{"message":"Service unavailable"}' ),
		);
	}

	/** @dataProvider final_refusals */
	public function test_every_other_4xx_is_a_final_refusal_with_string_codes( int $status, string $body, string $answer ): void {
		$this->outcomes[] = new ApiException( 'refused', $status, array(), $body );
		$this->assertSame( $answer, json_encode( $this->answer() ) );
		$this->assertSame( 'payment-2', $this->answer( array( 'attempt' => 2 ) )['paymentId'] );
	}

	public function final_refusals(): array {
		return array(
			'empty body'          => array( 422, '', '{"error":"create_failed","code":"422","statusCode":"422"}' ),
			'throttled'           => array( 429, '{"message":"Too many requests"}', '{"error":"create_failed","code":"429","statusCode":"429"}' ),
			'status is an int'    => array( 400, '{"status":400,"message":"Bad request"}', '{"error":"create_failed","code":"400","statusCode":"400"}' ),
			'status is empty'     => array( 400, '{"status":"","message":"x"}', '{"error":"create_failed","code":"400","statusCode":"400"}' ),
		);
	}

	public function test_a_monei_400_answers_the_contract_create_failed_and_closes_the_attempt(): void {
		$this->outcomes[] = new ApiException( 'Bad Request', 400, array(), self::MONEI_400_BODY );
		// Contract v1.2, "Example answers": `create_failed` for that body.
		$error = '{"error":"create_failed","code":"BadRequestError","statusCode":"400"}';
		$this->assertSame( $error, json_encode( $this->answer() ) );
		$this->assertSame( $error, json_encode( $this->answer() ) );
		$this->assertCount( 1, $this->create );
		$this->assertSame( 'payment-2', $this->answer( array( 'attempt' => 2 ) )['paymentId'] );
	}

	public function test_a_signed_success_recovers_the_payment_id_after_the_create_response_was_lost(): void {
		$this->outcomes[] = new ApiException( 'timeout', 0 );
		$unknown = $this->answer();
		$this->ipn(
			array(
				'paymentId' => 'recovered-from-callback',
				'orderRef'  => $unknown['orderRef'],
				'amount'    => 1000,
				'currency'  => 'EUR',
			),
			1,
			'SUCCEEDED'
		);
		$paid = $this->answer();
		$this->assertSame( 'recovered-from-callback', $paid['paymentId'] );
		$this->assertTrue( $paid['orderPaid'] );
		$this->assertSame( $unknown['orderRef'], $paid['orderRef'] );
		$this->assertCount( 1, $this->create );
	}

	public function test_deadline_prevents_new_create_but_cannot_hide_a_stored_payment(): void {
		$original = $this->answer( array( 'submitBefore' => $this->now + 1 ) );
		$this->now += 2;
		$this->assertSame( $original, $this->answer( array( 'submitBefore' => $this->now - 1 ) ) );
		$late = array( 'attempt' => 2, 'submitBefore' => $this->now - 1 );
		// Order rule 7: an open earlier payment answers before the deadline.
		$this->payment_states[ $original['paymentId'] ] = array(
			'status'      => 'PENDING',
			'next_action' => new PaymentNextAction( array( 'type' => 'CHALLENGE' ) ),
		);
		$this->assertSame( '{"error":"pending_processing","orderRef":"100"}', json_encode( $this->answer( $late ) ) );
		$this->payment_states[ $original['paymentId'] ] = array( 'status' => 'FAILED' );
		$this->assertSame( '{"error":"unknown","orderRef":"100"}', json_encode( $this->answer( $late ) ) );
		$this->assertSame( 'unknown', $this->answer( array( 'agentCheckoutId' => 'ucs_first_expired', 'submitBefore' => $this->now - 1 ) )['error'] );
		$this->assertCount( 1, $this->create );
	}

	public function test_plain_permalink_query_dispatches_all_pinned_routes_and_feed_ids_are_quotable(): void {
		$this->routes->init();
		foreach ( array( 'quote', 'order', 'feed' ) as $suffix ) {
			parse_str( parse_url( home_url( '/?wc-api=monei_agent_' . $suffix ), PHP_URL_QUERY ), $query );
			$this->assertIsCallable( $GLOBALS['agent_fixture_hooks'][ 'woocommerce_api_' . $query['wc-api'] ] );
		}
		$this->assertIsCallable( $GLOBALS['agent_fixture_hooks'][ AgentRegistration::RETRY_HOOK ] );
		$this->assertIsCallable( $GLOBALS['agent_fixture_hooks']['admin_init'] );

		new WC_Product( 44, array( 'visible' => false ) );
		new WC_Product( 45, array( 'status' => 'draft' ) );
		new WC_Product( 46, array( 'status' => 'private' ) );
		new WC_Product( 47, array( 'price' => null ) );
		new WC_Product( 50, array( 'password' => 'store-preview' ) );
		new WC_Product( 48, array( 'type' => 'variable', 'children' => array( 49 ) ) );
		new WC_Product( 49, array( 'type' => 'variation', 'parent' => 48, 'price' => 12 ) );
		// On sale: regular 3.00, charged 2.00.
		new WC_Product( 51, array( 'regular_price' => 3, 'price' => 2 ) );

		$rows = iterator_to_array( $this->feed->rows(), false );
		$this->assertSame( array( '42', '49', '51' ), array_column( $rows, 'item_id' ) );
		$this->assertSame( '48', $rows[1]['group_id'] );
		$this->assertSame( array( '3.00 EUR', '2.00 EUR' ), array( $rows[2]['price'], $rows[2]['sale_price'] ) );
		$this->assertSame( array( 'Size' => 'Medium' ), (array) $rows[1]['variant_dict'] );
		foreach ( $rows as $row ) {
			$quote = $this->send(
				array( 'type' => 'agent.quote', 'lines' => array( array( 'id' => $row['item_id'], 'quantity' => 1 ) ) ) + $this->request(),
				'agent.quote'
			);
			$this->assertSame( 200, $quote['status'] );
			$this->assertSame( array(), $quote['body']['messages'] );
			$this->assertSame( $row['item_id'], $quote['body']['lines'][0]['id'] );
			$this->assertSame( (int) round( (float) ( $row['sale_price'] ?? $row['price'] ) * 100 ), $quote['body']['totals']['total'] );
		}
	}

	public function test_feed_regular_and_sale_prices_use_the_taxed_display_basis_the_quote_charges(): void {
		new WC_Product( 42, array( 'regular_price' => 3, 'price' => 2, 'tax_rate' => 0.21 ) );
		WC_Order::$display_prices_with_tax = true;
		$row = iterator_to_array( $this->feed->rows(), false )[0];
		$this->assertSame( array( '3.63 EUR', '2.42 EUR' ), array( $row['price'], $row['sale_price'] ) );
		$quote = $this->send(
			array( 'type' => 'agent.quote', 'lines' => array( array( 'id' => '42', 'quantity' => 1 ) ) ) + $this->request(),
			'agent.quote'
		);
		$this->assertSame( 242, $quote['body']['totals']['total'] );
	}

	public function test_feed_never_sends_a_zero_price_or_a_sale_price_that_is_not_lower(): void {
		new WC_Product( 42, array( 'regular_price' => '', 'price' => 2 ) );
		new WC_Product( 43, array( 'regular_price' => 2.004, 'price' => 2.001 ) );
		// The charged price, not the regular one, decides that a row is free.
		new WC_Product( 44, array( 'regular_price' => 3, 'price' => 0 ) );
		// A pricing plugin can raise the charged price above the regular one.
		new WC_Product( 45, array( 'regular_price' => 2, 'price' => 3 ) );
		$rows = iterator_to_array( $this->feed->rows(), false );
		$this->assertSame( array( '42', '43', '45' ), array_column( $rows, 'item_id' ) );
		$this->assertSame( array( '2.00 EUR', '2.00 EUR', '3.00 EUR' ), array_column( $rows, 'price' ) );
		$this->assertSame( array(), array_column( $rows, 'sale_price' ) );
	}

	public function test_feed_prices_are_the_minor_units_the_quote_charges(): void {
		// The quote rounds both to 1.01 first. On PHP 8.4+, cents of the raw float give 101 and 100, a sale the shop never charges.
		new WC_Product( 42, array( 'regular_price' => 1.0051, 'price' => 1.005 ) );
		$row   = iterator_to_array( $this->feed->rows(), false )[0];
		$quote = $this->send(
			array( 'type' => 'agent.quote', 'lines' => array( array( 'id' => '42', 'quantity' => 1 ) ) ) + $this->request(),
			'agent.quote'
		);
		$charged = sprintf( '%.2f EUR', $quote['body']['totals']['total'] / 100 );
		$this->assertSame( '1.01 EUR', $charged );
		$this->assertSame( '1.01 EUR', $row['price'] );
		$this->assertArrayNotHasKey( 'sale_price', $row );
	}

	public function test_feed_rows_carry_the_seller_page_and_the_published_privacy_and_terms_urls(): void {
		$GLOBALS['agent_fixture_pages'] = array( 'privacy' => array( 3, 'publish' ), 'terms' => array( 7, 'publish' ) );
		new WC_Product( 43 );
		$rows = iterator_to_array( $this->feed->rows(), false );
		$this->assertCount( 2, $rows );
		foreach ( $rows as $row ) {
			$this->assertSame(
				array(
					'https://store.example/shop/',
					'https://store.example/shop/?page_id=3',
					'https://store.example/shop/?page_id=7',
				),
				array( $row['seller_url'], $row['seller_privacy_policy'], $row['seller_tos'] )
			);
		}
	}

	public function test_feed_sends_terms_without_an_unpublished_privacy_page(): void {
		$GLOBALS['agent_fixture_pages'] = array( 'privacy' => array( 3, 'draft' ), 'terms' => array( 7, 'publish' ) );
		$row = iterator_to_array( $this->feed->rows(), false )[0];
		$this->assertSame( 'https://store.example/shop/?page_id=7', $row['seller_tos'] );
		$this->assertArrayNotHasKey( 'seller_privacy_policy', $row );
	}

	public function test_feed_never_sends_a_draft_terms_page_or_the_home_url_as_terms(): void {
		$GLOBALS['agent_fixture_pages'] = array( 'terms' => array( 7, 'draft' ) );
		$row = iterator_to_array( $this->feed->rows(), false )[0];
		$this->assertArrayNotHasKey( 'seller_tos', $row );
	}

	public function test_quote_uses_woo_rounded_line_nets_when_the_display_unit_does_not_multiply_to_the_total(): void {
		$taxable = array( 'price' => 10 / 1.21, 'tax_rate' => 0.21 );
		new WC_Product( 42, $taxable );
		new WC_Product( 43, $taxable );
		$lines = array(
			array( 'id' => '42', 'quantity' => 3 ),
			array( 'id' => '43', 'quantity' => 3 ),
		);
		$quote = $this->send( array( 'type' => 'agent.quote', 'lines' => $lines ) + $this->request(), 'agent.quote' );
		$this->assertSame( 200, $quote['status'] );
		$this->assertCount( 2, $quote['body']['lines'] );
		foreach ( $quote['body']['lines'] as $line ) {
			$this->assertSame( 2478, $line['unitAmount'] * $line['quantity'] );
			$this->assertSame( 2479, $line['amountTotal'] - $line['amountTax'] );
			$this->assertSame( 521, $line['amountTax'] );
			$this->assertSame( 3000, $line['amountTotal'] );
		}
		$this->assertSame(
			array( 'subtotal' => 4958, 'tax' => 1042, 'shipping' => 0, 'total' => 6000 ),
			$quote['body']['totals']
		);
		$this->assertSame( 6000, $this->answer( array( 'lines' => $lines, 'expectedTotal' => 6000 ) )['amount'] );
	}

	public function test_selected_shipping_tax_is_in_tax_and_the_shipping_option_stays_net(): void {
		new WC_Product( 42, array( 'price' => 10, 'tax_rate' => 0.21, 'shipping' => true, 'name' => 'Organic cotton T-shirt' ) );
		foreach ( array( new WC_Shipping_Rate( 'flat_rate:1', 'Flat rate' ), new WC_Shipping_Rate( 'local_pickup:2', 'Local pickup', 0.0, array(), 'local_pickup', 2 ) ) as $rate ) {
			WC_Order::$shipping_rates[ $rate->get_id() ] = $rate;
		}
		$delivery = array(
			'shippingAddress' => array( 'address_country' => 'ES' ),
			'lines'           => array( array( 'id' => '42', 'quantity' => 2 ) ),
		);
		$request = array( 'type' => 'agent.quote' ) + $delivery + $this->request();
		$before = $this->send( $request, 'agent.quote' );
		$this->assertSame( 200, $before['status'] );
		$this->assertSame(
			array( 'subtotal' => 2000, 'tax' => 420, 'shipping' => 0, 'total' => 2420 ),
			$before['body']['totals']
		);

		$selection = array( 'selectedShipping' => 'flat_rate:1' );
		$quote = $this->send( $selection + $request, 'agent.quote' );
		$this->assertSame( 200, $quote['status'] );
		// Contract v1.2, "Example answers": the quote.
		$this->assertSame(
			'{"lines":[{"id":"42","title":"Organic cotton T-shirt","quantity":2,"unitAmount":1000,"amountTax":420,"amountTotal":2420}],"shippingOptions":[{"id":"flat_rate:1","title":"Flat rate","amount":500},{"id":"local_pickup:2","title":"Local pickup","amount":0}],"totals":{"subtotal":2000,"tax":525,"shipping":500,"total":3025},"currency":"EUR","messages":[]}',
			json_encode( $quote['body'] )
		);
		$this->assertSame( 3025, $this->answer( array( 'expectedTotal' => 3025 ) + $selection + $delivery )['amount'] );
	}

	public function test_disabling_the_toggle_or_switching_to_an_unregistered_mode_hides_a_cached_feed(): void {
		$feed = $this->routes->feed_body();
		$this->assertStringContainsString( '"item_id":"42"', $feed );
		$this->assertSame( 60, $GLOBALS['agent_fixture_transients']['monei_agent_feed']['ttl'] );
		new WC_Product( 43 );
		$this->assertSame( $feed, $this->routes->feed_body() );
		$this->options->set( AgentRegistration::ENABLED_OPTION, 'no' );
		$this->assertNull( $this->routes->feed_body() );
		$this->options->set( AgentRegistration::ENABLED_OPTION, 'yes' );
		$this->options->delete( 'monei_agent_registration_live' );
		$this->options->set( 'monei_apikey_mode', 'live' );
		$this->assertNull( $this->routes->feed_body() );
	}

	/** @dataProvider feed_paths */
	public function test_only_the_two_feed_paths_under_the_home_path_serve_the_feed( string $request_uri, string $home_url, bool $serves ): void {
		$GLOBALS['agent_fixture_home'] = $home_url;
		$this->assertSame( $serves, $this->serves_feed( $request_uri ) );
	}

	/** Whether `parse_request` serves the feed for the request URI. The real feed() sends and exits. */
	private function serves_feed( string $request_uri ): bool {
		$_SERVER['REQUEST_URI'] = $request_uri;
		$routes = new class( ...$this->route_parts ) extends AgentRoutes {
			public bool $served = false;

			public function feed(): void {
				$this->served = true;
			}
		};
		$routes->feed_on_path();
		return $routes->served;
	}

	public function test_the_feed_path_is_matched_before_wordpress_routes_the_request(): void {
		$this->routes->init();
		$this->assertSame( array( $this->routes, 'feed_on_path' ), $GLOBALS['agent_fixture_hooks']['parse_request'] );
		// Contract v1.2, "Product feed": `parse_request` or earlier, before any other callback routes the request.
		$this->assertSame( 0, $GLOBALS['agent_fixture_hook_priorities']['parse_request'] );
	}

	public static function feed_paths(): array {
		return array(
			'root'                     => array( '/monei-agent-feed.jsonl.gz', 'https://store.example', true ),
			'root fallback'            => array( '/index.php/monei-agent-feed.jsonl.gz', 'https://store.example/', true ),
			'subdirectory, query'      => array( '/shop/monei-agent-feed.jsonl.gz?utm_source=openai', 'https://store.example/shop', true ),
			'subdirectory fallback'    => array( '/shop/index.php/monei-agent-feed.jsonl.gz', 'https://store.example/shop', true ),
			'outside the home path'    => array( '/monei-agent-feed.jsonl.gz', 'https://store.example/shop', false ),
			'below another page'       => array( '/shop/blog/monei-agent-feed.jsonl.gz', 'https://store.example/shop', false ),
			'plain JSON Lines name'    => array( '/shop/monei-agent-feed.jsonl', 'https://store.example/shop', false ),
		);
	}

	public function test_the_feed_answer_is_a_gzip_file_that_nothing_decompresses_in_transit(): void {
		// Contract v1.2, "Product feed": the file is the gzip, so a Content-Encoding header would make clients unpack it.
		$get = $this->routes->feed_response( 'GET' );
		$this->assertSame( 200, $get['status'] );
		$this->assertSame(
			array(
				'Content-Type'   => 'application/gzip',
				'Content-Length' => (string) strlen( $get['body'] ),
				'Cache-Control'  => 'public, max-age=60',
			),
			$get['headers']
		);
		$lines = gzdecode( $get['body'] );
		$this->assertSame( $this->routes->feed_body(), $lines );
		$this->assertSame( '42', json_decode( explode( "\n", $lines )[0], true )['item_id'] );
		$this->assertSame( array( 'status' => 200, 'headers' => $get['headers'], 'body' => '' ), $this->routes->feed_response( 'HEAD' ) );
	}

	public function test_feed_refusals_are_never_cached_and_head_gets_no_body(): void {
		$this->assertSame(
			array(
				'status'  => 405,
				'headers' => array(
					'Allow'          => 'GET, HEAD',
					'Content-Type'   => 'application/json; charset=UTF-8',
					'Content-Length' => '18',
					'Cache-Control'  => 'no-store',
				),
				'body'    => '{"error":"method"}',
			),
			$this->routes->feed_response( 'POST' )
		);

		$this->feed_locked = true;
		$busy = $this->routes->feed_response( 'HEAD' );
		$this->assertSame( array( 503, '1', 'no-store', '' ), array( $busy['status'], $busy['headers']['Retry-After'], $busy['headers']['Cache-Control'], $busy['body'] ) );

		$this->options->set( AgentRegistration::ENABLED_OPTION, 'no' );
		$off = $this->routes->feed_response( 'GET' );
		$this->assertSame( array( 404, 'no-store', '{"error":"not_found"}' ), array( $off['status'], $off['headers']['Cache-Control'], $off['body'] ) );
		$this->assertSame( '', $this->routes->feed_response( 'HEAD' )['body'] );
	}

	public function test_a_feed_that_must_pass_through_an_unremovable_buffer_is_never_served_as_200(): void {
		// Contract v1.2, "Product feed": a `503` with `Retry-After` and `Cache-Control: no-store`, never the gzip file through a buffer that can change it.
		$refusal = array(
			'status'  => 503,
			'headers' => array(
				'Retry-After'   => '3600',
				'Content-Type'  => 'application/json; charset=UTF-8',
				'Cache-Control' => 'no-store',
			),
			'body'    => '{"error":"unavailable"}',
		);
		$this->assertSame( $refusal, $this->routes->feed_response( 'GET', 'ob_gzhandler' ) );
		$this->assertSame( array_replace( $refusal, array( 'body' => '' ) ), $this->routes->feed_response( 'HEAD', 'ob_gzhandler' ) );
		$this->options->set( AgentRegistration::ENABLED_OPTION, 'no' );
		$this->assertSame(
			array( 404, array( 'Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store' ) ),
			array_values( array_intersect_key( $this->routes->feed_response( 'GET', 'ob_gzhandler' ), array_flip( array( 'status', 'headers' ) ) ) )
		);
	}

	public function test_only_a_buffer_without_the_removable_flag_stops_the_feed(): void {
		$removable = array( 'name' => 'default output handler', 'flags' => PHP_OUTPUT_HANDLER_STDFLAGS | PHP_OUTPUT_HANDLER_STARTED );
		$this->assertNull( AgentRoutes::find_unremovable_buffer( array() ) );
		$this->assertNull( AgentRoutes::find_unremovable_buffer( array( $removable, $removable ) ) );
		$this->assertSame(
			'ob_gzhandler',
			AgentRoutes::find_unremovable_buffer(
				array(
					array( 'name' => 'ob_gzhandler', 'flags' => PHP_OUTPUT_HANDLER_CLEANABLE | PHP_OUTPUT_HANDLER_FLUSHABLE | PHP_OUTPUT_HANDLER_STARTED ),
					$removable,
				)
			)
		);
	}

	/** @dataProvider permalink_structures */
	public function test_the_settings_link_shows_a_feed_url_that_routes_on_that_shop( string $structure, string $url ): void {
		$GLOBALS['wp_rewrite']                      = new WP_Rewrite();
		$GLOBALS['wp_rewrite']->permalink_structure = $structure;
		$this->assertSame( $url, AgentRoutes::feed_url() );
		$this->assertTrue( $this->serves_feed( (string) parse_url( $url, PHP_URL_PATH ) ) );
	}

	public static function permalink_structures(): array {
		return array(
			// A bare path needs the server rewrite that only pretty permalinks install.
			'plain'    => array( '', 'https://store.example/shop/index.php/monei-agent-feed.jsonl.gz' ),
			'pretty'   => array( '/%postname%/', 'https://store.example/shop/monei-agent-feed.jsonl.gz' ),
			'PATHINFO' => array( '/index.php/%postname%/', 'https://store.example/shop/index.php/monei-agent-feed.jsonl.gz' ),
		);
	}

	public function test_a_physical_order_without_a_shipping_method_cannot_start_payment(): void {
		new WC_Product( 42, array( 'shipping' => true ) );
		$delivery = array( 'shippingAddress' => array( 'address_country' => 'ES' ) );
		$quote = $this->send( array( 'type' => 'agent.quote' ) + $delivery + $this->request(), 'agent.quote' );
		$this->assertSame( array( array( 'code' => 'no_shipping' ) ), $quote['body']['messages'] );
		$this->assertSame( 'total_changed', $this->answer( $delivery )['error'] );
		$this->assertCount( 0, $this->create );
	}

	public function test_disabling_shop_shipping_does_not_make_physical_products_unpayable(): void {
		new WC_Product( 42, array( 'shipping' => true ) );
		WC_Order::$shipping_rates = array( 'flat_rate:1' => new WC_Shipping_Rate() );
		WC_Order::$shipping_enabled = false;
		$delivery = array( 'shippingAddress' => array( 'address_country' => 'ES' ) );
		$quote = $this->send( array( 'type' => 'agent.quote' ) + $delivery + $this->request(), 'agent.quote' );
		$this->assertSame( array(), $quote['body']['messages'] );
		$this->assertSame( array(), $quote['body']['shippingOptions'] );
		$this->assertSame( 1000, $this->answer()['amount'] );
	}

	public function test_free_shipping_checks_the_signed_basket_instead_of_the_visitors_cart(): void {
		new WC_Product( 42, array( 'shipping' => true ) );
		WC_Order::$shipping_rates = array( 'flat_rate:1' => new WC_Shipping_Rate() );
		WC_Order::$minimum_shipping_subtotal = 15;
		$visitor_cart = WC()->cart;
		$session = WC()->session;
		$visitor_cart->set_subtotal( 100 );
		$quote = array( 'type' => 'agent.quote', 'shippingAddress' => array( 'address_country' => 'ES' ) );
		$this->assertSame( array(), $this->send( $quote + $this->request(), 'agent.quote' )['body']['shippingOptions'] );
		$visitor_cart->set_subtotal( 0 );
		$signed_basket = array( 'lines' => array( array( 'id' => '42', 'quantity' => 2 ) ) );
		$this->assertCount( 1, $this->send( $quote + $signed_basket + $this->request(), 'agent.quote' )['body']['shippingOptions'] );
		$this->assertSame( $visitor_cart, WC()->cart );
		$this->assertSame( $session, WC()->session );
	}

	public function test_feed_returns_the_stale_copy_while_another_worker_rebuilds_an_expired_feed(): void {
		$feed = $this->feed->body();
		delete_transient( 'monei_agent_feed' );
		new WC_Product( 43 );
		$this->feed_locked = true;
		$this->assertSame( $feed, $this->feed->body() );
		$this->assertFalse( get_transient( 'monei_agent_feed' ) );
		$this->feed_locked = false;
		$this->assertStringContainsString( '"item_id":"43"', $this->feed->body() );
	}

	public function test_taxable_shipping_quote_keeps_the_tax_in_its_subtotal_without_saving_orphan_tax_items(): void {
		new WC_Product( 42, array( 'shipping' => true, 'tax_rate' => 0.21 ) );
		WC_Order::$shipping_rates = array( 'flat_rate:1' => new WC_Shipping_Rate() );
		WC_Order::$minimum_shipping_subtotal = 12;
		WC_Order::$display_prices_with_tax = true;
		$quote = array( 'type' => 'agent.quote', 'shippingAddress' => array( 'address_country' => 'ES' ) );
		$result = $this->send( $quote + $this->request(), 'agent.quote' )['body'];
		$this->assertCount( 1, $result['shippingOptions'] );
		$this->assertSame( 210, $result['totals']['tax'] );
		$this->assertSame( 0, WC_Order::$orphan_tax_saves );
	}

	public function test_feed_does_not_truncate_three_decimal_prices_or_add_decimals_to_jpy(): void {
		WC_Order::$store_currency = 'JOD';
		new WC_Product( 42, array( 'price' => 1.234 ) );
		$this->assertStringContainsString( '"price":"1.234 JOD"', $this->feed->body() );
		delete_transient( 'monei_agent_feed' );
		WC_Order::$store_currency = 'JPY';
		$this->assertStringContainsString( '"price":"1 JPY"', $this->feed->body() );
	}

	private function fake_attempts(): AgentAttempts {
		$attempts = $this->createMock( AgentAttempts::class );
		$attempts->method( 'with_lock' )->willReturnCallback( fn( $checkout, $work ) => $work() );
		$attempts->method( 'find' )->willReturnCallback( fn( $checkout, $attempt ) => $this->records[ $checkout ][ $attempt ] ?? null );
		$attempts->method( 'latest' )->willReturnCallback(
			function ( $checkout, $before ) {
				$records = $this->records[ $checkout ] ?? array();
				$keys    = array_filter( array_keys( $records ), fn( $key ) => null === $before || $key < $before );
				return $keys ? $records[ max( $keys ) ] : null;
			}
		);
		$attempts->method( 'reserve' )->willReturnCallback(
			function ( $checkout, $attempt, $values, $retry ) {
				$this->assertSame( isset( $this->records[ $checkout ][ $attempt ] ), $retry );
				$this->records[ $checkout ][ $attempt ] = $values + array(
					'checkout_id' => $checkout,
					'attempt'     => $attempt,
					'state'       => 'creating',
					'result'      => null,
				);
				$this->now += $this->reserve_delay;
				return true;
			}
		);
		$attempts->method( 'finish' )->willReturnCallback(
			function ( $checkout, $attempt, $state, $result, $from ) {
				if ( $from === $this->records[ $checkout ][ $attempt ]['state'] ) {
					$this->records[ $checkout ][ $attempt ]['state']  = $state;
					$this->records[ $checkout ][ $attempt ]['result'] = json_encode( $result );
				}
			}
		);
		return $attempts;
	}

	private function request(): array {
		return array(
			'type'            => 'agent.order',
			'mode'            => 'test',
			'agentShopId'     => self::SHOP,
			'agentCheckoutId' => self::CHECKOUT,
			'attempt'         => 1,
			'expectedTotal'   => 1000,
			'currency'        => 'EUR',
			'sessionId'       => 'ucp_bound',
			'buyer'           => array( 'name' => 'Guest Buyer', 'email' => 'guest@example.com' ),
			'billingAddress'  => array( 'street_address' => 'Avenida del Prado 1', 'address_locality' => 'Madrid', 'address_country' => 'ES' ),
			'submitBefore'    => $this->now + 300,
			'lines'           => array( array( 'id' => '42', 'quantity' => 1 ) ),
		);
	}

	private function answer( array $overrides = array() ): array {
		$response = $this->send( $overrides + $this->request() );
		$this->assertSame( 200, $response['status'] );
		return $response['body'];
	}

	private function send( array $request, string $route = 'agent.order', ?int $time = null, string $secret = self::SECRET ): array {
		$bytes = json_encode( $request, JSON_UNESCAPED_UNICODE );
		return $this->routes->dispatch( $route, $bytes, $this->header( $bytes, $time ?? $this->now, $secret ) );
	}

	private function header( string $body, int $time, string $key ): string {
		return 't=' . $time . ',v2=' . hash_hmac( 'sha256', $time . '.' . $body, $key );
	}

	/** The verified payment of an agent order answer, as the IPN gets it. */
	private function callback_payload( array $payment, int|string $attempt, string $status ): array {
		return array(
			'id'       => $payment['paymentId'],
			'orderId'  => $payment['orderRef'],
			'amount'   => $payment['amount'],
			'currency' => $payment['currency'],
			'status'   => $status,
			'livemode' => false,
			'metadata' => array( 'agentCheckoutId' => self::CHECKOUT, 'attempt' => $attempt ),
		);
	}

	private function ipn( array $payment, int|string $attempt, string $status ): void {
		$this->payment_states[ $payment['paymentId'] ] = array( 'status' => $status );
		$body = json_encode( $this->callback_payload( $payment, $attempt, $status ) );
		$verifier = new CallbackVerifier(
			$this->options,
			fn() => $this->now,
			fn( $id ) => array( 'agentMode' => wc_get_order( $id )->get_meta( AgentOrder::MODE_META, true ) ),
			fn() => $this->fail( 'A valid signature must not fall back to API fetch.' )
		);
		$verified = $verifier->verify( $body, $this->header( $body, $this->now, self::SECRET ) );
		$this->assertSame( 200, $verified['status'] );
		$this->assertNotNull( $verified['payment'] );
		$this->deliver( $verified['payment'] );
	}

	/** Run the IPN's payment handling, as after a verified callback. */
	private function deliver( array $payment ): void {
		$container = new ReflectionProperty( ContainerProvider::class, 'container' );
		if ( PHP_VERSION_ID < 80100 ) {
			$container->setAccessible( true );
		}
		$previous  = $container->getValue();
		$container->setValue( null, new Container( array( AgentOrder::class => fn() => $this->orders ) ) );
		try {
			$ipn = new class() extends WC_Monei_IPN {
				public function __construct() {}
				public function approved( array $payment ): void { $this->handle_valid_ipn( $payment ); }
			};
			foreach ( array( 'moneiPaymentServices' => $this->payments, 'paymentMethodFormatter' => new PaymentMethodFormatter() ) as $name => $service ) {
				$property = new ReflectionProperty( WC_Monei_IPN::class, $name );
				if ( PHP_VERSION_ID < 80100 ) {
					$property->setAccessible( true );
				}
				$property->setValue( $ipn, $service );
			}
			$ipn->approved( $payment );
		} finally {
			$container->setValue( null, $previous );
		}
	}
}
