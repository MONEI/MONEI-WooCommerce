<?php
/**
 * CallbackVerifier: which payment a MONEI callback may process.
 *
 * The fetch returns a real Monei\Model\Payment, deserialized from a JSON answer the way the SDK does it, so the
 * camelCase shape of the fetch path is the SDK's, not a mock's.
 *
 * Every test names the bug it catches.
 *
 * @package Monei
 */

namespace Monei\Tests;

use Monei\ApiException;
use Monei\Model\Payment;
use Monei\ObjectSerializer;
use Monei\Services\CallbackVerifier;
use PHPUnit\Framework\TestCase;

class CallbackVerifierTest extends TestCase {

	const ID     = 'af6029f80f5fc73a8ad2753eea0b1be0';
	const SECRET = 'mksec_test_secret';
	const KEY    = 'mk_test_key';

	/** @var int */
	private $now = 1700000000;
	/** @var array<array-key, array{paymentId: string, paymentStatus: string, paid: bool, monei: bool}> */
	private $orders = array();
	/** @var array<string, mixed> Fields of the payment that MONEI answers. */
	private $remote = array();
	/** @var bool */
	private $fetch_fails = false;
	/** @var array[] */
	private $fetches = array();

	protected function setUp(): void {
		$this->orders = array(
			'1001' => array(
				'paymentId'     => '',
				'paymentStatus' => '',
				'paid'          => false,
				'monei'         => true,
			),
		);
		$this->remote = self::payment_fields( 'SUCCEEDED' );
	}

	private static function payment_fields( string $status, array $overrides = array() ): array {
		return $overrides + array(
			'id'            => self::ID,
			'orderId'       => '1001',
			'amount'        => 1000,
			'currency'      => 'EUR',
			'livemode'      => false,
			'status'        => $status,
			'statusCode'    => 'E000',
			'statusMessage' => 'Transaction approved',
		);
	}

	private static function connected_shop(): MemoryOptionStore {
		return new MemoryOptionStore(
			array(
				'monei_apikey_mode'         => 'test',
				'monei_test_apikey'         => self::KEY,
				'monei_test_signing_secret' => self::SECRET,
			)
		);
	}

	private function verifier( MemoryOptionStore $store ): CallbackVerifier {
		return new CallbackVerifier(
			$store,
			function () {
				return $this->now;
			},
			function ( string $order_id ) {
				return $this->orders[ $order_id ] ?? null;
			},
			function ( string $mode, string $id ) {
				$this->fetches[] = array( $mode, $id );
				if ( $this->fetch_fails ) {
					throw new ApiException( '[0] cURL error 28', 0 );
				}
				return ObjectSerializer::deserialize( json_decode( (string) json_encode( $this->remote ) ), '\Monei\Model\Payment' );
			}
		);
	}

	private static function sign( string $body, string $element, string $key ): string {
		return $element . '=' . hash_hmac( 'SHA256', '1700000000.' . $body, $key );
	}

	private static function body( array $fields ): string {
		return (string) json_encode( $fields );
	}

	/**
	 * The fields handle_valid_ipn reads, in a fixed order; a missing one shows as 'missing'.
	 */
	private static function six( array $payment ): array {
		$six = array();
		foreach ( array( 'id', 'orderId', 'amount', 'status', 'statusCode', 'statusMessage' ) as $key ) {
			$six[ $key ] = array_key_exists( $key, $payment ) ? $payment[ $key ] : 'missing';
		}
		return $six;
	}

	/**
	 * Bug: a connected shop fetches on every callback, or drops a body that v2 proves.
	 */
	public function test_a_valid_v2_returns_the_body_payment_without_a_fetch() {
		$body = self::body( self::payment_fields( 'AUTHORIZED' ) );

		$decision = $this->verifier( self::connected_shop() )->verify( $body, 't=1700000000,' . self::sign( $body, 'v2', self::SECRET ) );

		$this->assertSame( 200, $decision['status'] );
		$this->assertSame( 'AUTHORIZED', $decision['payment']['status'] );
		$this->assertSame( array(), $this->fetches );
	}

