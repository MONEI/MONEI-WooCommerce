<?php
/**
 * The logger, the WordPress options and the hooks in memory, for tests of the services and of the SDK client factory.
 *
 * WordPress is not loaded. PHP resolves an unqualified call in the current namespace first, so the functions here
 * answer the plugin code of their namespace. The options are $GLOBALS['mcs_options']: a test sets them itself.
 *
 * @package Monei
 */

namespace {

	if ( ! class_exists( 'WC_Monei_Logger' ) ) {
		/**
		 * Records each log line with its level, so a test can tell an error from a debug line.
		 */
		class WC_Monei_Logger {
			const LEVEL_INFO    = 1;
			const LEVEL_WARNING = 2;
			const LEVEL_ERROR   = 3;
			const LEVEL_NONE    = 4;

			/** @var array<int, array{0: int, 1: string}> */
			public static $records = array();

			public static function log( $message, $severity = self::LEVEL_INFO ) {
				self::$records[] = array( (int) $severity, (string) $message );
			}

			public static function logDebug( $message ) {
				self::log( $message, self::LEVEL_INFO );
			}

			public static function logWarning( $message ) {
				self::log( $message, self::LEVEL_WARNING );
			}

			public static function logError( $message ) {
				self::log( $message, self::LEVEL_ERROR );
			}
		}
	}
}

namespace Monei\Services {

	// Like WordPress, a missing option is remembered for the request (notoptions), so a later
	// write by another process is not seen. A write in this process clears that entry.
	function get_option( $key, $default = false ) {
		if ( isset( $GLOBALS['mcs_notoptions'][ $key ] ) ) {
			return $default;
		}
		if ( ! array_key_exists( $key, $GLOBALS['mcs_options'] ) ) {
			$GLOBALS['mcs_notoptions'][ $key ] = true;
			return $default;
		}
		return $GLOBALS['mcs_options'][ $key ];
	}

	function update_option( $key, $value, $autoload = null ) {
		unset( $GLOBALS['mcs_notoptions'][ $key ] );
		$GLOBALS['mcs_options'][ $key ]          = $value;
		$GLOBALS['mcs_option_autoload'][ $key ] = $autoload;
		return true;
	}

	function delete_option( $key ) {
		unset( $GLOBALS['mcs_options'][ $key ] );
		return true;
	}

	// add_action and add_filter record their arguments for the wiring tests.
	function add_action( ...$args ) {
		$GLOBALS['mcs_hooks'][] = $args;
		return true;
	}

	function add_filter( ...$args ) {
		$GLOBALS['mcs_hooks'][] = $args;
		return true;
	}

	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

namespace Monei\Services\sdk {

	// For the real MoneiSdkClientFactory.

	function WC_Monei() {
		return new class() {
			public $version = '0.0.0';

			public function plugin_path() {
				return dirname( __DIR__, 2 );
			}
		};
	}

	function WC() {
		return (object) array( 'version' => '0.0.0' );
	}

	function get_bloginfo( $show ) {
		return '0.0';
	}

	function __( $text, $domain = 'default' ) {
		return $text;
	}
}
