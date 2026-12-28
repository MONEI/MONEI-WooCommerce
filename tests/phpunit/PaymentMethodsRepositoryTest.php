<?php
/**
 * When the plugin asks MONEI for the payment methods, what it stores, and what the
 * checkout and the admin pages get when the answer is late, wrong or missing.
 *
 * The tests run the real SDK request and the real HTTP client. Only the network is a mock.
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

// The $autoload argument of every write.
$GLOBALS['monei_test_autoload'] = array();

function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['monei_test_autoload'][]             = $autoload;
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

// Clock, so a test can let a wait end without waiting for it.
$GLOBALS['monei_test_now'] = 1_700_000_000;

function time() {
	return $GLOBALS['monei_test_now'];
}

function microtime( $as_float = false ) {
	return (float) $GLOBALS['monei_test_now'];
}

namespace Monei\Tests;

use Monei\Configuration;
use Monei\Internal\GuzzleHttp\Exception\ConnectException;
use Monei\Internal\GuzzleHttp\Handler\MockHandler;
use Monei\Internal\GuzzleHttp\Psr7\Request;
use Monei\Internal\GuzzleHttp\Psr7\Response;
use Monei\MoneiClient;
use Monei\Repositories\PaymentMethodsRepository;
use Monei\Services\PaymentMethodsService;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WC_Monei_Logger;

// It has the logger that keeps its lines.
require_once __DIR__ . '/WordPressFixture.php';

class PaymentMethodsRepositoryTest extends TestCase {

	private const KEY       = 'pk_test_first';
	private const OTHER_KEY = 'pk_live_second';
	private const START     = 1_700_000_000;

	private const NO_ANSWER    = array(
		'result'         => PaymentMethodsRepository::NO_ANSWER,
		'paymentMethods' => array(),
	);
	private const KEY_REJECTED = array(
		'result'         => PaymentMethodsRepository::KEY_REJECTED,
		'paymentMethods' => array(),
	);
	private const NONE         = array(
		'result'         => PaymentMethodsRepository::NONE,
		'paymentMethods' => array(),
	);

	private MockHandler $network;

	/** Calls to MONEI. Counted here: the repository catches every error, so a mock cannot fail the test. */
	private int $calls;

	protected function setUp(): void {
		$GLOBALS['monei_test_options']        = array();
		$GLOBALS['monei_test_options_memory'] = array();
		$GLOBALS['monei_test_autoload']       = array();
		$GLOBALS['monei_test_now']            = self::START;
		$this->network                        = new MockHandler();
		$this->calls                          = 0;
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 );
		}
	}

	/**
	 * Bug: the call goes to the deprecated endpoint, describes one cart, sends no key, or waits for 35 s.
	 */
	public function test_the_request_asks_for_all_methods_of_the_key_with_short_timeouts() {
		$this->network->append( $this->methods( 'card' ) );

		$this->newRequest()->getPaymentMethods();

		$request = $this->network->getLastRequest();
		$options = $this->network->getLastOptions();
		$this->assertSame( 'GET', $request->getMethod() );
		$this->assertSame( '/v1/allowed-payment-methods', $request->getUri()->getPath() );
		$this->assertSame( '', $request->getUri()->getQuery() );
		$this->assertSame( self::KEY, $request->getHeaderLine( 'Authorization' ) );
		$this->assertSame( 5, $options['timeout'] );
		$this->assertSame( 3, $options['connect_timeout'] );
	}

	/**
	 * Bug: every page view calls MONEI, or a change in MONEI does not reach the checkout after the wait.
	 *
	 * @dataProvider waitsAfterTheFirstCall
	 */
	public function test_the_next_call_waits( callable $first, int $wait ) {
		$this->network->append( $first(), $this->methods( 'bizum' ) );
		$this->newRequest()->getPaymentMethods();

		$GLOBALS['monei_test_now'] += $wait - 1;
		$this->newRequest()->getPaymentMethods();
		$this->assertSame( 1, $this->calls );

		$GLOBALS['monei_test_now'] += 1;
		$this->assertSame( array( 'bizum' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 2, $this->calls );
	}

	public function waitsAfterTheFirstCall(): array {
		return array(
			'methods' => array( fn() => $this->methods( 'card' ), 300 ),
			'none'    => array( fn() => new Response( 400 ), 300 ),
			'timeout' => array( fn() => $this->timeout(), 30 ),
			'401'     => array( fn() => new Response( 401 ), 3600 ),
			'403'     => array( fn() => new Response( 403 ), 3600 ),
		);
	}

	/**
	 * Bug: methods that the merchant turned off stay at the checkout for an hour.
	 *
	 * @dataProvider answersWithoutMethods
	 */
	public function test_no_method_on_in_monei_empties_the_list_at_once( Response $none ) {
		$this->network->append( $this->methods( 'card' ), $none );
		$this->newRequest()->getPaymentMethods();

		$GLOBALS['monei_test_now'] += 300;

		$this->assertSame( array(), $this->newRequest()->getPaymentMethods() );
		$this->assertSame( 2, $this->calls );
	}

	public function answersWithoutMethods(): array {
		return array(
			'400'                     => array( new Response( 400, array(), '{"message":"No payment methods"}' ) ),
			'200 with an empty array' => array( new Response( 200, array(), '{"paymentMethods":[],"metadata":{}}' ) ),
		);
	}

	/**
	 * Bug: an outage empties the checkout, a failure extends the hour, or a redirect becomes a second call.
	 *
	 * @dataProvider outages
	 */
	public function test_an_outage_keeps_the_last_list_for_one_hour( callable $failure ) {
		$this->network->append( $this->methods( 'card' ), $failure(), $this->methods( 'bizum' ) );
		$this->newRequest()->getPaymentMethods();

		$GLOBALS['monei_test_now'] = self::START + 300;
		$this->assertSame( array( 'card' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 2, $this->calls );

		$this->network->reset();
		$this->network->append( $failure() );
		$GLOBALS['monei_test_now'] = self::START + 3599;
		$this->assertSame( array( 'card' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 3, $this->calls );

		$GLOBALS['monei_test_now'] = self::START + 3600;
		$this->assertSame( array(), $this->newRequest()->getPaymentMethods() );
		$this->assertSame( 3, $this->calls );
	}

	public function outages(): array {
		return array(
			'timeout'                  => array( fn() => $this->timeout() ),
			'503'                      => array( fn() => new Response( 503 ) ),
			'200 with HTML'            => array( fn() => new Response( 200, array(), '<html>Maintenance</html>' ) ),
			'200 without a list'       => array( fn() => new Response( 200, array(), '{"paymentMethods":"card"}' ) ),
			'302 to a page that works' => array( fn() => new Response( 302, array( 'Location' => 'https://api.monei.com/v1/other' ) ) ),
		);
	}

	/**
	 * Bug: one wrong 401 hides the methods, or pauses the shop for longer than the list lives.
	 */
	public function test_a_rejected_key_keeps_a_usable_list_and_waits_five_minutes() {
		$this->network->append( $this->methods( 'card' ), new Response( 401 ), $this->methods( 'bizum' ) );
		$this->newRequest()->getPaymentMethods();

		$GLOBALS['monei_test_now'] += 300;
		$this->assertSame( array( 'card' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$GLOBALS['monei_test_now'] += 299;
		$this->assertSame( array( 'card' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 2, $this->calls );

		$GLOBALS['monei_test_now'] += 1;
		$this->assertSame( array( 'bizum' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 3, $this->calls );
	}

	/**
	 * Bug: the admin notice blames the key for an outage, stays after the key works, or calls MONEI on every admin page.
	 */
	public function test_is_key_rejected_reads_the_last_stored_result_only() {
		$this->network->append( new Response( 401 ), new Response( 503 ), $this->methods( 'card' ) );

		$this->newRequest()->getPaymentMethods();
		$GLOBALS['monei_test_now'] += 3600;
		$this->assertTrue( $this->newRequest()->isKeyRejected(), 'after a 401, with a due entry' );
		$this->assertFalse( $this->newRequest( self::OTHER_KEY )->isKeyRejected(), 'another key' );
		$this->assertFalse( $this->newRequest( '' )->isKeyRejected(), 'no key' );
		$this->assertSame( 1, $this->calls );

		$this->newRequest()->getPaymentMethods();
		$this->assertFalse( $this->newRequest()->isKeyRejected(), 'after a 503' );

		$GLOBALS['monei_test_now'] += 30;
		$this->newRequest()->getPaymentMethods();
		$this->assertFalse( $this->newRequest()->isKeyRejected(), 'after a good answer' );
		$this->assertSame( 3, $this->calls );
	}

	/**
	 * Bug: a shop shows the methods of another account, or a new key waits for the pause of the old one.
	 */
	public function test_a_new_key_gets_neither_the_list_nor_the_pause_of_the_old_key() {
		// One object, as in a settings save: the key changes after the container built the repository.
		$key        = self::KEY;
		$repository = $this->repository(
			function () use ( &$key ) {
				return $key;
			}
		);
		$this->network->append( $this->methods( 'card' ), new Response( 401 ), $this->methods( 'bizum' ) );

		$this->assertSame( array( 'card' ), $repository->getPaymentMethods()['paymentMethods'] );
		$key = self::OTHER_KEY;
		$this->assertSame( array(), $repository->getPaymentMethods() );
		$key = 'pk_live_third';
		$this->assertSame( array( 'bizum' ), $repository->getPaymentMethods()['paymentMethods'] );
	}

	/**
	 * Bug: a new install calls MONEI with an empty key.
	 */
	public function test_without_a_key_nothing_is_called_or_stored() {
		$repository = $this->newRequest( '' );

		$this->assertSame( array(), $repository->getPaymentMethods() );
		$this->assertSame( self::NO_ANSWER, $repository->refresh() );
		$this->assertSame( self::NO_ANSWER, $repository->refreshAfterSave() );
		$this->assertFalse( $repository->isKeyRejected() );
		$this->assertSame( 0, $this->calls );
		$this->assertSame( array(), $GLOBALS['monei_test_options'] );
	}

	/**
	 * Bug: an error of the plugin looks like an outage of MONEI and no log line tells them apart, or the line holds
	 * the message of the error, which can hold the key.
	 */
	public function test_a_failed_call_logs_the_class_and_the_code_of_the_error_only() {
		// @phpstan-ignore-next-line -- Only the logger of the tests has it.
		$records = &WC_Monei_Logger::$records;
		$records = array();
		$this->network->append( new RuntimeException( '"' . self::KEY . '" is not valid header value', 7 ) );

		$this->newRequest()->getPaymentMethods();

		$this->assertSame( array( array( WC_Monei_Logger::LEVEL_ERROR, '[MONEI] The payment methods call failed: RuntimeException 7' ) ), $records );
	}

	/**
	 * Bug: each gateway of a page waits for the timeout, or the wait counts from the start of a slow call.
	 */
	public function test_a_failed_call_is_not_repeated_in_the_request_or_in_the_next_30_seconds() {
		$this->network->append(
			function () {
				$GLOBALS['monei_test_now'] += 5;
				return $this->timeout();
			}
		);
		$repository = $this->newRequest();
		$repository->getPaymentMethods();
		$repository->getPaymentMethods();
		$this->assertSame( self::NO_ANSWER, $repository->refresh() );
		$this->assertSame( 1, $this->calls );

		$GLOBALS['monei_test_now'] += 29;
		$this->newRequest()->getPaymentMethods();
		$this->assertSame( 1, $this->calls );
	}

	/**
	 * Bug: the merchant reads an old answer, or the next checkout call waits for five minutes and not for one.
	 *
	 * @dataProvider refreshMethods
	 */
	public function test_a_refresh_skips_a_fresh_list( string $refresh ) {
		$this->network->append( $this->methods( 'card' ), $this->methods( 'card', 'bizum' ), $this->methods( 'paypal' ) );
		$this->newRequest()->getPaymentMethods();

		$repository = $this->newRequest();
		$repository->getPaymentMethods();
		$this->assertSame( $this->answer( 'card', 'bizum' ), $repository->$refresh() );
		$this->assertSame( 2, $this->calls );

		$this->assertTheNextCallIsDueAfter60Seconds( array( 'card', 'bizum' ), array( 'paypal' ) );
	}

	/**
	 * Bug: a merchant who corrected the account in MONEI waits for the end of the pause.
	 *
	 * @dataProvider refreshMethods
	 */
	public function test_a_refresh_skips_the_pause( string $refresh ) {
		$this->network->append( new Response( 401 ), $this->methods( 'card' ), $this->methods( 'paypal' ) );
		$this->newRequest()->getPaymentMethods();

		$this->assertSame( $this->answer( 'card' ), $this->newRequest()->$refresh() );
		$this->assertSame( 2, $this->calls );

		$this->assertTheNextCallIsDueAfter60Seconds( array( 'card' ), array( 'paypal' ) );
	}

	public function refreshMethods(): array {
		return array(
			'refresh'          => array( 'refresh' ),
			'refreshAfterSave' => array( 'refreshAfterSave' ),
		);
	}

	/**
	 * Bug: one admin page calls twice, or the wait stays at five minutes.
	 */
	public function test_a_refresh_uses_the_answer_that_this_request_already_has() {
		$this->network->append( $this->methods( 'card' ), $this->methods( 'paypal' ) );
		$repository = $this->newRequest();
		$repository->getPaymentMethods();

		$this->assertSame( $this->answer( 'card' ), $repository->refresh() );
		$this->assertSame( 1, $this->calls );

		$this->assertTheNextCallIsDueAfter60Seconds( array( 'card' ), array( 'paypal' ) );
	}

	/**
	 * Bug: the check of a new key writes into the entry of the key that the shop uses.
	 */
	public function test_a_refresh_with_another_key_leaves_the_stored_key_alone() {
		$this->network->append( $this->methods( 'card' ), $this->methods( 'bizum' ) );
		$this->newRequest()->getPaymentMethods();

		$this->assertSame( $this->answer( 'bizum' ), $this->newRequest()->refresh( self::OTHER_KEY ) );

		$this->assertSame( self::OTHER_KEY, $this->network->getLastRequest()->getHeaderLine( 'Authorization' ) );
		$this->assertSame( array( 'card' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( array( 'bizum' ), $this->newRequest( self::OTHER_KEY )->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 2, $this->calls );
	}

	/**
	 * Bug: an admin who opens a settings page in an outage changes the checkout or starts a pause.
	 *
	 * @dataProvider failedRefreshes
	 */
	public function test_a_failed_refresh_changes_nothing( callable $failure, array $answer ) {
		$this->network->append( $this->methods( 'card' ), $failure() );
		$this->newRequest()->getPaymentMethods();
		$stored = $GLOBALS['monei_test_options'];

		$this->assertSame( $answer, $this->newRequest()->refresh() );

		$this->assertSame( 2, $this->calls );
		$this->assertSame( $stored, $GLOBALS['monei_test_options'] );
	}

	/**
	 * Bug: after a save in an outage the checkout loses its methods, or keeps the old list for the rest of the wait.
	 *
	 * @dataProvider failedRefreshes
	 */
	public function test_a_failed_refresh_after_a_save_keeps_the_list_and_ends_the_wait( callable $failure, array $answer ) {
		$this->network->append( $this->methods( 'card' ), $failure(), $this->timeout() );
		$this->newRequest()->getPaymentMethods();

		$repository = $this->newRequest();
		$this->assertSame( $answer, $repository->refreshAfterSave() );
		// A gateway on the same page reads the list: this must not store the failure or start a wait.
		$this->assertSame( array( 'card' ), $repository->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 2, $this->calls );

		$this->assertSame( array( 'card' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 3, $this->calls );
	}

	public function failedRefreshes(): array {
		return array(
			'timeout' => array( fn() => $this->timeout(), self::NO_ANSWER ),
			'401'     => array( fn() => new Response( 401 ), self::KEY_REJECTED ),
		);
	}

	/**
	 * Bug: a slow old answer brings back a method that is off, or a late 400 hides all methods.
	 *
	 * @dataProvider slowAnswers
	 */
	public function test_a_slow_answer_does_not_replace_a_newer_one( callable $slow, callable $newer, array $methods, array $answer ) {
		$this->network->append(
			function () use ( $slow ) {
				$GLOBALS['monei_test_now'] += 1;
				$this->inAnotherRequest( fn() => $this->newRequest()->refresh() );
				// A failed save makes the entry due, so the next checkout stores its own failure.
				$this->inAnotherRequest( fn() => $this->newRequest()->refreshAfterSave() );
				$this->inAnotherRequest( fn() => $this->newRequest()->getPaymentMethods() );
				return $slow();
			},
			$newer(),
			$this->timeout(),
			new Response( 401 )
		);
		$repository = $this->newRequest();

		$first  = $repository->getPaymentMethods()['paymentMethods'] ?? array();
		$second = $repository->getPaymentMethods()['paymentMethods'] ?? array();

		$this->assertSame( 4, $this->calls );
		$this->assertSame( $methods, $first );
		$this->assertSame( $methods, $second );
		$this->assertSame( $answer, $repository->refresh() );
		$this->assertTrue( $this->newRequest()->isKeyRejected(), 'The failure must be the last stored result, else this test proves less.' );
		$this->assertSame( $methods, $this->newRequest()->getPaymentMethods()['paymentMethods'] ?? array() );
		$this->assertSame( 4, $this->calls );
	}

	public function slowAnswers(): array {
		return array(
			'a slow list, a newer none' => array( fn() => $this->methods( 'card' ), fn() => new Response( 400 ), array(), self::NONE ),
			'a slow none, a newer list' => array( fn() => new Response( 400 ), fn() => $this->methods( 'bizum' ), array( 'bizum' ), $this->answer( 'bizum' ) ),
		);
	}

	/**
	 * Bug: a late timeout ends the wait of a good answer or hides it. WordPress remembers in different places that
	 * an option is missing and what it holds, so both starts matter.
	 *
	 * @dataProvider slowFailures
	 */
	public function test_a_slow_failure_does_not_change_a_newer_answer( bool $has_expired_entry, string $method ) {
		if ( $has_expired_entry ) {
			$this->network->append( $this->methods( 'paypal' ) );
			$this->newRequest()->getPaymentMethods();
			$GLOBALS['monei_test_now'] += 3600;
		}
		$this->calls = 0;
		$stored      = null;
		$this->network->append(
			function () use ( &$stored ) {
				$GLOBALS['monei_test_now'] += 1;
				$this->inAnotherRequest( fn() => $this->newRequest()->getPaymentMethods() );
				$stored = $GLOBALS['monei_test_options'];
				return $this->timeout();
			},
			$this->methods( 'card' )
		);
		$repository = $this->newRequest();
		$repository->isKeyRejected(); // Loads the option into the memory of this request.

		$repository->$method();

		$this->assertSame( 2, $this->calls );
		$this->assertCount( 1, $stored );
		$this->assertSame( $stored, $GLOBALS['monei_test_options'] );
		$this->assertSame( array( 'card' ), $repository->getPaymentMethods()['paymentMethods'] );
	}

	public function slowFailures(): array {
		return array(
			'checkout, no option yet' => array( false, 'getPaymentMethods' ),
			'checkout, expired entry' => array( true, 'getPaymentMethods' ),
			'save, no option yet'     => array( false, 'refreshAfterSave' ),
		);
	}

	/**
	 * Bug: one wrong 401 hides MONEI for an hour although a good answer arrived after it.
	 */
	public function test_a_good_answer_is_stored_although_a_later_call_was_rejected() {
		$this->network->append(
			function () {
				$GLOBALS['monei_test_now'] += 1;
				$this->inAnotherRequest( fn() => $this->newRequest()->getPaymentMethods() );
				return $this->methods( 'card' );
			},
			new Response( 401 )
		);

		$this->newRequest()->getPaymentMethods();

		$this->assertSame( array( 'card' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertFalse( $this->newRequest()->isKeyRejected() );
		$this->assertSame( 2, $this->calls );
	}

	/**
	 * Bug: every buyer waits while one request calls, or a request that died blocks the refresh for good.
	 */
	public function test_one_request_calls_and_the_others_use_the_stored_list_for_30_seconds() {
		$seen = array();
		$this->network->append(
			$this->methods( 'card' ),
			// The checks run inside the call: after it, its own answer replaces the claim.
			function () use ( &$seen ) {
				foreach ( array( 0, 29, 1 ) as $seconds ) {
					$GLOBALS['monei_test_now'] += $seconds;
					$methods                    = $this->inAnotherRequest( fn() => $this->newRequest()->getPaymentMethods()['paymentMethods'] );
					$seen[]                     = array( $methods, $this->calls );
				}
				return $this->timeout();
			},
			$this->methods( 'bizum' )
		);
		$this->newRequest()->getPaymentMethods();
		$GLOBALS['monei_test_now'] += 300;

		$this->newRequest()->getPaymentMethods();

		$this->assertSame(
			array(
				array( array( 'card' ), 2 ),
				array( array( 'card' ), 2 ),
				array( array( 'bizum' ), 3 ),
			),
			$seen
		);
	}

	/**
	 * Bug: buyers who arrive together all call, because each one trusts the entry that WordPress loaded before the claim.
	 */
	public function test_a_request_sees_a_claim_made_after_it_loaded_the_entry() {
		$this->network->append( $this->methods( 'card' ), $this->methods( 'bizum' ) );
		$this->newRequest()->getPaymentMethods();
		$GLOBALS['monei_test_now'] += 300;
		$repository                 = $this->newRequest();
		$repository->isKeyRejected(); // Loads the due entry into the memory of this request.
		$GLOBALS['monei_test_options'][ self::optionName() ]['next_call'] = $GLOBALS['monei_test_now'] + 30;

		$this->assertSame( array( 'card' ), $repository->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 1, $this->calls );
	}

	/**
	 * Bug: one new MONEI method that the SDK does not know removes all methods from the shop.
	 */
	public function test_an_unknown_method_does_not_remove_the_known_ones() {
		$this->network->append( $this->methods( 'card', 'methodOfTheFuture' ) );

		$this->assertContains( 'card', $this->newRequest()->getPaymentMethods()['paymentMethods'] );
	}

	/**
	 * Bug: a broken entry is a fatal error at the checkout, or an entry from the future refuses every later answer.
	 *
	 * @dataProvider brokenEntries
	 * @param mixed $entry
	 */
	public function test_a_broken_entry_is_no_entry( $entry ) {
		$GLOBALS['monei_test_options'][ self::optionName() ] = $entry;
		$this->network->append( $this->methods( 'bizum' ) );

		$this->assertSame( array( 'bizum' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( array( 'bizum' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 1, $this->calls );
	}

	public function brokenEntries(): array {
		return array(
			'not an array'          => array( 'broken' ),
			'a missing key'         => array( array_diff_key( self::freshEntry(), array( 'answer_at' => 0 ) ) ),
			'a list of strings'     => array( array( 'list' => array( 'card' ) ) + self::freshEntry() ),
			'a time that is text'   => array( array( 'next_call' => 'tomorrow' ) + self::freshEntry() ),
			'started in the future' => array( array( 'started_at' => self::START + 61.0 ) + self::freshEntry() ),
		);
	}

	/**
	 * The control of the test above: the same entry without a fault is used.
	 */
	public function test_a_complete_entry_is_used() {
		$GLOBALS['monei_test_options'][ self::optionName() ] = self::freshEntry();

		$this->assertSame( array( 'card' ), $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( 0, $this->calls );
	}

	/**
	 * Bug: metadata of an unexpected type is a fatal error at the checkout.
	 */
	public function test_the_service_ignores_metadata_of_the_wrong_type() {
		$this->network->append(
			new Response( 200, array(), '{"paymentMethods":["card","bizum"],"metadata":{"card":{"brands":[["visa"],"Mastercard"],"countries":"ES"},"bizum":{"countries":["ES"]}}}' )
		);
		$service = new PaymentMethodsService( $this->newRequest() );

		$this->assertSame( array( 'mastercard' ), $service->getCardBrands() );
		$this->assertNull( $service->getMethodAvailability( 'monei' )['countries'] );
		$this->assertSame( array( 'ES' ), $service->getMethodAvailability( 'monei_bizum' )['countries'] );
	}

	/**
	 * Bug: the database holds the API key, or an autoloaded option comes back from the memory of WordPress, so the
	 * claim and the order of the answers fail in a real shop.
	 */
	public function test_no_write_holds_the_key_or_autoloads() {
		$this->network->append( $this->methods( 'card' ), new Response( 401 ), $this->timeout() );
		$this->newRequest()->refresh();
		$GLOBALS['monei_test_now'] += 60;
		$this->newRequest()->getPaymentMethods();
		$this->newRequest()->refreshAfterSave();

		// The answer, the claim, the failure and the end of the wait.
		$this->assertSame( array( false, false, false, false ), $GLOBALS['monei_test_autoload'] );
		$this->assertStringNotContainsString( self::KEY, serialize( $GLOBALS['monei_test_options'] ) );
	}

	/**
	 * Bug: the list of a replaced key stays in the database, or a key that only moved to the other mode loses its list.
	 */
	public function test_forget_deletes_only_the_keys_that_the_shop_no_longer_uses() {
		$this->network->append( $this->methods( 'card' ), $this->methods( 'bizum' ) );
		$this->newRequest()->getPaymentMethods();
		$this->newRequest( self::OTHER_KEY )->getPaymentMethods();

		PaymentMethodsRepository::forget(
			array(
				'live' => self::OTHER_KEY,
				'test' => self::KEY,
			),
			array(
				'live' => '',
				'test' => self::OTHER_KEY,
			)
		);

		$this->assertSame( array( self::optionName( self::OTHER_KEY ) ), array_keys( $GLOBALS['monei_test_options'] ) );
	}

	/**
	 * @param string[] $before
	 * @param string[] $after
	 */
	private function assertTheNextCallIsDueAfter60Seconds( array $before, array $after ): void {
		$calls = $this->calls;

		$GLOBALS['monei_test_now'] += 59;
		$this->assertSame( $before, $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( $calls, $this->calls );

		$GLOBALS['monei_test_now'] += 1;
		$this->assertSame( $after, $this->newRequest()->getPaymentMethods()['paymentMethods'] );
		$this->assertSame( $calls + 1, $this->calls );
	}

	/**
	 * The repository of a new request: no results of earlier calls, and nothing in the memory of WordPress.
	 */
	private function newRequest( string $api_key = self::KEY ): PaymentMethodsRepository {
		$GLOBALS['monei_test_options_memory'] = array();
		return $this->repository( fn() => $api_key );
	}

	private function repository( callable $api_key ): PaymentMethodsRepository {
		return new PaymentMethodsRepository(
			$api_key,
			fn( string $key ) => ( new MoneiClient( $key, new Configuration() ) )->paymentMethods,
			function ( $request, $options ) {
				++$this->calls;
				return ( $this->network )( $request, $options );
			}
		);
	}

	/**
	 * Run code as another request while this one waits for MONEI: each has its own memory of the options.
	 *
	 * @return mixed
	 */
	private function inAnotherRequest( callable $code ) {
		$memory = $GLOBALS['monei_test_options_memory'];
		try {
			return $code();
		} finally {
			$GLOBALS['monei_test_options_memory'] = $memory;
		}
	}

	private function methods( string ...$methods ): Response {
		return new Response( 200, array(), json_encode( array( 'paymentMethods' => $methods ) ) );
	}

	private function timeout(): ConnectException {
		return new ConnectException( 'timeout', new Request( 'GET', 'https://api.monei.com' ) );
	}

	private function answer( string ...$methods ): array {
		return array(
			'result'         => PaymentMethodsRepository::METHODS,
			'paymentMethods' => $methods,
		);
	}

	private static function optionName( string $api_key = self::KEY ): string {
		return 'monei_payment_methods_' . hash( 'sha256', $api_key );
	}

	private static function freshEntry(): array {
		return array(
			'list'       => array(
				'paymentMethods' => array( 'card' ),
				'metadata'       => array(),
			),
			'list_at'    => self::START,
			'result'     => PaymentMethodsRepository::METHODS,
			'started_at' => (float) self::START,
			'answer_at'  => (float) self::START,
			'next_call'  => self::START + 300,
		);
	}
}