	/**
	 * Bug: a callback that v2 does not prove changes the order from its body. This is also the test with a real
	 * Monei\Model\Payment: the v1-only row is a callback of an order made before the connect, and it settles
	 * through the fetched payment.
	 *
	 * @dataProvider unproven_signatures
	 */
	public function test_a_connected_shop_fetches_the_payment_and_ignores_the_body( string $element_key, ?string $element ) {
		$body      = self::body( self::payment_fields( 'SUCCEEDED', array( 'statusMessage' => 'from the body' ) ) );
		$signature = null === $element ? null : 't=1700000000,' . self::sign( $body, $element, $element_key );

		$decision = $this->verifier( self::connected_shop() )->verify( $body, $signature );

		$this->assertSame( array( array( 'test', self::ID ) ), $this->fetches );
		$this->assertSame( 200, $decision['status'] );
		$this->assertInstanceOf( Payment::class, $decision['model'], 'the IPN reuses the fetched model' );
		$this->assertSame(
			array(
				'id'            => self::ID,
				'orderId'       => '1001',
				'amount'        => 1000,
				'status'        => 'SUCCEEDED',
				'statusCode'    => 'E000',
				'statusMessage' => 'Transaction approved',
			),
			self::six( $decision['payment'] )
		);
	}

	public function unproven_signatures(): array {
		return array(
			'v1 only, the old pk_ key' => array( 'pk_test_old', 'v1' ),
			'v2 of a replaced secret'  => array( 'mksec_test_replaced', 'v2' ),
			'no header'                => array( '', null ),
		);
	}

	/**
	 * Bug: the two paths hand handle_valid_ipn different shapes (snake_case model data, a missing key), so a
	 * fetched payment does not settle the order.
	 */
	public function test_both_paths_return_the_same_shape() {
		$expected = array(
			'id'            => self::ID,
			'orderId'       => '1001',
			'amount'        => 1000,
			'status'        => 'SUCCEEDED',
			'statusCode'    => 'E000',
			'statusMessage' => 'Transaction approved',
		);
		$body     = self::body( $this->remote );

		$signed  = $this->verifier( self::connected_shop() )->verify( $body, 't=1700000000,' . self::sign( $body, 'v2', self::SECRET ) );
		$fetched = $this->verifier( self::connected_shop() )->verify( $body, null );

		$this->assertSame( $expected, self::six( $signed['payment'] ) );
		$this->assertSame( $expected, self::six( $fetched['payment'] ) );
	}

	/**
	 * Bug: a forged body or a fetched payment that does not belong to the order changes it. Each answers 200, so
	 * MONEI does not retry.
	 *
	 * @dataProvider payments_that_change_nothing
	 */
	public function test_a_fetched_payment_that_does_not_fit_changes_nothing( array $remote, bool $paid ) {
		$this->remote                 = $remote;
		$this->orders['1001']['paid'] = $paid;
		$body                         = self::body( self::payment_fields( 'SUCCEEDED' ) );

		$decision = $this->verifier( self::connected_shop() )->verify( $body, null );

		$this->assertSame( array( 200, null ), array( $decision['status'], $decision['payment'] ) );
	}

	public function payments_that_change_nothing(): array {
		return array(
			'forged SUCCEEDED, MONEI says PENDING' => array( self::payment_fields( 'PENDING' ), false ),
			'FAILED for an order already paid'     => array( self::payment_fields( 'FAILED' ), true ),
			'another orderId'                      => array( self::payment_fields( 'SUCCEEDED', array( 'orderId' => '1002' ) ), false ),
			'another payment id'                   => array( self::payment_fields( 'SUCCEEDED', array( 'id' => str_repeat( 'b', 32 ) ) ), false ),
			'a Live payment in test mode'          => array( self::payment_fields( 'SUCCEEDED', array( 'livemode' => true ) ), false ),
		);
	}

