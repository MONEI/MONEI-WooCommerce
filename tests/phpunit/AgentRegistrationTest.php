<?php

namespace Monei\Tests;

use Monei\Services\agent\AgentRegistration;
use Monei\Services\agent\AgentLock;
use Monei\Services\agent\AgentSignature;
use Monei\Services\ApiKeyService;
use Monei\Services\sdk\MoneiSdkClientFactory;
use PHPUnit\Framework\TestCase;

class AgentRegistrationTest extends TestCase {
	private MemoryOptionStore $options;
	private AgentRegistration $registration;
	private AgentLock $lock;
	private array $responses;
	private array $requests;
	private int $scheduled;
	private const SECRET = 'mksec_agent_shop_contract_test';
	private const SHOP   = '00000000-0000-4000-8000-000000000001';
	private const TIME   = 1796040000;

	protected function setUp(): void {
		$this->options   = new MemoryOptionStore();
		$this->responses = array();
		$this->requests  = array();
		$this->scheduled = 0;
		$this->lock = $this->createMock( AgentLock::class );
		$this->lock->method( 'run' )->willReturnCallback( fn( $name, $work ) => $work() );
		$GLOBALS['agent_fixture_transients'] = array();
		$GLOBALS['agent_fixture_ajax']       = false;
		foreach ( array( 'live', 'test' ) as $mode ) {
			$this->options->set( "monei_{$mode}_apikey", "mk_{$mode}" );
			$this->options->set( "monei_{$mode}_signing_secret", self::SECRET );
		}
		$this->registration = new AgentRegistration(
			$this->options,
			function ( $path, $args ) {
				$this->requests[] = array( $path, $args );
				$response = array_shift( $this->responses );
				return is_callable( $response ) ? $response() : $response;
			},
			fn() => 'https://store.example/shop/path/',
			function () {
				++$this->scheduled;
			},
			$this->lock
		);
	}

	public function test_public_availability_404_hides_the_toggle_and_reconnect_prompt(): void {
		$this->responses[] = array(
			'status' => 404,
			'body'   => array(),
		);
		$this->assertFalse( $this->registration->is_available() );
		$this->assertSame( array( array( '/agent-shops/availability', array( 'method' => 'GET' ) ) ), $this->requests );
	}

	public function test_connect_key_rotation_retries_each_failed_mode_and_keeps_the_registered_signing_key_during_retries(): void {
		$this->responses[] = $this->response( 200, true );
		$this->registration->set_enabled( true );

		$this->options->set( 'monei_test_apikey', 'mk_test_new' );
		$this->options->set( 'monei_test_signing_secret', 'new-test-secret' );
		$this->options->set( 'monei_live_apikey', 'mk_live_new' );
		$this->responses = array( $this->response( 503 ), $this->response( 200, true ) );
		$this->registration->after_switch( 'test' );
		$this->registration->after_switch( 'live' );
		$this->assertSame( self::SECRET, $this->registration->signing_secret( 'test' ) );
		$this->assertSame( 1, $this->scheduled );

		$this->responses = array( $this->response( 503 ), $this->response( 200, true ) );
		$this->registration->retry_on_admin_load(); // Admin page load.
		$this->assertSame( 2, $this->scheduled );
		$this->registration->retry_on_admin_load();
		$this->assertSame( 2, $this->scheduled );
		$this->assertSame( 60, $GLOBALS['agent_fixture_transients']['monei_agent_admin_retry']['ttl'] );
		$this->assertSame( self::SECRET, $this->registration->signing_secret( 'test' ) );
		$this->registration->retry(); // WP cron.
		$this->registration->retry();
		$this->assertSame( 'new-test-secret', $this->registration->signing_secret( 'test' ) );
		$this->assertSame( self::SHOP, $this->registration->state( 'test' )['agentShopId'] );
		$this->assertSame(
			array( 'mk_test', 'mk_test_new', 'mk_live_new', 'mk_test_new', 'mk_test_new' ),
			array_map( fn( $request ) => $request[1]['headers']['Authorization'], $this->requests )
		);
		$this->assert_put( 0, 'mk_test', true );
	}

