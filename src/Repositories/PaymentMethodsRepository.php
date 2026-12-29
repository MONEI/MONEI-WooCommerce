<?php

namespace Monei\Repositories;

use Monei\Api\PaymentMethodsApi;
use Monei\Internal\GuzzleHttp\Client;
use Monei\Internal\GuzzleHttp\HandlerStack;
use SensitiveParameter;
use Throwable;
use WC_Monei_Logger;

/**
 * The payment methods that are on in MONEI, stored for each API key.
 */
class PaymentMethodsRepository {

	/** MONEI returned payment methods. */
	public const METHODS = 'methods';
	/** MONEI answered that no payment method is on. */
	public const NONE = 'none';
	/** MONEI refused the API key. */
	public const KEY_REJECTED = 'key_rejected';
	/** No answer, or an answer that the plugin cannot read. */
	public const NO_ANSWER = 'no_answer';

	/**
	 * An option, not a transient: on some hosts transients do not persist, and there
	 * every page view would call the API.
	 */
	private const OPTION_PREFIX = 'monei_payment_methods_';

	/** Seconds until the next call after an answer at the checkout. */
	private const ANSWER_SECONDS = 300;
	/** Seconds until the next call after an answer to an admin action. */
	private const REFRESH_SECONDS = 60;
	/** Seconds until the next call after no answer. It is also the time that one request has for its call. */
	private const RETRY_SECONDS = 30;

	/** Seconds that a start time can be in the future before the entry counts as broken. */
	private const CLOCK_TOLERANCE_SECONDS = 60;

	/** @var callable(): string */
	private $api_key;
	/** @var callable(string): PaymentMethodsApi */
	private $api;
	/** @var callable|null */
	private $handler;

	/**
	 * The calls of this request by option name, failures too: one request asks MONEI once for each key.
	 *
	 * @var array<string, array{result: string, list: array|null, started_at: float, ended_at: int}>
	 */
	private array $calls = array();

	/**
	 * @param callable(): string                  $api_key The stored API key of the current mode, read at the time of the call.
	 * @param callable(string): PaymentMethodsApi $api     The SDK API object of an API key. It only builds the request.
	 * @param callable|null                       $handler HTTP handler. Null is the network.
	 */
	public function __construct( callable $api_key, callable $api, ?callable $handler = null ) {
		$this->api_key = $api_key;
		$this->api     = $api;
		$this->handler = $handler;
	}

	/**
	 * The payment methods for the checkout: the stored list, or a call when it is due.
	 *
	 * @return array{paymentMethods: string[], metadata: array}|array{} Empty when there is no usable list.
	 */
	public function getPaymentMethods(): array {
		$api_key = ( $this->api_key )();
		if ( '' === $api_key ) {
			return array();
		}
		$name  = self::getOptionName( $api_key );
		$entry = self::readEntry( $name );
		if ( isset( $this->calls[ $name ] ) || ! self::isDue( $entry ) ) {
			return self::getUsableList( $entry );
		}

		// Another request can have stored an answer or claimed the call since WordPress loaded the option.
		$entry = self::readStoredEntry( $name );
		if ( ! self::isDue( $entry ) ) {
			return self::getUsableList( $entry );
		}
		if ( self::getUsableList( $entry ) ) {
			// This request claims the call. The others use the stored list and do not wait.
			$entry['next_call'] = time() + self::RETRY_SECONDS;
			self::writeEntry( $name, $entry );
		}

		$call  = $this->callOnce( $api_key );
		$entry = self::isAnswer( $call['result'] )
			? self::storeAnswer( $name, $call, self::ANSWER_SECONDS )
			: self::storeFailure( $name, $call );

		return self::getUsableList( $entry );
	}

	/**
	 * Ask MONEI now, whatever is stored. A failure changes nothing in the storage.
	 *
	 * @param string|null $api_key Null is the stored API key of the current mode.
	 * @return array{result: string, paymentMethods: string[]} `paymentMethods` is empty unless `result` is METHODS.
	 */
	public function refresh(
		#[SensitiveParameter]
		?string $api_key = null
	): array {
		$api_key = $api_key ?? ( $this->api_key )();
		if ( '' === $api_key ) {
			return self::buildAnswer( self::NO_ANSWER );
		}
		$call = $this->callOnce( $api_key );
		if ( ! self::isAnswer( $call['result'] ) ) {
			return self::buildAnswer( $call['result'] );
		}
		$entry = self::storeAnswer( self::getOptionName( $api_key ), $call, self::REFRESH_SECONDS );

		return null === $entry['list']
			? self::buildAnswer( self::NONE )
			: self::buildAnswer( self::METHODS, $entry['list']['paymentMethods'] );
	}

