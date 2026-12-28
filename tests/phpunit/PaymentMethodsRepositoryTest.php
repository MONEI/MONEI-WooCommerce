<?php
/**
 * Which payment methods endpoint the plugin asks, and what it does when the answer
 * does not arrive.
 *
 * The endpoint choice is not cosmetic. /payment-methods is deprecated, takes an
 * account id instead of the API key, and MONEI can retire it. An empty answer is not
 * cosmetic either: it marks every gateway unavailable, which takes MONEI off the
 * checkout entirely.
 *
 * @package Monei
 */

namespace Monei\Repositories;

// WordPress is not loaded in this suite. PHP resolves an unqualified function call
// against the current namespace before the global one, so these shims answer the
// repository without a WordPress runtime. They live in the repository's namespace on
// purpose — nothing outside it sees them.

// Option store. There is no transient shim on purpose: some hosts drop every
// transient, so the repository must not use one, and a call to one fails here.
$GLOBALS['monei_test_options'] = array();

// What WordPress keeps in memory of the options during one request. A write by another
// request changes only the store above.
$GLOBALS['monei_test_options_memory'] = array();

function get_option( $key, $default = false ) {
	if ( ! array_key_exists( $key, $GLOBALS['monei_test_options_memory'] ) ) {
		$GLOBALS['monei_test_options_memory'][ $key ] = $GLOBALS['monei_test_options'][ $key ] ?? null;
	}
	return $GLOBALS['monei_test_options_memory'][ $key ] ?? $default;
}

function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['monei_test_options'][ $key ]        = $value;
	$GLOBALS['monei_test_options_memory'][ $key ] = $value;
	return true;
}

function delete_option( $key ) {
	unset( $GLOBALS['monei_test_options'][ $key ], $GLOBALS['monei_test_options_memory'][ $key ] );
	return true;
}

function wp_cache_delete( $key, $group = '' ) {
	if ( 'notoptions' === $key ) {
		$GLOBALS['monei_test_options_memory'] = array_filter( $GLOBALS['monei_test_options_memory'], static fn( $value ) => null !== $value );
	} elseif ( isset( $GLOBALS['monei_test_options_memory'][ $key ] ) ) {
		unset( $GLOBALS['monei_test_options_memory'][ $key ] );
	}
	return true;
}

// Clock, so a test can let a cache or backoff window expire without waiting for it.
$GLOBALS['monei_test_now'] = 1_700_000_000;

function time() {
	return $GLOBALS['monei_test_now'];
}

namespace Monei\Tests;

use Monei\Api\PaymentMethodsApi;
use Monei\ApiException;
use Monei\MoneiClient;
use Monei\Repositories\PaymentMethodsRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Exception;

class PaymentMethodsRepositoryTest extends TestCase {

	private const ACCOUNT_ID = 'acc_test_123';

	/**
	 * A trimmed but shape-accurate /allowed-payment-methods body. The repository hands
	 * this straight to PaymentMethodsService, which reads paymentMethods and metadata.
	 */
	private const API_BODY = '{"paymentMethods":["card","bizum","applePay"],"metadata":{"card":{"brands":["visa","mastercard"]},"bizum":{}}}';

