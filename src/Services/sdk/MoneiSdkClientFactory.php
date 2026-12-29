<?php

namespace Monei\Services\sdk;

use InvalidArgumentException;
use Monei\ApiException;
use Monei\Configuration;
use Monei\Internal\GuzzleHttp\Psr7\Request;
use Monei\MoneiClient;
use Monei\Services\ApiKeyService;
use SensitiveParameter;
use WC_Monei_Logger;

class MoneiSdkClientFactory {
	private ApiKeyService $apiKeyService;
	private $client;

	public function __construct( ApiKeyService $apiKeyService ) {
		$this->apiKeyService = $apiKeyService;
		$this->client        = null;
	}

	/**
	 * @return MoneiClient
	 * @throws ApiException When the API key has a wrong format.
	 */
	public function get_client() {
		if ( $this->client === null ) {
			$this->client = $this->build_client( $this->apiKeyService->get_api_key(), Configuration::getDefaultConfiguration() );
		}
		return $this->client;
	}

	/**
	 * Client for the key of a mode, whatever the selected mode.
	 *
	 * It gets its own Configuration: MoneiClient writes its key into the configuration, and the main client uses the shared default one.
	 *
	 * @param string $mode 'test' or 'live'.
	 * @throws ApiException When the API key has a wrong format.
	 */
	public function get_client_for_mode( string $mode ): MoneiClient {
		return $this->build_client( $this->apiKeyService->get_api_key_for_mode( $mode ), new Configuration() );
	}

	/**
	 * Client for a key that is not stored yet, past every cache.
	 *
	 * @throws ApiException When the API key has a wrong format.
	 */
	public function client_for_key(
		#[SensitiveParameter]
		string $api_key
	): MoneiClient {
		return $this->build_client( $api_key, new Configuration() );
	}

	/** MONEI_API_ENVIRONMENT=dev opts into the MONEI dev stack. */
	public static function api_base_url(): string {
		$environment = defined( 'MONEI_API_ENVIRONMENT' ) ? constant( 'MONEI_API_ENVIRONMENT' ) : getenv( 'MONEI_API_ENVIRONMENT' );
		return 'dev' === $environment ? 'https://api.monei-dev.com/v1' : 'https://api.monei.com/v1';
	}

	/**
	 * @throws ApiException When the API key has a wrong format. Buyers see its message, and merchants see it in the order notes.
	 */
	private function build_client(
		#[SensitiveParameter]
		string $api_key,
		Configuration $config
	): MoneiClient {
		include_once WC_Monei()->plugin_path() . '/vendor/autoload.php';
		try {
			// The SDK sends the key in this header, so its own check decides.
			new Request( 'GET', '', array( 'Authorization' => $api_key ) );
		} catch ( InvalidArgumentException $e ) {
			WC_Monei_Logger::logError( '[MONEI] The API key of the shop is not valid. Enter it again in the MONEI settings.' );
			// Not dead code: it is a part of the format check. Nothing after it uses the refused key.
			$api_key = '';
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Notices, order notes and logs show it, each with its own escaping.
			throw new InvalidApiKeyException( __( 'This payment method is not available now.', 'monei' ) );
		}
		$config->setHost( self::api_base_url() );
		$client = new MoneiClient( $api_key, $config );
		$client->setUserAgent(
			'MONEI/WooCommerce/' . WC_Monei()->version .
			' (WordPress v' . get_bloginfo( 'version' ) .
			'; Woo v' . WC()->version .
			'; PHP v' . phpversion() . ')'
		);
		return $client;
	}
}