	/**
	 * Bug: an unsigned request replays a payment: the merchant cancels an order whose payment stays SUCCEEDED, a
	 * forged POST makes the shop fetch it, and payment_complete() moves it back to processing. Or a real late
	 * callback is dropped: a SUCCEEDED of an order that the hold-stock timeout cancelled, or the capture or void of
	 * an AUTHORIZED payment.
	 *
	 * @dataProvider status_moves
	 */
	public function test_only_a_forward_move_from_the_stored_status_is_processed( string $stored, string $fetched, bool $processed ) {
		$this->orders['1001']['paymentId']     = '' === $stored ? '' : self::ID;
		$this->orders['1001']['paymentStatus'] = $stored;
		$this->remote                          = self::payment_fields( $fetched );

		$decision = $this->verifier( self::connected_shop() )->verify( self::body( self::payment_fields( $fetched ) ), null );

		$this->assertSame( array( 200, $processed ), array( $decision['status'], null !== $decision['payment'] ) );
	}

	public function status_moves(): array {
		return array(
			'stored SUCCEEDED, merchant cancelled, SUCCEEDED again' => array( 'SUCCEEDED', 'SUCCEEDED', false ),
			'stored PENDING, timeout cancelled, late SUCCEEDED'     => array( 'PENDING', 'SUCCEEDED', true ),
			'stored AUTHORIZED, captured'                           => array( 'AUTHORIZED', 'SUCCEEDED', true ),
			'stored AUTHORIZED, voided'                             => array( 'AUTHORIZED', 'CANCELED', true ),
			'stored SUCCEEDED, AUTHORIZED'                          => array( 'SUCCEEDED', 'AUTHORIZED', false ),
			// Contract v1.2.1: PAID_OUT counts as SUCCEEDED.
			'no stored payment, SUCCEEDED callback lost, PAID_OUT'  => array( '', 'PAID_OUT', true ),
		);
	}

	/**
	 * Bug: a fetched payment with another amount than the order answers 200 and leaves no trace. It goes on to
	 * handle_valid_ipn, which puts the order on hold with a note, as for a signed body.
	 */
	public function test_a_fetched_payment_with_another_amount_goes_on_to_the_order() {
		$this->remote = self::payment_fields( 'SUCCEEDED', array( 'amount' => 1002 ) );

		$decision = $this->verifier( self::connected_shop() )->verify( self::body( self::payment_fields( 'SUCCEEDED' ) ), null );

		$this->assertSame( 1002, $decision['payment']['amount'] );
	}

	/**
	 * Bug: a payment with a new status changes the order, or answers 503 on every retry.
	 */
	public function test_a_payment_with_an_unknown_status_answers_200() {
		$this->remote = self::payment_fields( 'NEW_STATUS' );

		$decision = $this->verifier( self::connected_shop() )->verify( self::body( self::payment_fields( 'SUCCEEDED' ) ), null );

		$this->assertSame( array( 200, null ), array( $decision['status'], $decision['payment'] ) );
	}

	/**
	 * Bug: the shop does not settle a paid order, because the buyer paid with a method that this SDK does not know.
	 */
	public function test_a_paid_payment_with_an_unknown_method_settles() {
		$this->remote = self::payment_fields( 'SUCCEEDED', array( 'paymentMethod' => array( 'method' => 'newMethod' ) ) );

		$decision = $this->verifier( self::connected_shop() )->verify( self::body( self::payment_fields( 'SUCCEEDED' ) ), null );

		$this->assertSame( 'SUCCEEDED', $decision['payment']['status'] ?? $decision['reason'] );
	}