	public function test_an_old_enable_response_cannot_leave_monei_signing_with_a_retired_key_after_rotation(): void {
		$this->responses = array(
			function () {
				$this->options->set( 'monei_test_apikey', 'mk_test_new' );
				$this->options->set( 'monei_test_signing_secret', 'new-test-secret' );
				$this->registration->after_switch( 'test' );
				return $this->response( 200, true );
			},
			$this->response( 200, true ),
			$this->response( 503 ),
			$this->response( 200, true ),
		);

		$this->registration->set_enabled( true );
		$this->assertCount( 3, $this->requests );
		$this->assert_put( 2, 'mk_test_new', true );
		$this->assertSame( 1, $this->scheduled );
		$this->registration->retry();
		$this->assert_put( 3, 'mk_test_new', true );
		$this->assertSame( 'new-test-secret', $this->registration->signing_secret( 'test' ) );
	}

	/** @dataProvider rejected_statuses */
	public function test_rejected_registration_requires_reconnect( int $status ): void {
		$this->responses[] = $this->response( $status );
		$this->registration->set_enabled( true );
		$this->assertTrue( $this->registration->needs_reconnect() );
		$this->registration->retry_on_admin_load();
		$this->registration->retry();
		$this->assertSame( 0, $this->scheduled );
		$this->assertCount( 1, $this->requests );
	}

	public function rejected_statuses(): array {
		return array( array( 401 ), array( 403 ) );
	}

	public function test_toggle_off_and_disconnect_deregister_all_affected_modes_with_their_own_keys(): void {
		$this->responses = array( $this->response( 200, true ), $this->response( 200, true ), $this->response( 200 ), $this->response( 200 ) );
		$this->registration->set_enabled( true );
		$this->registration->after_switch( 'live' );
		$this->registration->set_enabled( false );
		$this->assert_put( 2, 'mk_test', false );
		$this->assert_put( 3, 'mk_live', false );
		$this->assertFalse( $this->registration->is_enabled() );

		$this->responses = array( $this->response( 200, true ), $this->response( 200, true ), $this->response( 503 ), $this->response( 200 ) );
		$this->registration->set_enabled( true );
		$this->registration->after_switch( 'live' );
		$disabled = $this->registration->disconnect(
			array(
				'test' => 'mk_test',
				'live' => 'mk_live',
			)
		);
		$this->assert_put( 6, 'mk_test', false );
		$this->assert_put( 7, 'mk_live', false );
		$this->assertFalse( $disabled );
		$this->registration->retry();
		$this->assertCount( 8, $this->requests );
		$this->assertSame( 0, $this->scheduled );
		foreach ( array( 'test', 'live' ) as $mode ) {
			$this->assertSame( array(), $this->registration->state( $mode ) );
			$this->assertSame( '', $this->registration->signing_secret( $mode ) );
		}
	}

	public function test_availability_is_cached_for_an_hour_and_an_explicit_refresh_fetches_fresh_status(): void {
		$this->responses = array( $this->response( 404 ), $this->response( 200 ) );
		$this->assertFalse( $this->registration->is_available() );
		$this->assertSame( 3600, $GLOBALS['agent_fixture_transients']['monei_agent_availability']['ttl'] );
		$cached = new AgentRegistration( $this->options, fn() => $this->fail( 'Availability should use the transient.' ), 'home_url', fn() => null, $this->lock );
		$this->assertFalse( $cached->is_available() );
		$this->registration->clear_availability();
		$this->assertTrue( $this->registration->is_available() );
		$this->assertCount( 2, $this->requests );
	}

	public function test_heartbeat_cannot_retry_registration_but_cron_can_retry_a_transport_failure(): void {
		$this->responses = array( $this->response( 0 ), $this->response( 200, true ) );
		$this->registration->set_enabled( true );
		$GLOBALS['agent_fixture_ajax'] = true;
		$this->registration->retry_on_admin_load();
		$this->assertCount( 1, $this->requests );
		$this->registration->retry();
		$this->assertTrue( $this->registration->is_registered( 'test' ) );
		$this->assertCount( 2, $this->requests );
	}