	/**
	 * Ask MONEI now, after a change of the settings. After a failure the next checkout asks again.
	 *
	 * @return array{result: string, paymentMethods: string[]} As in refresh().
	 */
	public function refreshAfterSave(): array {
		$api_key = ( $this->api_key )();
		$answer  = $this->refresh( $api_key );
		if ( '' === $api_key || self::isAnswer( $answer['result'] ) ) {
			return $answer;
		}
		$name  = self::getOptionName( $api_key );
		$entry = self::readStoredEntry( $name );
		if ( $entry && ! self::hasLaterResult( $entry, $this->calls[ $name ]['started_at'] ) ) {
			$entry['next_call'] = time();
			self::writeEntry( $name, $entry );
		}
		return $answer;
	}

	/**
	 * Whether MONEI refused the stored API key at the last stored call. Never calls MONEI.
	 */
	public function isKeyRejected(): bool {
		$api_key = ( $this->api_key )();
		if ( '' === $api_key ) {
			return false;
		}
		$entry = self::readEntry( self::getOptionName( $api_key ) );

		return $entry && self::KEY_REJECTED === $entry['result'];
	}

	/**
	 * Delete what is stored for the API keys that the shop no longer uses.
	 *
	 * @param string[] $keys_before
	 * @param string[] $keys_after
	 */
	public static function forget( array $keys_before, array $keys_after ): void {
		foreach ( array_diff( $keys_before, $keys_after, array( '' ) ) as $api_key ) {
			delete_option( self::getOptionName( $api_key ) );
		}
	}

	/**
	 * Call MONEI, or give the result of the call that this request already made for the key.
	 *
	 * @return array{result: string, list: array|null, started_at: float, ended_at: int}
	 */
	private function callOnce(
		#[SensitiveParameter]
		string $api_key
	): array {
		$name = self::getOptionName( $api_key );
		if ( ! isset( $this->calls[ $name ] ) ) {
			$started_at = microtime( true );
			$call       = $this->fetch( $api_key );
			// The waits count from the end of the call: it can take longer than a wait.
			$call['ended_at']     = time();
			$call['started_at']   = $started_at;
			$this->calls[ $name ] = $call;
		}
		return $this->calls[ $name ];
	}

	/**
	 * @return array{result: string, list: array|null}
	 */
	private function fetch(
		#[SensitiveParameter]
		string $api_key
	): array {
		$result = self::NO_ANSWER;
		$list   = null;
		try {
			// Not getAllowed() of the SDK: it throws for the whole list when it does not know one method.
			$http     = new Client(
				array(
					'handler'         => HandlerStack::create( $this->handler ),
					'timeout'         => 5,
					'connect_timeout' => 3,
					'http_errors'     => false,
					'allow_redirects' => false,
				)
			);
			$response = $http->send( ( $this->api )( $api_key )->getAllowedRequest() );
			$status   = $response->getStatusCode();
			if ( 200 === $status ) {
				$data = json_decode( (string) $response->getBody(), true );
				$list = self::parseList( $data );
				if ( $list ) {
					$result = $data['paymentMethods'] ? self::METHODS : self::NONE;
				}
			} elseif ( 400 === $status ) {
				$result = self::NONE;
			} elseif ( 401 === $status || 403 === $status ) {
				$result = self::KEY_REJECTED;
			}
		} catch ( Throwable $e ) {
			// The rule for this call: log only the class and the code of an exception.
			WC_Monei_Logger::logError( '[MONEI] The payment methods call failed: ' . get_class( $e ) . ' ' . $e->getCode() );
		}
		return array(
			'result' => $result,
			'list'   => self::METHODS === $result ? $list : null,
		);
	}

	/**
	 * Store METHODS or NONE, unless a call that started later already stored one of them.
	 *
	 * @return array The entry that is stored now.
	 */
	private static function storeAnswer( string $name, array $call, int $seconds ): array {
		$stored = self::readStoredEntry( $name );
		if ( $stored && null !== $stored['answer_at'] && $stored['answer_at'] > $call['started_at'] ) {
			return $stored;
		}
		$entry = array(
			'list'       => $call['list'],
			'list_at'    => $call['ended_at'],
			'result'     => $call['result'],
			'started_at' => $call['started_at'],
			'answer_at'  => $call['started_at'],
			'next_call'  => $call['ended_at'] + $seconds,
		);
		self::writeEntry( $name, $entry );

		return $entry;
	}

