<?php

namespace Monei\Services\agent;

use Monei\Services\OptionStore;
use Monei\Services\sdk\MoneiSdkClientFactory;
use Throwable;

class AgentRegistration {
	public const ENABLED_OPTION = 'monei_agent_enabled';
	public const RETRY_HOOK     = 'monei_agent_retry_registration';

	private const MODES              = array( 'test', 'live' );
	private const AVAILABILITY_CACHE = 'monei_agent_availability';
	private const ADMIN_RETRY_CACHE  = 'monei_agent_admin_retry';
	private const DISABLE_WARNING    = 'monei_agent_disable_warning';

	private OptionStore $options;
	private AgentLock $lock;
	private ?bool $available = null;

	/** @var callable(string, array): array{status: int, body: array} */
	private $request;
	/** @var callable(): string */
	private $home;
	/** @var callable(): void */
	private $schedule;

	public function __construct( OptionStore $options, callable $request, callable $home, callable $schedule, AgentLock $lock ) {
		$this->options  = $options;
		$this->request  = $request;
		$this->home     = $home;
		$this->schedule = $schedule;
		$this->lock     = $lock;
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
			$cache = get_transient( self::AVAILABILITY_CACHE );
			if ( false === $cache ) {
				$cache = 200 === ( $this->request )( '/agent-shops/availability', array( 'method' => 'GET' ) )['status'] ? 'yes' : 'no';
				set_transient( self::AVAILABILITY_CACHE, $cache, HOUR_IN_SECONDS );
			}
			$this->available = 'yes' === $cache;
		}
		return $this->available;
	}

	public function clear_availability(): void {
		$this->available = null;
		delete_transient( self::AVAILABILITY_CACHE );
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

	public function is_registered( string $mode ): bool {
		$state = $this->state( $mode );
		return $this->is_enabled() && ! empty( $state['enabled'] ) && ! empty( $state['agentShopId'] );
	}

	public function set_enabled( bool $enabled ): void {
		$changed = $enabled !== $this->is_enabled();
		$this->options->set( self::ENABLED_OPTION, $enabled ? 'yes' : 'no', false );
		if ( $enabled ) {
			$mode  = $this->mode();
			$state = $this->state( $mode );
			if ( $changed || ( empty( $state['enabled'] ) && ! isset( $state['httpStatus'] ) ) ) {
				$this->sync( $mode, true );
			}
		} elseif ( $changed ) {
			foreach ( self::MODES as $mode ) {
				$state = $this->state( $mode );
				if ( $this->may_be_registered( $state ) ) {
					$this->sync( $mode, false );
				}
			}
		}
	}

	/**
	 * An explicit opt-out must apply even when the form's availability check is stale.
	 */
	public function save_toggle( bool $enabled ): bool {
		if ( $enabled && ! $this->is_available() ) {
			return $this->is_enabled();
		}
		$this->set_enabled( $enabled );
		return true;
	}

	public function after_switch( string $mode ): void {
		if ( $this->is_enabled() ) {
			$this->sync( $mode, true );
		} elseif ( $this->may_be_registered( $this->state( $mode ) ) ) {
			$this->sync( $mode, false );
		}
	}

	public function disconnect( array $keys ): bool {
		$this->options->set( self::ENABLED_OPTION, 'no', false );
		$disabled = true;
		foreach ( self::MODES as $mode ) {
			if ( ! $this->retire_mode( $mode, $keys[ $mode ] ?? '' ) ) {
				$disabled = false;
			}
			$this->options->delete( "monei_{$mode}_signing_secret" );
		}
		return $disabled;
	}

	public function retire_mode( string $mode, string $key, bool $replacement = false ): bool {
		$name = "monei_agent_registration_{$mode}";
		try {
			$state = $this->with_mode_lock(
				$mode,
				function () use ( $mode, $name, $replacement ) {
					$state = $this->state( $mode );
					$this->options->delete( $name );
					if ( $replacement && $this->is_enabled() ) {
						$this->options->set( $name, array( 'httpStatus' => 401 ), false );
					}
					return $state;
				}
			);
		} catch ( Throwable $e ) {
			// A lock failure cannot leave a local copy of a retired signing secret.
			$this->options->delete( $name );
			if ( $replacement && $this->is_enabled() ) {
				$this->options->set( $name, array( 'httpStatus' => 401 ), false );
			}
			return false;
		}
		try {
			// A legacy pending Disconnect may still have the key used for its one disable call.
			$key = $key ?: ( $state['disconnectKey'] ?? '' );
			return ! $this->may_be_registered( $state ) || $this->write_registration( $state, $key, false )['ok'];
		} catch ( Throwable $e ) {
			return false;
		}
	}

	private function may_be_registered( array $state ): bool {
		return ! empty( $state['enabled'] ) || isset( $state['pending'] ) || ! empty( $state['mayBeRegistered'] );
	}

	public function retry_on_admin_load(): void {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_woocommerce' ) || get_transient( self::ADMIN_RETRY_CACHE ) ) {
			return;
		}
		foreach ( self::MODES as $mode ) {
			if ( $this->can_retry( $this->state( $mode ) ) ) {
				set_transient( self::ADMIN_RETRY_CACHE, 'yes', MINUTE_IN_SECONDS );
				$this->retry();
				return;
			}
		}
	}

	public function retry(): void {
		foreach ( self::MODES as $mode ) {
			$state = $this->state( $mode );
			if ( isset( $state['disconnectKey'] ) ) {
				// Earlier versions retained credentials after Disconnect. Purge them on upgrade.
				$this->options->delete( "monei_agent_registration_{$mode}" );
				continue;
			}
			if ( $this->can_retry( $state ) ) {
				$this->sync( $mode, $state['pending'] && $this->is_enabled() );
			}
		}
	}

	private function can_retry( array $state ): bool {
		return isset( $state['disconnectKey'] )
			|| ( isset( $state['pending'], $state['httpStatus'] ) && self::retryable_status( $state['httpStatus'] ) );
	}

	private static function retryable_status( int $status ): bool {
		return 0 === $status || 429 === $status || ( $status >= 500 && $status <= 599 );
	}

	public static function disable_warning(): string {
		return __( 'Agent sales could not be turned off at MONEI. Revoke the key in the MONEI Dashboard.', 'monei' );
	}

	public function take_disable_warning(): bool {
		return $this->options->delete( self::DISABLE_WARNING );
	}

	public function errors(): array {
		$messages = array();
		foreach ( self::MODES as $mode ) {
			$status = $this->state( $mode )['httpStatus'] ?? null;
			if ( 400 === $status ) {
				$messages[] = __( 'MONEI rejected the agent shop registration. Check the storefront address.', 'monei' );
			} elseif ( 409 === $status ) {
				$messages[] = __( 'This storefront is registered to another MONEI account. Contact MONEI support.', 'monei' );
			} elseif ( $status && ! self::retryable_status( $status ) && ! in_array( $status, array( 401, 403 ), true ) ) {
				$messages[] = __( 'MONEI could not update the agent shop registration.', 'monei' );
			}
		}
		return array_unique( $messages );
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
		return $state['signingSecret'] ?? (string) $this->options->get( "monei_{$mode}_signing_secret", '' );
	}

	private function sync( string $mode, bool $enabled ): void {
		$name       = "monei_agent_registration_{$mode}";
		$key_option = "monei_{$mode}_apikey";
		$generation = wp_generate_uuid4();
		$operation  = $this->with_mode_lock(
			$mode,
			function () use ( $name, $key_option, $mode, $generation, $enabled ) {
				$state = $this->state( $mode );
				if ( $enabled !== $this->is_enabled() ) {
					if ( ! $enabled && false === ( $state['pending'] ?? null ) ) {
						// The failed disable may have reached MONEI: register the mode again when the shop uses it.
						unset( $state['pending'], $state['httpStatus'] );
						$this->options->set( $name, array( 'enabled' => false ) + $state, false );
					}
					return null;
				}
				$this->options->set( $name, array( 'generation' => $generation ) + $state, false );
				return array(
					$state,
					(string) $this->options->get( $key_option, '' ),
					(string) $this->options->get( "monei_{$mode}_signing_secret", '' ),
				);
			}
		);
		if ( null === $operation ) {
			return;
		}
		list( $state, $key, $secret ) = $operation;
		$result                       = $this->write_registration( $state, $enabled && '' === $secret ? '' : $key, $enabled );
		$status                       = $result['status'];
		$body                         = $result['body'];
		$possibly_applied             = ( $status >= 200 && $status <= 299 ) || self::retryable_status( $status );

		if ( $result['ok'] ) {
			$state = array(
				'agentShopId'   => $body['agentShopId'],
				'profileUrl'    => $body['profileUrl'],
				'enabled'       => $enabled,
				'installPrefix' => $result['prefix'],
			);
			if ( $enabled ) {
				$state['signingSecret'] = $secret;
			}
		} else {
			unset( $state['pending'], $state['disconnectKey'], $state['generation'] );
			$state['httpStatus'] = $status;
			if ( self::retryable_status( $status ) ) {
				$state['pending'] = $enabled;
			}
			if ( $possibly_applied ) {
				$state['mayBeRegistered'] = true;
				$state['installPrefix']   = $result['prefix'];
			}
			if ( ! $enabled ) {
				unset( $state['signingSecret'] );
			}
		}
		$publication = $this->with_mode_lock(
			$mode,
			function () use ( $mode, $name, $key_option, $generation, $key, $enabled, $state, $possibly_applied ) {
				$current        = $this->state( $mode );
				$wanted         = $this->is_enabled();
				$key_changed    = $key !== $this->options->get( $key_option, '' );
				$own_generation = ( $current['generation'] ?? null ) === $generation;
				if ( ! $own_generation || $enabled !== $wanted || $key_changed ) {
					$needs_restore = $enabled ? $key_changed : $mode === $this->mode();
					if ( $wanted && $needs_restore && self::retryable_status( $current['httpStatus'] ?? 0 ) ) {
						return 'restore';
					}
					if ( ! $enabled && $wanted && $possibly_applied ) {
						// A disable of another mode answered after the toggle came back on: register that mode again
						// when the shop switches to it. The disable may also have reached MONEI after a newer
						// registration of the mode, so that one is marked too, and an enable still in flight cannot
						// publish over the mark.
						$own_state = $own_generation && ! $key_changed;
						$marked    = $own_state ? $state : $current;
						// A newer registration's final error stays, so it is not sent again.
						if ( $own_state || ! isset( $marked['httpStatus'] ) || self::retryable_status( $marked['httpStatus'] ) ) {
							unset( $marked['pending'], $marked['httpStatus'], $marked['generation'] );
							// The newer registration may also have reached MONEI after the disable.
							$this->options->set(
								$name,
								array(
									'enabled'         => false,
									'mayBeRegistered' => true,
								) + $marked,
								false
							);
						}
						return 'superseded';
					}
					return $wanted && ! in_array( $current['httpStatus'] ?? null, array( 401, 403 ), true ) ? 'superseded' : 'retired';
				}
				$this->options->set( $name, $state, false );
				return 'saved';
			}
		);
		if ( 'restore' === $publication && $possibly_applied ) {
			// A stale disable or old-key enable may have reached MONEI after the current registration.
			$this->sync( $mode, true );
		}
		if ( 'retired' === $publication && $enabled && $possibly_applied ) {
			// The enable may have reached MONEI after Disconnect already cleared the local state.
			$this->with_mode_lock(
				$mode,
				function () use ( $mode, $key, $result ) {
					if ( ! $this->is_enabled() || in_array( $this->state( $mode )['httpStatus'] ?? null, array( 401, 403 ), true ) ) {
						$disabled = $this->write_registration( array( 'installPrefix' => $result['prefix'] ), $key, false );
						if ( ! $disabled['ok'] ) {
							$this->options->set( self::DISABLE_WARNING, 'yes', false );
						}
					}
				}
			);
		}
		if ( 'saved' === $publication && isset( $state['pending'] ) ) {
			( $this->schedule )();
		}
	}

	private function with_mode_lock( string $mode, callable $work ) {
		return $this->lock->run(
			'registration:' . get_current_blog_id() . ':' . $mode,
			function () use ( $mode, $work ) {
				// Reads on either side of the HTTP call can cross another PHP worker's save.
				foreach ( array( 'alloptions', 'notoptions', self::ENABLED_OPTION, 'monei_apikey_mode', "monei_agent_registration_{$mode}", "monei_{$mode}_apikey", "monei_{$mode}_signing_secret" ) as $option ) {
					wp_cache_delete( $option, 'options' );
				}
				return $work();
			}
		);
	}

	private function write_registration( array $state, string $key, bool $enabled ): array {
		$prefix      = rtrim( (string) wp_parse_url( ( $this->home )(), PHP_URL_PATH ), '/' );
		$destination = $enabled ? $prefix : ( $state['installPrefix'] ?? $prefix );
		$result      = '' === $key || ( $enabled && 0 !== strpos( $key, 'mk_' ) )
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
		$body        = $result['body'];
		return $result + array(
			'prefix' => $destination,
			'ok'     => 200 === $result['status'] && ( $body['enabled'] ?? null ) === $enabled
				&& is_string( $body['agentShopId'] ?? null ) && '' !== $body['agentShopId']
				&& is_string( $body['profileUrl'] ?? null ),
		);
	}
}