	/** @dataProvider final_registration_failures */
	public function test_a_final_registration_error_stays_visible_without_admin_or_cron_retries( int $status ): void {
		$this->responses[] = $this->response( $status );
		$this->registration->set_enabled( true );
		$this->registration->retry_on_admin_load();
		$this->registration->retry();
		$this->registration->set_enabled( true );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 0, $this->scheduled );
		$this->assertCount( 1, $this->registration->errors() );
	}

	public function final_registration_failures(): array {
		return array( array( 400 ), array( 409 ) );
	}

	public function test_replacing_a_connected_key_deregisters_with_the_old_key_and_purges_its_registration(): void {
		$this->responses = array( $this->response( 200, true ), $this->response( 503 ) );
		$this->registration->set_enabled( true );
		$this->options->set( 'monei_test_apikey', 'pk_manual' );
		$this->assertFalse( $this->registration->retire_mode( 'test', 'mk_test', true ) );
		$this->assert_put( 1, 'mk_test', false );
		$this->assertFalse( $this->registration->is_registered( 'test' ) );
		$this->assertSame( array( 'httpStatus' => 401 ), $this->registration->state( 'test' ) );
		$this->assertTrue( $this->registration->needs_reconnect() );
		$this->assertSame( 0, $this->scheduled );
	}

	public function test_opt_out_does_not_depend_on_availability_and_retries_deregistration(): void {
		$this->responses = array( $this->response( 200, true ), $this->response( 503 ), $this->response( 200 ) );
		$this->registration->set_enabled( true );
		$this->registration->save_toggle( false );
		$this->assertFalse( $this->registration->is_enabled() );
		$this->assertSame( 1, $this->scheduled );
		$this->assert_put( 1, 'mk_test', false );
		$this->registration->retry();
		$this->assert_put( 2, 'mk_test', false );
	}

	public function test_an_availability_outage_reports_that_turning_on_agent_sales_was_rejected(): void {
		$this->responses[] = $this->response( 503 );
		$this->assertFalse( $this->registration->save_toggle( true ) );
		$this->assertFalse( $this->registration->is_enabled() );
		$this->assertSame( array( array( '/agent-shops/availability', array( 'method' => 'GET' ) ) ), $this->requests );
	}

	public function test_a_late_disable_cannot_leave_the_reenabled_profile_off(): void {
		$this->responses = array(
			$this->response( 200, true ),
			function () {
				$this->registration->set_enabled( true );
				return $this->response( 200 );
			},
			$this->response( 200, true ),
			$this->response( 200, true ),
		);

		$this->registration->set_enabled( true );
		$this->registration->set_enabled( false );
		$this->assertCount( 4, $this->requests );
		$this->assert_put( 3, 'mk_test', true );
		$this->assertTrue( $this->registration->is_registered( 'test' ) );
	}

	public function test_reenabling_sales_in_test_mode_retires_a_stale_live_disable_retry(): void {
		$this->responses = array(
			$this->response( 200, true ),
			$this->response( 200, true ),
			$this->response( 200 ),
			$this->response( 503 ),
			$this->response( 200, true ),
			$this->response( 200, true ),
		);
		$this->registration->set_enabled( true );
		$this->registration->after_switch( 'live' );
		$this->registration->set_enabled( false );
		$this->assertSame( false, $this->registration->state( 'live' )['pending'] );

		$this->registration->set_enabled( true );
		$this->registration->retry();
		$this->assertArrayNotHasKey( 'pending', $this->registration->state( 'live' ) );
		$this->assertSame( self::SHOP, $this->registration->state( 'live' )['agentShopId'] );
		$this->assertCount( 5, $this->requests );

		// Bug: the dropped 503 disable may have reached MONEI, yet live reads registered and the switch sends nothing.
		$this->options->set( 'monei_apikey_mode', 'live' );
		$this->registration->set_enabled( true );
		$this->assertCount( 6, $this->requests );
		$this->assert_put( 5, 'mk_live', true );
		$this->assertTrue( $this->registration->is_registered( 'live' ) );
	}

	/**
	 * Bug: the live disable answers after the toggle came back on in test mode, so live reads registered while MONEI
	 * has it off, and the switch to live sends nothing.
	 */
	public function test_a_late_disable_of_the_other_mode_is_registered_again_on_the_switch(): void {
		$this->responses = array(
			$this->response( 200, true ),
			$this->response( 200, true ),
			$this->response( 200 ),
			function () {
				$this->registration->set_enabled( true );
				return $this->response( 200 );
			},
			$this->response( 200, true ),
			$this->response( 200, true ),
		);
		$this->registration->set_enabled( true );
		$this->registration->after_switch( 'live' );
		$this->registration->set_enabled( false );
		$this->assertCount( 5, $this->requests );

		$this->options->set( 'monei_apikey_mode', 'live' );
		$this->registration->set_enabled( true );
		$this->assertCount( 6, $this->requests );
		$this->assert_put( 5, 'mk_live', true );
		$this->assertTrue( $this->registration->is_registered( 'live' ) );
	}

	/**
	 * Bug: the live disable answers after a reconnect registered live with a new key, so MONEI has live off while
	 * the shop reads it registered, and the switch to live sends nothing.
	 */
	public function test_a_late_disable_of_the_other_mode_also_marks_its_newer_registration(): void {
		$this->late_disable_after_live_reconnect( array( $this->response( 200, true ) ) );

		$this->options->set( 'monei_apikey_mode', 'live' );
		$this->registration->set_enabled( true );
		$this->assertCount( 7, $this->requests );
		$this->assert_put( 6, 'mk_live_new', true );
		$this->assertTrue( $this->registration->is_registered( 'live' ) );
	}

	/**
	 * Bug: the newer live registration may have reached MONEI after the late disable, yet the mark reads it
	 * unregistered, so turning sales off sends no disable for live and its AgentShop stays on.
	 */
	public function test_turning_sales_off_still_disables_a_mode_marked_by_a_late_disable(): void {
		$this->late_disable_after_live_reconnect( array( $this->response( 200 ), $this->response( 200 ) ) );

		$this->registration->set_enabled( false );
		$this->assertCount( 8, $this->requests );
		$this->assert_put( 6, 'mk_test', false );
		$this->assert_put( 7, 'mk_live_new', false );
	}

	/**
	 * Test and live registered, then the toggle goes off. While the live disable is in flight, the toggle comes
	 * back on and a reconnect registers live with a new key; then the disable answers 200.
	 */
	private function late_disable_after_live_reconnect( array $next ): void {
		$this->responses = array_merge(
			array(
				$this->response( 200, true ),
				$this->response( 200, true ),
				$this->response( 200 ),
				function () {
					$this->registration->set_enabled( true );
					$this->options->set( 'monei_live_apikey', 'mk_live_new' );
					$this->registration->after_switch( 'live' );
					return $this->response( 200 );
				},
				$this->response( 200, true ),
				$this->response( 200, true ),
			),
			$next
		);
		$this->registration->set_enabled( true );
		$this->registration->after_switch( 'live' );
		$this->registration->set_enabled( false );
		$this->assertCount( 6, $this->requests );
		$this->assert_put( 5, 'mk_live_new', true );
	}

	public function test_rate_limiting_does_not_permanently_stop_registration(): void {
		$this->responses = array( $this->response( 429 ), $this->response( 200, true ) );
		$this->registration->set_enabled( true );
		$this->assertSame( 1, $this->scheduled );
		$this->registration->retry();
		$this->assertTrue( $this->registration->is_registered( 'test' ) );
	}

	public function test_disconnect_cannot_restore_a_secret_from_a_late_enable_response(): void {
		$this->late_enable_after_disconnect( $this->response( 200, true ), $this->response( 200 ) );
		$this->assertSame( array(), $this->registration->state( 'test' ) );
		$this->assertSame( '', $this->registration->signing_secret( 'test' ) );
		$this->assertFalse( $this->registration->is_enabled() );
		$this->assert_put( 1, 'mk_test', false );
	}

	public function test_a_malformed_late_enable_response_can_still_require_a_remote_disable(): void {
		$this->late_enable_after_disconnect( array( 'status' => 200, 'body' => array() ), $this->response( 200 ) );
		$this->assert_put( 1, 'mk_test', false );
		$this->assertFalse( $this->registration->take_disable_warning() );
	}

	public function test_a_failed_late_disable_leaves_a_revocation_warning_without_retaining_credentials(): void {
		$this->late_enable_after_disconnect( $this->response( 200, true ), $this->response( 503 ) );
		$this->assert_put( 1, 'mk_test', false );
		$this->assertSame( array(), $this->registration->state( 'test' ) );
		$this->assertSame( '', $this->registration->signing_secret( 'test' ) );
		$this->assertSame( '', $this->options->get( 'monei_test_apikey' ) );
		$this->assertTrue( $this->registration->take_disable_warning() );
		$this->assertFalse( $this->registration->take_disable_warning() );
		$this->registration->retry();
		$this->assertCount( 2, $this->requests );
	}

	private function late_enable_after_disconnect( array $enable, array $disable ): void {
		$this->responses = array(
			function () use ( $enable ) {
				$this->assertTrue( $this->registration->disconnect( array( 'test' => 'mk_test' ) ) );
				$this->options->delete( 'monei_test_apikey' );
				return $enable;
			},
			$disable,
		);
		$this->registration->set_enabled( true );
	}

	public function test_switching_to_a_previously_disabled_mode_registers_it_when_the_toggle_is_already_on(): void {
		$this->responses = array(
			$this->response( 200, true ),
			$this->response( 200 ),
			$this->response( 200, true ),
			$this->response( 200, true ),
		);
		$this->registration->set_enabled( true );
		$this->registration->set_enabled( false );
		$this->options->set( 'monei_apikey_mode', 'live' );
		$this->registration->set_enabled( true );
		$this->options->set( 'monei_apikey_mode', 'test' );
		$this->registration->set_enabled( true );
		$this->assert_put( 3, 'mk_test', true );
		$this->assertTrue( $this->registration->is_registered( 'test' ) );
	}

	public function test_toggling_off_never_copies_the_signing_secret_even_when_deregistration_fails(): void {
		$this->responses = array( $this->response( 200, true ), $this->response( 503 ), $this->response( 200 ) );
		$this->registration->set_enabled( true );
		$this->assertArrayHasKey( 'signingSecret', $this->registration->state( 'test' ) );
		$this->registration->set_enabled( false );
		$this->assertArrayNotHasKey( 'signingSecret', $this->registration->state( 'test' ) );
		$this->registration->retry();
		$this->assertArrayNotHasKey( 'signingSecret', $this->registration->state( 'test' ) );
		$this->assert_put( 2, 'mk_test', false );
	}

	public function test_sdk_accepts_the_exact_typescript_utf8_v2_vector(): void {
		$this->responses[] = $this->response( 200, true );
		$this->registration->set_enabled( true );
		$verifier  = new AgentSignature( $this->registration, fn() => self::TIME );
		$body      = '{"type":"agent.quote","mode":"test","agentShopId":"00000000-0000-4000-8000-000000000001","agentCheckoutId":"ucs_contract_test","lines":[{"id":"sku-café","quantity":1}],"currency":"EUR"}';
		$signature = 't=1796040000,v2=f65d31cc049dbc2628ef7cba521cd8218f9fbb2c0f68aeb4aba96e985a012106';
		$this->assertSame( 'sku-café', $verifier->verify( $body, $signature, 'agent.quote' )['lines'][0]['id'] );
		$this->assertNull( $verifier->verify( $body . "\n", $signature, 'agent.quote' ) );
	}

	public function test_dev_override_reaches_the_sdk_clients_for_probe_create_and_fetch(): void {
		$original = getenv( 'MONEI_API_ENVIRONMENT' );
		$api_keys = $this->createMock( ApiKeyService::class );
		$api_keys->method( 'get_api_key' )->willReturn( 'mk_test' );
		$api_keys->method( 'get_api_key_for_mode' )->willReturn( 'mk_live' );
		try {
			putenv( 'MONEI_API_ENVIRONMENT' );
			$factory = new MoneiSdkClientFactory( $api_keys );
			$this->assertSame( 'https://api.monei.com/v1', $factory->client_for_key( 'mk_probe' )->getConfig()->getHost() );
			putenv( 'MONEI_API_ENVIRONMENT=dev' );
			$factory = new MoneiSdkClientFactory( $api_keys );
			$this->assertSame( 'https://api.monei-dev.com/v1', $factory->client_for_key( 'mk_probe' )->getConfig()->getHost() );
			$this->assertSame( 'https://api.monei-dev.com/v1', $factory->get_client()->getConfig()->getHost() );
			$this->assertSame( 'https://api.monei-dev.com/v1', $factory->get_client_for_mode( 'live' )->getConfig()->getHost() );
		} finally {
			putenv( false === $original ? 'MONEI_API_ENVIRONMENT' : 'MONEI_API_ENVIRONMENT=' . $original );
		}
	}

	private function response( int $status, bool $enabled = false ): array {
		return array(
			'status' => $status,
			'body'   => 200 === $status ? array(
				'agentShopId' => self::SHOP,
				'profileUrl'  => 'https://api.monei.com/v1/agent-shops/' . self::SHOP . '/profile',
				'enabled'     => $enabled,
			) : array(),
		);
	}

	private function assert_put( int $index, string $key, bool $enabled ): void {
		list( $path, $args ) = $this->requests[ $index ];
		$this->assertSame( '/agent-shops/self', $path );
		$this->assertSame( 'PUT', $args['method'] );
		$this->assertSame( $key, $args['headers']['Authorization'] );
		$this->assertSame(
			array(
				'installPrefix' => '/shop/path',
				'enabled'       => $enabled,
			),
			json_decode( $args['body'], true )
		);
	}
}