	protected function setUp(): void {
		$GLOBALS['monei_test_options']        = array();
		$GLOBALS['monei_test_options_memory'] = array();
		$GLOBALS['monei_test_now']            = 1_700_000_000;
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 );
		}
		if ( ! defined( 'DAY_IN_SECONDS' ) ) {
			define( 'DAY_IN_SECONDS', 86400 );
		}
	}

	public function test_asks_the_allowed_payment_methods_endpoint() {
		// The regression guard for the whole change. paymentMethods->get() is the
		// deprecated /payment-methods; getAllowed() is /allowed-payment-methods.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->once() )->method( 'getAllowed' )->willReturn( self::API_BODY );
		$api->expects( $this->never() )->method( 'get' );

		$repository = new PaymentMethodsRepository( self::ACCOUNT_ID, $this->clientWith( $api ) );

		$this->assertSame(
			array( 'card', 'bizum', 'applePay' ),
			$repository->getPaymentMethods()['paymentMethods']
		);
	}

	public function test_sends_no_account_id_to_the_endpoint() {
		// /allowed-payment-methods derives the account from the API key. Passing the
		// account id into the first argument would set paymentId instead, which asks
		// about a payment that does not exist.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->once() )
			->method( 'getAllowed' )
			->with( null, null, null, null )
			->willReturn( self::API_BODY );

		$repository = new PaymentMethodsRepository( self::ACCOUNT_ID, $this->clientWith( $api ) );
		$repository->getPaymentMethods();
	}

	public function test_unconfigured_account_makes_no_api_call() {
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->never() )->method( 'getAllowed' );

		$repository = new PaymentMethodsRepository( '', $this->clientWith( $api ) );

		$this->assertSame( array(), $repository->getPaymentMethods() );
	}

	public function test_a_good_answer_serves_every_request_for_five_minutes() {
		// Every page view is a new request and a new repository. With a 30 second cache
		// the plugin sent 40% of all authenticated calls to the MONEI API, and a store
		// whose host drops transients called on every page view.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->exactly( 2 ) )->method( 'getAllowed' )->willReturnOnConsecutiveCalls(
			self::API_BODY,
			'{"paymentMethods":["card"],"metadata":{}}'
		);
		$client = $this->clientWith( $api );
		$ask    = fn() => ( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods()['paymentMethods'];

		$this->assertSame( array( 'card', 'bizum', 'applePay' ), $ask() );
		$GLOBALS['monei_test_now'] += 299;
		$this->assertSame( array( 'card', 'bizum', 'applePay' ), $ask() );
		// A method that the merchant turned off in MONEI leaves the checkout now.
		$GLOBALS['monei_test_now'] += 1;
		$this->assertSame( array( 'card' ), $ask() );
	}

	public function test_failed_call_falls_back_to_the_last_good_answer_for_an_hour() {
		// Without the fallback one failed call empties the checkout of every MONEI method.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->exactly( 3 ) )->method( 'getAllowed' )->willReturnOnConsecutiveCalls(
			self::API_BODY,
			$this->throwException( new Exception( 'network down' ) ),
			$this->throwException( new Exception( 'network down' ) )
		);
		$client = $this->clientWith( $api );
		$ask    = fn() => ( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods()['paymentMethods'] ?? array();
		$ask();

		$GLOBALS['monei_test_now'] += 300;
		$this->assertSame( array( 'card', 'bizum', 'applePay' ), $ask(), 'A failed call must not empty the checkout.' );
		$GLOBALS['monei_test_now'] += 29;
		$this->assertSame( array( 'card', 'bizum', 'applePay' ), $ask(), 'Must not call again within 30 s of a failure.' );

		// One hour after the last good answer it is too old to sell on.
		$GLOBALS['monei_test_now'] += HOUR_IN_SECONDS - 329;
		$this->assertSame( array(), $ask() );
	}

	public function test_failure_with_no_last_good_answer_is_retried_after_30_seconds() {
		// A store with a wrong or missing API key has never had a good answer to fall
		// back to. Uncached, that failure repeated on every checkout render: one store
		// did it 15 times a second for a week. Cached for as long as a good answer, a
		// passing outage would keep the checkout empty for five minutes.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->exactly( 2 ) )->method( 'getAllowed' )->willReturnOnConsecutiveCalls(
			$this->throwException( new Exception( 'network down' ) ),
			self::API_BODY
		);
		$client = $this->clientWith( $api );
		$ask    = fn() => ( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods();

		$this->assertSame( array(), $ask() );
		$GLOBALS['monei_test_now'] += 29;
		$this->assertSame( array(), $ask(), 'Second render within 30 s must not call again.' );
		$GLOBALS['monei_test_now'] += 1;
		$this->assertSame( json_decode( self::API_BODY, true ), $ask() );
	}

	/**
	 * @dataProvider entriesBeforeTheCall
	 */
	public function test_a_failed_call_does_not_replace_an_answer_that_another_request_stored( array $before ) {
		// Two checkouts ask at the same time. One gets an answer and stores it, the other
		// times out later. The timeout must not take the methods off the next checkout.
		$GLOBALS['monei_test_options'] = $before;
		$stored                        = array(
			md5( self::ACCOUNT_ID ) => array(
				'data'         => json_decode( self::API_BODY, true ),
				'fresh_until'  => 1_700_000_300,
				'usable_until' => 1_700_003_600,
			),
		);
		$api                           = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->once() )->method( 'getAllowed' )->willReturnCallback(
			function () use ( $stored ) {
				$GLOBALS['monei_test_options'][ PaymentMethodsRepository::CACHE_OPTION ] = $stored;
				throw new Exception( 'timeout' );
			}
		);

		$methods = ( new PaymentMethodsRepository( self::ACCOUNT_ID, $this->clientWith( $api ) ) )->getPaymentMethods();

		$this->assertSame( json_decode( self::API_BODY, true ), $methods );
		$this->assertSame( $stored, $GLOBALS['monei_test_options'][ PaymentMethodsRepository::CACHE_OPTION ] );
	}

	public function entriesBeforeTheCall(): array {
		// WordPress remembers "this option does not exist" apart from a value.
		return array(
			'no option yet' => array( array() ),
			'expired entry' => array(
				array(
					PaymentMethodsRepository::CACHE_OPTION => array(
						md5( self::ACCOUNT_ID ) => array(
							'data'         => array(),
							'fresh_until'  => 1_700_000_000,
							'usable_until' => 1_700_000_000,
						),
					),
				),
			),
		);
	}

	public function test_the_retry_time_starts_after_a_slow_call() {
		// The SDK waits up to 35 seconds. Counted from the start of the call, the hold is
		// already over when the call fails, and every checkout waits for the timeout again.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->once() )->method( 'getAllowed' )->willReturnCallback(
			function () {
				$GLOBALS['monei_test_now'] += 35;
				throw new Exception( 'timeout' );
			}
		);
		$client = $this->clientWith( $api );

		( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods();
		( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods();
	}

	public function test_a_broken_cache_entry_does_not_break_the_checkout() {
		$GLOBALS['monei_test_options'][ PaymentMethodsRepository::CACHE_OPTION ] = array(
			md5( self::ACCOUNT_ID ) => 'broken',
			md5( 'acc_old' )        => array( 'usable_until' => 1_800_000_000 ),
		);
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->method( 'getAllowed' )->willReturn( self::API_BODY );

		$repository = new PaymentMethodsRepository( self::ACCOUNT_ID, $this->clientWith( $api ) );

		$this->assertSame( json_decode( self::API_BODY, true ), $repository->getPaymentMethods() );
		$this->assertSame(
			array( md5( self::ACCOUNT_ID ) ),
			array_keys( $GLOBALS['monei_test_options'][ PaymentMethodsRepository::CACHE_OPTION ] )
		);
	}

	public function test_one_request_makes_one_api_call_even_when_the_cache_is_lost() {
		// Six gateways ask the repository several times each per checkout render.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->once() )->method( 'getAllowed' )->willReturn( self::API_BODY );
		$repository = new PaymentMethodsRepository( self::ACCOUNT_ID, $this->clientWith( $api ) );
		$repository->getPaymentMethods();
		\Monei\Repositories\delete_option( PaymentMethodsRepository::CACHE_OPTION );

		$this->assertSame( json_decode( self::API_BODY, true ), $repository->getPaymentMethods() );
	}

	public function test_forget_drops_the_answer_of_that_account_only() {
		// After "Connect with MONEI" the new key can allow other methods at once.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->method( 'getAllowed' )->willReturn( self::API_BODY );
		$client = $this->clientWith( $api );
		( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods();
		( new PaymentMethodsRepository( 'acc_live_999', $client ) )->getPaymentMethods();

		PaymentMethodsRepository::forget( self::ACCOUNT_ID );

		$this->assertSame(
			array( md5( 'acc_live_999' ) ),
			array_keys( $GLOBALS['monei_test_options'][ PaymentMethodsRepository::CACHE_OPTION ] )
		);
	}

	public function test_an_account_the_store_left_does_not_stay_in_the_cache() {
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->method( 'getAllowed' )->willReturn( self::API_BODY );
		$client = $this->clientWith( $api );
		( new PaymentMethodsRepository( 'acc_old', $client ) )->getPaymentMethods();

		$GLOBALS['monei_test_now'] += HOUR_IN_SECONDS;
		( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods();

		$this->assertSame(
			array( md5( self::ACCOUNT_ID ) ),
			array_keys( $GLOBALS['monei_test_options'][ PaymentMethodsRepository::CACHE_OPTION ] )
		);
	}

	public function test_test_and_live_accounts_do_not_share_a_cache() {
		// Switching the API key mode must not serve the other mode's methods.
		$liveApi = $this->createMock( PaymentMethodsApi::class );
		$liveApi->method( 'getAllowed' )->willReturn( '{"paymentMethods":["card"],"metadata":{}}' );
		$testApi = $this->createMock( PaymentMethodsApi::class );
		$testApi->method( 'getAllowed' )->willReturn( self::API_BODY );

		$live = new PaymentMethodsRepository( 'acc_live_999', $this->clientWith( $liveApi ) );
		$test = new PaymentMethodsRepository( self::ACCOUNT_ID, $this->clientWith( $testApi ) );

		$this->assertSame( array( 'card' ), $live->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( array( 'card', 'bizum', 'applePay' ), $test->getPaymentMethods()['paymentMethods'] );
	}

	/**
	 * @dataProvider rejectedStatuses
	 */
	public function test_rejected_key_holds_off_the_api_for_an_hour_across_requests( int $status ) {
		// A wrong key does not fix itself, and every rejected call still costs at
		// the gateway.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->once() )->method( 'getAllowed' )->willThrowException( new ApiException( 'rejected', $status ) );
		$client = $this->clientWith( $api );

		$this->assertSame( array(), ( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods() );
		$this->assertSame(
			array(
				'until' => $GLOBALS['monei_test_now'] + HOUR_IN_SECONDS,
				'delay' => HOUR_IN_SECONDS,
			),
			$GLOBALS['monei_test_options'][ PaymentMethodsRepository::BACKOFF_OPTION ]
		);

		// A new request, one second before the window ends.
		$GLOBALS['monei_test_now'] += HOUR_IN_SECONDS - 1;
		$next                       = new PaymentMethodsRepository( self::ACCOUNT_ID, $client );
		$this->assertSame( array(), $next->getPaymentMethods(), 'Must not call again inside the window.' );
		$this->assertSame( $GLOBALS['monei_test_now'] + 1, $next->getBackoffUntil() );
	}

	public function rejectedStatuses(): array {
		// 401 is the API refusing the key; 403 is the edge refusing the caller.
		// Neither changes by retrying.
		return array(
			'401' => array( 401 ),
			'403' => array( 403 ),
		);
	}

	public function test_each_further_rejection_doubles_the_hold_up_to_a_day() {
		// A store nobody is maintaining keeps its wrong key for months. One probe an
		// hour is still 24 wasted calls a day per store; the doubling brings a
		// forgotten store down to one.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->method( 'getAllowed' )->willThrowException( new ApiException( 'rejected', 401 ) );
		$client = $this->clientWith( $api );

		$expected = array( HOUR_IN_SECONDS, 2 * HOUR_IN_SECONDS, 4 * HOUR_IN_SECONDS, 8 * HOUR_IN_SECONDS, 16 * HOUR_IN_SECONDS, DAY_IN_SECONDS, DAY_IN_SECONDS );
		foreach ( $expected as $delay ) {
			( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods();
			$this->assertSame( $delay, $GLOBALS['monei_test_options'][ PaymentMethodsRepository::BACKOFF_OPTION ]['delay'] );
			$GLOBALS['monei_test_now'] += $delay;
		}
	}

	public function test_a_working_key_clears_the_hold() {
		// Otherwise a corrected key inherits the previous key's doubled delay the
		// next time anything goes wrong.
		$GLOBALS['monei_test_options'][ PaymentMethodsRepository::BACKOFF_OPTION ] = array(
			'until' => $GLOBALS['monei_test_now'] - 1,
			'delay' => DAY_IN_SECONDS,
		);
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->once() )->method( 'getAllowed' )->willReturn( self::API_BODY );

		$repository = new PaymentMethodsRepository( self::ACCOUNT_ID, $this->clientWith( $api ) );

		$this->assertSame( array( 'card', 'bizum', 'applePay' ), $repository->getPaymentMethods()['paymentMethods'] );
		$this->assertArrayNotHasKey( PaymentMethodsRepository::BACKOFF_OPTION, $GLOBALS['monei_test_options'] );
		$this->assertNull( $repository->getBackoffUntil() );
	}

	public function test_outages_do_not_start_a_hold() {
		// A 5xx or a dropped connection is MONEI's problem or the network's, and it
		// passes. Holding the checkout dark for an hour over it would be a regression
		// from the 30 second retry.
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->method( 'getAllowed' )->willReturnOnConsecutiveCalls(
			$this->throwException( new ApiException( 'Service Unavailable', 503 ) ),
			$this->throwException( new Exception( 'network down' ) )
		);
		$client = $this->clientWith( $api );

		( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods();
		$GLOBALS['monei_test_now'] += 30;
		( new PaymentMethodsRepository( self::ACCOUNT_ID, $client ) )->getPaymentMethods();

		$this->assertArrayNotHasKey( PaymentMethodsRepository::BACKOFF_OPTION, $GLOBALS['monei_test_options'] );
	}

	public function test_checkout_during_the_hold_still_gets_the_last_good_answer() {
		// The hold changes only whether the API is asked. What the checkout sees must
		// equal a failed lookup: the last good answer while it lives, nothing after.
		$GLOBALS['monei_test_options'][ PaymentMethodsRepository::BACKOFF_OPTION ] = array(
			'until' => $GLOBALS['monei_test_now'] + HOUR_IN_SECONDS,
			'delay' => HOUR_IN_SECONDS,
		);
		$GLOBALS['monei_test_options'][ PaymentMethodsRepository::CACHE_OPTION ]   = array(
			md5( self::ACCOUNT_ID ) => array(
				'data'         => json_decode( self::API_BODY, true ),
				'fresh_until'  => $GLOBALS['monei_test_now'],
				'usable_until' => $GLOBALS['monei_test_now'] + 1,
			),
		);
		$api = $this->createMock( PaymentMethodsApi::class );
		$api->expects( $this->never() )->method( 'getAllowed' );

		$repository = new PaymentMethodsRepository( self::ACCOUNT_ID, $this->clientWith( $api ) );

		$this->assertSame( array( 'card', 'bizum', 'applePay' ), $repository->getPaymentMethods()['paymentMethods'] );
	}

	/**
	 * @param PaymentMethodsApi&MockObject $api
	 */
	private function clientWith( $api ): MoneiClient {
		// The real constructor builds a Guzzle stack and would reach the network.
		$client                 = $this->createMock( MoneiClient::class );
		$client->paymentMethods = $api;
		return $client;
	}
}