	/**
	 * Store KEY_REJECTED or NO_ANSWER and keep the last list, unless a call that started later already stored a result.
	 *
	 * @return array The entry that is stored now.
	 */
	private static function storeFailure( string $name, array $call ): array {
		$stored = self::readStoredEntry( $name );
		if ( $stored && self::hasLaterResult( $stored, $call['started_at'] ) ) {
			return $stored;
		}
		$seconds = self::RETRY_SECONDS;
		if ( self::KEY_REJECTED === $call['result'] ) {
			$seconds = self::getUsableList( $stored ) ? self::ANSWER_SECONDS : HOUR_IN_SECONDS;
		}
		$entry = array(
			'list'       => $stored['list'] ?? null,
			'list_at'    => $stored['list_at'] ?? 0,
			'result'     => $call['result'],
			'started_at' => $call['started_at'],
			'answer_at'  => $stored['answer_at'] ?? null,
			'next_call'  => $call['ended_at'] + $seconds,
		);
		self::writeEntry( $name, $entry );

		return $entry;
	}

	/**
	 * Whether MONEI said which payment methods are on. A rejected key and no answer say nothing about them.
	 *
	 * @param string $result One of the result constants.
	 */
	public static function isAnswer( string $result ): bool {
		return self::METHODS === $result || self::NONE === $result;
	}

	/**
	 * @param string[] $payment_methods
	 * @return array{result: string, paymentMethods: string[]}
	 */
	private static function buildAnswer( string $result, array $payment_methods = array() ): array {
		return array(
			'result'         => $result,
			'paymentMethods' => $payment_methods,
		);
	}

	private static function hasLaterResult( array $entry, float $started_at ): bool {
		return max( $entry['started_at'], $entry['answer_at'] ?? 0 ) > $started_at;
	}

	private static function isDue( ?array $entry ): bool {
		return ! $entry || $entry['next_call'] <= time();
	}

	/**
	 * The last list for one hour after MONEI gave it, else an empty array.
	 */
	private static function getUsableList( ?array $entry ): array {
		return $entry && $entry['list'] && $entry['list_at'] + HOUR_IN_SECONDS > time() ? $entry['list'] : array();
	}

	/**
	 * @param mixed $data
	 * @return array{paymentMethods: string[], metadata: array}|null Null when the data has no list of payment methods.
	 */
	private static function parseList( $data ): ?array {
		if ( ! is_array( $data ) || ! is_array( $data['paymentMethods'] ?? null ) ) {
			return null;
		}
		return array(
			'paymentMethods' => array_values( array_filter( $data['paymentMethods'], 'is_string' ) ),
			'metadata'       => is_array( $data['metadata'] ?? null ) ? $data['metadata'] : array(),
		);
	}

	private static function getOptionName( string $api_key ): string {
		return self::OPTION_PREFIX . hash( 'sha256', $api_key );
	}

	/**
	 * The entry of an API key as this request knows it. Null when there is none or it is broken.
	 *
	 * @return array{list: array|null, list_at: int, result: string, started_at: float|int, answer_at: float|int|null, next_call: int}|null
	 */
	private static function readEntry( string $name ): ?array {
		$entry = get_option( $name );
		if ( ! is_array( $entry ) || ! array_key_exists( 'list', $entry ) || ! array_key_exists( 'answer_at', $entry ) ) {
			return null;
		}
		$has_valid_types = is_int( $entry['list_at'] ?? null )
			&& is_int( $entry['next_call'] ?? null )
			&& in_array( $entry['result'] ?? null, array( self::METHODS, self::NONE, self::KEY_REJECTED, self::NO_ANSWER ), true )
			&& self::isNumber( $entry['started_at'] ?? null )
			&& ( null === $entry['answer_at'] || self::isNumber( $entry['answer_at'] ) );
		// After a clock error, a start time in the future would block every later answer.
		if ( ! $has_valid_types || self::hasLaterResult( $entry, microtime( true ) + self::CLOCK_TOLERANCE_SECONDS ) ) {
			return null;
		}
		if ( null !== $entry['list'] ) {
			$entry['list'] = self::parseList( $entry['list'] );
			if ( null === $entry['list'] ) {
				return null;
			}
		}
		return $entry;
	}

	/**
	 * @param mixed $value
	 */
	private static function isNumber( $value ): bool {
		return is_int( $value ) || is_float( $value );
	}

	/**
	 * The entry in the database. WordPress keeps an option, or the fact that it does not
	 * exist, in memory for the whole request.
	 */
	private static function readStoredEntry( string $name ): ?array {
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		return self::readEntry( $name );
	}

	private static function writeEntry( string $name, array $entry ): void {
		update_option( $name, $entry, false );
	}
}
