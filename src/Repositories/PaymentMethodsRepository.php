<?php

namespace Monei\Repositories;

use Monei\ApiException;
use Monei\MoneiClient;
use Exception;

class PaymentMethodsRepository implements PaymentMethodsRepositoryInterface {
	/**
	 * Option that keeps the last answer of each account. An option, not a transient:
	 * on some hosts transients do not persist, and there every page view would call
	 * the API.
	 */
	public const CACHE_OPTION = 'monei_payment_methods_cache';

	/**
	 * Option that holds off the API after it rejected the key. An option for the
	 * same reason as the cache.
	 */
	public const BACKOFF_OPTION = 'monei_payment_methods_backoff';

	/**
	 * Seconds a good answer is served before the API is asked again. A payment method
	 * that the merchant turns on or off in MONEI reaches the checkout after this time.
	 */
	private const FRESH_SECONDS = 300;

	/**
	 * Seconds between two tries while the API gives no answer.
	 */
	private const RETRY_SECONDS = 30;

	private $accountId;
	private MoneiClient $moneiClient;

	/**
	 * Answers already resolved during this request, keyed by cache key. Every gateway
	 * asks several times per render, and one render must see one answer.
	 */
	private array $memo = array();

	public function __construct( string $accountId, MoneiClient $moneiClient ) {
		$this->accountId   = $accountId;
		$this->moneiClient = $moneiClient;
	}

	/**
	 * Fetch payment methods from the API.
	 */
	private function fetchFromAPI(): ?array {
		// The account id no longer reaches the API — getAllowed() derives the account
		// from the API key. It still gates the call because it is what separates the
		// test cache from the live one, and because an unset one means the plugin is
		// not configured yet.
		if ( ! $this->accountId || $this->getBackoffUntil() ) {
			return null;
		}
		try {
			// /allowed-payment-methods, the API key authenticated replacement for the
			// deprecated /payment-methods. Amount, currency and country are left out on
			// purpose: this repository is a container singleton that answers admin
			// screens as well as the checkout, so it has no one cart to describe.
			$response = $this->moneiClient->paymentMethods->getAllowed();
		} catch ( ApiException $e ) {
			// A rejected key does not fix itself, so retrying every 30 seconds only
			// costs. Anything else (network, 5xx) keeps the short retry.
			if ( in_array( $e->getCode(), array( 401, 403 ), true ) ) {
				$this->extendBackoff();
			}
			$response = null;
		} catch ( Exception $e ) {
			$response = null;
		}

		if ( $response ) {
			delete_option( self::BACKOFF_OPTION );
		}

		return $response ? json_decode( $response, true ) : array();
	}

	/**
	 * Get payment methods (fetch from the cache or the API).
	 */
	public function getPaymentMethods(): array {
		$key = self::cacheKey( $this->accountId );
		if ( isset( $this->memo[ $key ] ) ) {
			return $this->memo[ $key ];
		}

		$entry = self::readCache()[ $key ] ?? null;
		if ( ! $entry || $entry['fresh_until'] <= time() ) {
			$data = $this->fetchFromAPI();
			// The call can take longer than the retry time, and another request can store
			// a good answer meanwhile. So take the time and the entry again after it.
			$now = time();
			self::dropOptionFromMemory();
			$entry = self::readCache()[ $key ] ?? null;
			if ( $data ) {
				$entry = array(
					'data'         => $data,
					'fresh_until'  => $now + self::FRESH_SECONDS,
					'usable_until' => $now + HOUR_IN_SECONDS,
				);
			} elseif ( $entry && $entry['usable_until'] > $now ) {
				// An empty answer marks every gateway unavailable, which takes the
				// payment methods off the checkout, so one failed call must not
				// replace the last answer that worked.
				$entry['fresh_until'] = max( $entry['fresh_until'], $now + self::RETRY_SECONDS );
			} else {
				// The failure is cached too. Without this every request during an
				// outage, or with a wrong API key, repeats the failing call.
				$entry = array(
					'data'         => array(),
					'fresh_until'  => $now + self::RETRY_SECONDS,
					'usable_until' => $now + self::RETRY_SECONDS,
				);
			}
			self::writeCache( $key, $entry );
		}

		$this->memo[ $key ] = $entry['data'];

		return $this->memo[ $key ];
	}

	/**
	 * When the plugin will next ask the API after it rejected the key, as a Unix
	 * timestamp. Null while the plugin is asking normally.
	 */
	public function getBackoffUntil(): ?int {
		$backoff = get_option( self::BACKOFF_OPTION );
		$until   = is_array( $backoff ) ? (int) ( $backoff['until'] ?? 0 ) : 0;

		return $until > time() ? $until : null;
	}

	/**
	 * Hold off the API for an hour, doubling on every further rejection up to a day.
	 */
	private function extendBackoff(): void {
		$previous = get_option( self::BACKOFF_OPTION );
		$delay    = HOUR_IN_SECONDS;
		if ( is_array( $previous ) ) {
			$delay = min( max( $delay, 2 * (int) ( $previous['delay'] ?? 0 ) ), DAY_IN_SECONDS );
		}
		update_option(
			self::BACKOFF_OPTION,
			array(
				'until' => time() + $delay,
				'delay' => $delay,
			),
			false
		);
	}

	/**
	 * Drop the cached answer of an account, so the next request asks MONEI with the current key.
	 */
	public static function forget( string $accountId ): void {
		$cache = self::readCache();
		unset( $cache[ self::cacheKey( $accountId ) ] );
		update_option( self::CACHE_OPTION, $cache, false );
	}

	private static function cacheKey( string $accountId ): string {
		return md5( $accountId );
	}

	/**
	 * @return array<string, array{data: array, fresh_until: int, usable_until: int}>
	 */
	private static function readCache(): array {
		$cache = get_option( self::CACHE_OPTION );
		return array_filter(
			is_array( $cache ) ? $cache : array(),
			static fn( $entry ): bool => isset( $entry['data'], $entry['fresh_until'], $entry['usable_until'] )
		);
	}

	/**
	 * Make the next get_option() read the database. WordPress keeps an option, or the fact
	 * that it does not exist, in memory for the whole request.
	 */
	private static function dropOptionFromMemory(): void {
		wp_cache_delete( self::CACHE_OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Store the entry of one account and drop the entries that nothing can use any more,
	 * such as those of an account the store has left.
	 *
	 * @param array{data: array, fresh_until: int, usable_until: int} $entry
	 */
	private static function writeCache( string $key, array $entry ): void {
		$now           = time();
		$cache         = array_filter(
			self::readCache(),
			static fn( array $cached ): bool => $cached['usable_until'] > $now
		);
		$cache[ $key ] = $entry;
		update_option( self::CACHE_OPTION, $cache, false );
	}
}