	/**
	 * Bug: a callback without an order (a card tokenization, orderId "<user>generatetoken<rand>") answers 400, so
	 * MONEI retries it and sends failure emails; or an order of another gateway is fetched and spends the quota.
	 *
	 * @dataProvider orders_that_are_not_ours
	 */
	public function test_a_callback_without_a_monei_order_answers_200_with_no_fetch( string $order_id ) {
		$this->orders['1003'] = array( 'monei' => false ) + $this->orders['1001'];
		$body                 = self::body( self::payment_fields( 'SUCCEEDED', array( 'orderId' => $order_id ) ) );

		$decision = $this->verifier( self::connected_shop() )->verify( $body, null );

		$this->assertSame( array( 200, null ), array( $decision['status'], $decision['payment'] ) );
		$this->assertSame( array(), $this->fetches );
	}

	public function orders_that_are_not_ours(): array {
		return array(
			'no order (tokenization)'   => array( '1generatetoken42' ),
			'an order of another gateway' => array( '1003' ),
		);
	}

	/**
	 * Bug: the payment of a retry is refused for good, because the order still stores an abandoned first payment
	 * (FAILED, or PENDING when the buyer left); or a second payment replaces a successful one.
	 *
	 * @dataProvider stored_payments
	 */
	public function test_another_payment_id_is_fetched_unless_the_stored_payment_is_live( string $stored_status, int $fetches ) {
		$this->orders['1001']['paymentId']     = str_repeat( 'c', 32 );
		$this->orders['1001']['paymentStatus'] = $stored_status;

		$decision = $this->verifier( self::connected_shop() )->verify( self::body( self::payment_fields( 'SUCCEEDED' ) ), null );

		$this->assertSame( array( $fetches ? 200 : 400, $fetches ), array( $decision['status'], count( $this->fetches ) ) );
	}

	public function stored_payments(): array {
		return array(
			'stored PENDING: a retry'        => array( 'PENDING', 1 ),
			'stored SUCCEEDED: not replaced' => array( 'SUCCEEDED', 0 ),
		);
	}

	public function test_a_failed_agent_retry_is_not_discarded_as_a_repeat_of_the_previous_payment(): void {
		$this->orders['1001']['agentMode']     = 'test';
		$this->orders['1001']['paymentId']     = str_repeat( 'c', 32 );
		$this->orders['1001']['paymentStatus'] = 'FAILED';
		$this->remote                         = self::payment_fields( 'FAILED' );
		$verifier                             = $this->verifier( self::connected_shop() );
		$body                                 = self::body( $this->remote );

		$first = $verifier->verify( $body, null );
		$this->assertSame( self::ID, $first['payment']['id'] ?? null );
		$this->assertSame( 'FAILED', $first['payment']['status'] );

		$this->orders['1001']['paymentId'] = self::ID;
		$this->assertSame( 'notForward', $verifier->verify( $body, null )['reason'] );
	}

	public function test_a_paid_agent_order_does_not_hide_another_successful_payment_from_reconciliation(): void {
		$this->orders['1001']['agentMode']     = 'test';
		$this->orders['1001']['paymentId']     = str_repeat( 'c', 32 );
		$this->orders['1001']['paymentStatus'] = 'SUCCEEDED';
		$this->orders['1001']['paid']          = true;

		$decision = $this->verifier( self::connected_shop() )->verify( self::body( $this->remote ), null );

		$this->assertSame( array( array( 'test', self::ID ) ), $this->fetches );
		$this->assertSame( self::ID, $decision['payment']['id'] ?? null );
	}

	/**
	 * Bug: a failed fetch answers 200 or settles from the body, so MONEI never retries and the order stays open.
	 */
	public function test_a_failed_fetch_answers_503() {
		$this->fetch_fails = true;

		$decision = $this->verifier( self::connected_shop() )->verify( self::body( $this->remote ), null );

		$this->assertSame( array( 503, null ), array( $decision['status'], $decision['payment'] ) );
	}

