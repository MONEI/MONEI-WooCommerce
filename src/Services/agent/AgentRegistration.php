<?php

namespace Monei\Services\agent;

use Monei\Services\OptionStore;
use Monei\Services\sdk\MoneiSdkClientFactory;

class AgentRegistration {
	public const ENABLED_OPTION = 'monei_agent_enabled';
	public const RETRY_HOOK     = 'monei_agent_retry_registration';

	private const MODES = array( 'test', 'live' );

	private OptionStore $options;
	private ?bool $available = null;

	/** @var callable(string, array): array{status: int, body: array} */
	private $request;
	/** @var callable(): string */
	private $home;
	/** @var callable(): void */
	private $schedule;

	public function __construct( OptionStore $options, callable $request, callable $home, callable $schedule ) {
		$this->options  = $options;
		$this->request  = $request;
		$this->home     = $home;
		$this->schedule = $schedule;
	}

	public static function wordpress_request( string $path, array $args ): array {
		$response = wp_remote_request(
			MoneiSdkClientFactory::api_base_url() . $path,
			$args + array(
				'timeout'             => 4,
				'redirection'         => 0,
				'limit_response_size' => 8192,
				'user-agent'          => 'MONEI/WooCommerce/' . MONEI_VERSION,
			)
		);
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => (array) json_decode( wp_remote_retrieve_body( $response ), true ),
		);
	}

	public function is_available(): bool {
		if ( null === $this->available ) {
			$this->available = 200 === ( $this->request )( '/agent-shops/availability', array( 'method' => 'GET' ) )['status'];
		}
		return $this->available;
	}

	public function is_enabled(): bool {
		return 'yes' === $this->options->get( self::ENABLED_OPTION, 'no' );
	}

	public function mode(): string {
		return 'live' === $this->options->get( 'monei_apikey_mode', 'test' ) ? 'live' : 'test';
	}

	public function state( string $mode ): array {
		return (array) $this->options->get( "monei_agent_registration_{$mode}", array() );
	}

	public function set_enabled( bool $enabled ): void {
		$changed = $enabled !== $this->is_enabled();
		$this->options->set( self::ENABLED_OPTION, $enabled ? 'yes' : 'no', false );
		if ( $enabled ) {
			$mode  = $this->mode();
			$state = $this->state( $mode );
			if ( $changed || empty( $state['enabled'] ) ) {
				$this->sync( $mode, true );
			}
		} elseif ( $changed ) {
			foreach ( self::MODES as $mode ) {
				$state = $this->state( $mode );
				if ( ! empty( $state['enabled'] ) || isset( $state['pending'] ) ) {
					$this->sync( $mode, false );
				}
			}
		}
	}

	public function after_switch( string $mode ): void {
		if ( $this->is_enabled() ) {
			$this->sync( $mode, true );
		} elseif ( isset( $this->state( $mode )['pending'] ) ) {
			$this->sync( $mode, false );
		}
	}

	public function disconnect( array $keys ): void {
		$this->options->set( self::ENABLED_OPTION, 'no', false );
		foreach ( $keys as $mode => $key ) {
			$state = $this->state( $mode );
			if ( ! empty( $state['enabled'] ) || isset( $state['pending'] ) ) {
				$this->sync( $mode, false, 0 === strpos( $key, 'mk_' ) ? $key : null );
			}
		}
	}

	public function retry(): void {
		foreach ( self::MODES as $mode ) {
			$state = $this->state( $mode );
			if ( isset( $state['pending'] ) ) {
				$this->sync( $mode, $state['pending'] && $this->is_enabled(), $state['disconnectKey'] ?? null );
			}
		}
	}

	public function needs_reconnect(): bool {
		foreach ( self::MODES as $mode ) {
			if ( in_array( $this->state( $mode )['httpStatus'] ?? null, array( 401, 403 ), true ) ) {
				return true;
			}
		}
		return false;
	}

	public function signing_secret( string $mode ): string {
		$state = $this->state( $mode );
		// During a rotation MONEI continues signing with the last registered key.
		if ( true === ( $state['pending'] ?? null ) && ! empty( $state['signingSecret'] ) ) {
			return $state['signingSecret'];
		}
		return (string) $this->options->get( "monei_{$mode}_signing_secret", '' );
	}

	private function sync( string $mode, bool $enabled, ?string $disconnect_key = null ): void {
		$state       = $this->state( $mode );
		$key         = $disconnect_key ?? (string) $this->options->get( "monei_{$mode}_apikey", '' );
		$home        = ( $this->home )();
		$prefix      = rtrim( (string) parse_url( $home, PHP_URL_PATH ), '/' );
		$secret      = (string) $this->options->get( "monei_{$mode}_signing_secret", '' );
		$destination = $enabled ? $prefix : ( $state['installPrefix'] ?? $prefix );

		$result = '' === $key
			? array(
				'status' => 401,
				'body'   => array(),
			)
			: ( $this->request )(
				'/agent-shops/self',
				array(
					'method'  => 'PUT',
					'headers' => array(
						'Authorization' => $key,
						'Content-Type'  => 'application/json',
					),
					'body'    => json_encode(
						array(
							'installPrefix' => $destination,
							'enabled'       => $enabled,
						)
					),
				)
			);
		$body   = $result['body'];

		if ( 200 === $result['status'] && ( $body['enabled'] ?? null ) === $enabled
			&& is_string( $body['agentShopId'] ?? null ) && '' !== $body['agentShopId']
			&& is_string( $body['profileUrl'] ?? null ) ) {
			$state = array(
				'agentShopId'   => $body['agentShopId'],
				'profileUrl'    => $body['profileUrl'],
				'enabled'       => $enabled,
				'installPrefix' => $destination,
				'signingSecret' => $disconnect_key ? '' : $secret,
			);
		} else {
			$state['pending']    = $enabled;
			$state['httpStatus'] = $result['status'];
			unset( $state['disconnectKey'] );
			if ( $disconnect_key ) {
				// Keep the credential only for the pending remote disable, outside the active credentials.
				$state['disconnectKey'] = $disconnect_key;
			}
			( $this->schedule )();
		}
		$this->options->set( "monei_agent_registration_{$mode}", $state, false );
	}
}
