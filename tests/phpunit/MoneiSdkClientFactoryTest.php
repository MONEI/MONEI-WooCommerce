<?php
/**
 * Which API keys the plugin sends to MONEI, and the error for a key of a wrong format.
 *
 * @package Monei
 */

namespace Monei\Tests;

use Monei\ApiException;
use Monei\Internal\GuzzleHttp\Psr7\Request;
use Monei\Services\ApiKeyService;
use Monei\Services\sdk\MoneiSdkClientFactory;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/WordPressFixture.php';

class MoneiSdkClientFactoryTest extends TestCase {

	private string $ignore_args;

	protected function setUp(): void {
		$GLOBALS['mcs_options']    = array();
		$GLOBALS['mcs_notoptions'] = array();
		// The result of the tests must not depend on the php.ini.
		$this->ignore_args = (string) ini_set( 'zend.exception_ignore_args', '0' );
	}

	protected function tearDown(): void {
		ini_set( 'zend.exception_ignore_args', $this->ignore_args );
	}

	/**
	 * Bug: the format check is stricter than the SDK, so a shop that can pay today stops.
	 *
	 * @dataProvider acceptedKeys
	 */
	public function test_a_key_that_the_sdk_can_send_gets_a_client( string $api_key, string $header ): void {
		/** @var Request $request */
		$request = $this->factory()->client_for_key( $api_key )->paymentMethods->getAllowedRequest();

		$this->assertSame( $header, $request->getHeaderLine( 'Authorization' ) );
	}

	public function acceptedKeys(): array {
		return array(
			'any prefix'         => array( 'invented-key', 'invented-key' ),
			'empty'              => array( '', '' ),
			'spaces at its ends' => array( " \tinvented key ", 'invented key' ),
			'not ASCII'          => array( "inv\xC3\xA9nted", "inv\xC3\xA9nted" ),
		);
	}

	/**
	 * Bug: the format check accepts a key of a wrong format, or its error is not the fixed one.
	 *
	 * @dataProvider refusedKeys
	 */
	public function test_a_key_of_a_wrong_format_gets_the_fixed_error( string $api_key ): void {
		$GLOBALS['mcs_options'] = array(
			'monei_apikey_mode' => 'test',
			'monei_test_apikey' => $api_key,
		);
		$clients                = array(
			'get_client'          => fn( MoneiSdkClientFactory $factory ) => $factory->get_client(),
			'get_client_for_mode' => fn( MoneiSdkClientFactory $factory ) => $factory->get_client_for_mode( 'test' ),
			'client_for_key'      => fn( MoneiSdkClientFactory $factory ) => $factory->client_for_key( $api_key ),
		);
		foreach ( $clients as $name => $get_client ) {
			$error = null;
			try {
				$get_client( $this->factory() );
			} catch ( ApiException $e ) {
				$error = $e;
			}

			$this->assertNotNull( $error, $name );
			$this->assertSame( 'This payment method is not available now.', $error->getMessage() );
			$this->assertNull( $error->getPrevious() );
			$frames = array_values( array_filter( $error->getTrace(), fn( $frame ) => 0 === strpos( $frame['class'] ?? '', 'Monei\\Services\\' ) ) );
			$this->assertNotEmpty( $frames[0]['args'] );
			if ( PHP_VERSION_ID < 80200 ) {
				// Before PHP 8.2 the check covers the first frame only.
				$frames = array( $frames[0] );
			}
			$this->assertStringNotContainsString( 'invented', print_r( $frames, true ), $name );
		}
	}

	public function refusedKeys(): array {
		return array(
			'line break inside'      => array( "invented\nkey" ),
			'line break at its end'  => array( "invented\n" ),
			'control character'      => array( "invented\x7Fkey" ),
		);
	}

	private function factory(): MoneiSdkClientFactory {
		return new MoneiSdkClientFactory( new ApiKeyService() );
	}
}