	/**
	 * Bug: a body that cannot be a callback of this shop makes the shop call MONEI (a fetch amplifier).
	 *
	 * @dataProvider bodies_refused_before_a_fetch
	 */
	public function test_a_failed_pre_check_answers_400_with_no_fetch( array $fields, ?string $signature, array $order ) {
		$this->orders['1001'] = $order + $this->orders['1001'];

		$decision = $this->verifier( self::connected_shop() )->verify( self::body( $fields ), $signature );

		$this->assertSame( 400, $decision['status'] );
		$this->assertSame( array(), $this->fetches );
	}

	public function bodies_refused_before_a_fetch(): array {
		return array(
			'malformed id'                 => array( self::payment_fields( 'SUCCEEDED', array( 'id' => '../payments' ) ), null, array() ),
			'a header that does not parse' => array( self::payment_fields( 'SUCCEEDED' ), 'v1=abc', array() ),
		);
	}

	/**
	 * Bug: one order, or the whole shop, makes unbounded fetches; or the quota never frees up. A refusal answers
	 * 503, so MONEI retries a real callback that unsigned requests crowded out.
	 */
	public function test_the_order_quota_refuses_the_6th_attempt_in_a_minute_and_frees_after_61_s() {
		$store    = self::connected_shop();
		$body     = self::body( $this->remote );
		$statuses = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$statuses[] = $this->verifier( $store )->verify( $body, null )['status'];
		}
		$this->now += 61;
		$statuses[] = $this->verifier( $store )->verify( $body, null )['status'];

