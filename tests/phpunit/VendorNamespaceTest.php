<?php
/**
 * The plugin must ship no global vendor namespace (SUP26001134).
 *
 * Any dependency that autoloads outside Monei\ can be overridden by another plugin's older copy, for example a plugin
 * that ships psr/container 1.0.0 (reported with WP Rocket 3.10.x). The SDK scopes its own dependencies under
 * Monei\Internal. Its classmap and files entries are allowed by exact path, so a new entry fails.
 *
 * @package Monei
 */

namespace Monei\Tests;

use PHPUnit\Framework\TestCase;

class VendorNamespaceTest extends TestCase {

	const ALLOWED = array(
		'monei/monei-php-sdk' => array(
			'classmap' => array( 'lib/Internal/' ),
			'files'    => array(
				'lib/Internal/guzzlehttp/guzzle/src/functions_include.php',
				'lib/Internal/symfony/deprecation-contracts/function.php',
			),
		),
	);

	public function test_prod_packages_autoload_only_monei_namespaces() {
		$lock = json_decode( file_get_contents( dirname( __DIR__, 2 ) . '/composer.lock' ), true );
		$this->assertNotEmpty( $lock['packages'] ?? null, 'composer.lock has no prod packages' );

		$violations = array();
		foreach ( $lock['packages'] as $package ) {
			$name     = $package['name'];
			$autoload = $package['autoload'] ?? array();
			foreach ( array( 'psr-4', 'psr-0' ) as $type ) {
				foreach ( array_keys( $autoload[ $type ] ?? array() ) as $namespace ) {
					if ( strpos( $namespace, 'Monei\\' ) !== 0 ) {
						$violations[] = "$name: $type $namespace";
					}
				}
			}
			foreach ( array( 'classmap', 'files' ) as $type ) {
				foreach ( $autoload[ $type ] ?? array() as $path ) {
					if ( ! in_array( $path, self::ALLOWED[ $name ][ $type ] ?? array(), true ) ) {
						$violations[] = "$name: $type $path";
					}
				}
			}
		}
		$this->assertSame( array(), $violations );
	}

	/**
	 * The allowed SDK classmap folder can gain a global class in a new SDK release, for example a polyfill stub.
	 */
	public function test_sdk_classmap_declares_only_monei_classes() {
		$sdk = array_filter(
			require dirname( __DIR__, 2 ) . '/vendor/composer/autoload_classmap.php',
			fn( $path ) => strpos( $path, '/monei/monei-php-sdk/' ) !== false
		);
		$this->assertNotEmpty( $sdk );

		$this->assertSame( array(), array_values( array_filter( array_keys( $sdk ), fn( $class ) => strpos( $class, 'Monei\\' ) !== 0 ) ) );
	}
}