		$this->assertSame( array( 200, 200, 200, 200, 200, 503, 200 ), $statuses );
		$this->assertCount( 6, $this->fetches );
	}

	/**
	 * Bug: many orders together make unbounded fetches.
	 */
	public function test_the_shop_quota_refuses_the_61st_attempt_in_a_minute() {
		$store = self::connected_shop();
		for ( $order = 1; $order <= 13; $order++ ) {
			$this->orders[ "o$order" ] = array(
				'paymentId'     => '',
				'paymentStatus' => '',
				'paid'          => false,
				'monei'         => true,
			);
		}
		$last = 0;
		for ( $attempt = 0; $attempt < 61; $attempt++ ) {
			$order = 'o' . ( intdiv( $attempt, 5 ) + 1 );
			$last  = $this->verifier( $store )->verify( self::body( self::payment_fields( 'SUCCEEDED', array( 'orderId' => $order ) ) ), null )['status'];
		}

		$this->assertSame( 503, $last );
		$this->assertCount( 60, $this->fetches );
	}

	/**
	 * Bug: a manual pk_ shop loses its v1 check (a forged body settles an order), or starts to fetch.
	 */
	public function test_a_manual_pk_shop_verifies_v1_as_today() {
		$store    = new MemoryOptionStore(
			array(
				'monei_apikey_mode' => 'test',
				'monei_test_apikey' => 'pk_test_manual',
			)
		);
		$body     = self::body( $this->remote );
		$verifier = $this->verifier( $store );

		$valid  = $verifier->verify( $body, 't=1700000000,' . self::sign( $body, 'v1', 'pk_test_manual' ) );
		$forged = $verifier->verify( $body, 't=1700000000,' . self::sign( $body, 'v1', 'pk_test_other' ) );
		$absent = $verifier->verify( $body, null );

		$this->assertSame( array( 200, 401, 401 ), array( $valid['status'], $forged['status'], $absent['status'] ) );
		$this->assertSame( 'SUCCEEDED', $valid['payment']['status'] );
		$this->assertSame( array(), $this->fetches );
	}

	/**
	 * Bug: on a shop with Live connected and a manual Test key, a test callback takes the Live path. It fetches with the
	 * Live key, or the unsigned callback that the IPN lets through for the connected mode settles a test order.
	 */
	public function test_a_mixed_shop_verifies_test_callbacks_with_v1_of_the_manual_key() {
		$store    = new MemoryOptionStore(
			array(
				'monei_apikey_mode'         => 'test',
				'monei_live_apikey'         => 'mk_live_key',
				'monei_live_signing_secret' => 'mksec_live_secret',
				'monei_test_apikey'         => 'pk_test_manual',
			)
		);
		$body     = self::body( $this->remote );
		$verifier = $this->verifier( $store );

		$signed   = $verifier->verify( $body, 't=1700000000,' . self::sign( $body, 'v1', 'pk_test_manual' ) );
		$unsigned = $verifier->verify( $body, null );

		$this->assertSame( array( 200, 401 ), array( $signed['status'], $unsigned['status'] ) );
		$this->assertSame( 'SUCCEEDED', $signed['payment']['status'] );
		$this->assertNull( $unsigned['payment'] );
		$this->assertSame( array(), $this->fetches );
	}

	/**
	 * Bug: a mode without a key accepts a v1 made with an empty key, which anyone can compute.
	 */
	public function test_a_mode_without_a_key_refuses_a_v1_of_the_empty_key() {
		$body = self::body( $this->remote );

		$decision = $this->verifier( new MemoryOptionStore() )->verify( $body, 't=1700000000,' . self::sign( $body, 'v1', '' ) );

		$this->assertSame( 401, $decision['status'] );
	}
	/**
	 * Bug: the SDK refuses a stored key with a line break by an exception, and the callback ends in a fatal error.
	 */
	public function test_a_manual_key_with_a_wrong_format_refuses_a_v1() {
		$store = new MemoryOptionStore(
			array(
				'monei_apikey_mode' => 'test',
				'monei_test_apikey' => "pk_test_manual\nx",
			)
		);
		$body  = self::body( $this->remote );

		$decision = $this->verifier( $store )->verify( $body, 't=1700000000,' . self::sign( $body, 'v1', 'pk_test_manual' ) );

		$this->assertSame( 401, $decision['status'] );
	}


	/**
	 * Bug: a signed callback of the other mode settles an order. Someone with the shop's test key makes a test payment
	 * with the order id and amount of a live order, and its valid signature completes the live order.
	 *
	 * @dataProvider signed_callbacks_of_the_other_mode
	 */
	public function test_a_signed_callback_of_the_other_mode_changes_nothing( string $element, string $key ) {
		$store = new MemoryOptionStore(
			array(
				'monei_apikey_mode'         => 'live',
				'monei_live_apikey'         => 'pk_live_manual',
				'monei_test_apikey'         => 'pk_test_manual',
				'monei_test_signing_secret' => self::SECRET,
			)
		);
		$body  = self::body( self::payment_fields( 'SUCCEEDED', array( 'livemode' => false ) ) );

		$decision = $this->verifier( $store )->verify( $body, 't=1700000000,' . self::sign( $body, $element, $key ) );

		$this->assertSame( array( 200, null, 'livemode' ), array( $decision['status'], $decision['payment'], $decision['reason'] ) );
		$this->assertSame( array(), $this->fetches );
	}

	public function signed_callbacks_of_the_other_mode(): array {
		return array(
			'v2 with the test signing secret' => array( 'v2', self::SECRET ),
			'v1 with the test key'            => array( 'v1', 'pk_test_manual' ),
		);
	}

	/**
	 * Bug: the IPN refuses a callback without MONEI-Signature on a shop where only one mode is connected.
	 */
	public function test_any_mode_connected_counts_either_mode() {
		$live_only = new MemoryOptionStore(
			array(
				'monei_live_apikey' => 'mk_live_key',
				'monei_test_apikey' => 'pk_test_manual',
			)
		);
		$manual    = new MemoryOptionStore(
			array(
				'monei_live_apikey' => 'pk_live_manual',
				'monei_test_apikey' => 'pk_test_manual',
			)
		);

		$this->assertSame( array( true, false ), array( $this->verifier( $live_only )->any_mode_connected(), $this->verifier( $manual )->any_mode_connected() ) );
	}
}
