<?php
/**
 * The stored MONEI payment methods in a real WooCommerce: which requests of the shop ask MONEI, with which key, and
 * what the merchant and the buyer see after each answer. The storage and wait rules have PHPUnit tests.
 * It also checks that a shop with an API key of a wrong format keeps working.
 *
 * Each step runs in a process of its own, as each page of a shop is a request of its own. Only the HTTP edge is fake:
 * the handler of the payment methods call, the WordPress HTTP requests and the connect broker. The broker is this file
 * under `php -S`. Some checks open the pages of the tests WordPress over HTTP.
 * It writes the MONEI settings of the shop and puts them back, so run it in the wp-env tests environment only, never
 * `cli`. No other check can use that database at the same time.
 *
 * Run: pnpm exec wp-env run tests-cli --env-cwd=wp-content/plugins/$(basename "$PWD") wp eval-file tests/wp-cli/payment-methods-cache.php
 */

use Monei\Core\Container;
use Monei\Core\ContainerProvider;
use Monei\Gateways\Blocks\MoneiAppleGoogleBlocksSupport;
use Monei\Gateways\Blocks\MoneiCCBlocksSupport;
use Monei\Gateways\Blocks\MoneiPaypalBlocksSupport;
use Monei\Gateways\PaymentMethods\WCGatewayMoneiBizum;
use Monei\Gateways\PaymentMethods\WCGatewayMoneiCC;
use Monei\Internal\GuzzleHttp\Exception\ConnectException;
use Monei\Internal\GuzzleHttp\Handler\MockHandler;
use Monei\Internal\GuzzleHttp\Psr7\Request;
use Monei\Internal\GuzzleHttp\Psr7\Response;
use Monei\Repositories\PaymentMethodsRepository;
use Monei\Services\ApiKeyService;
use Monei\Services\ConnectService;
use Monei\Services\express\ExpressCheckoutAssets;
use Monei\Settings\ConnectHandler;

// ---------- The connect broker ----------

if ( 'cli-server' === PHP_SAPI ) {
	$is_exchange = 'POST' === $_SERVER['REQUEST_METHOD'] && '/integrations/token' === $_SERVER['REQUEST_URI'];
	http_response_code( $is_exchange ? 200 : 404 );
	header( 'Content-Type: application/json' );
	echo $is_exchange
		? '{"test":{"accountId":"00000000-0000-4000-8000-0000000c0002","apiKey":"mk_test_connected","signingSecret":"secret"}}'
		: '{}';
	return;
}

// ---------- One request of the shop, in its own process ----------

if ( 'request' === ( $args[0] ?? null ) ) {
	$request = json_decode( base64_decode( $args[1] ), true );
	$result  = array(
		'calls'  => array(), // The API key of each payment methods call, and the URL of any other request to MONEI.
		'value'  => null,
		'output' => '',
		'ended'  => false, // Whether the step ran to its end.
	);
	// The connect routes end the process, so the result goes out at shutdown. WordPress flushes all buffers before
	// that: this one keeps what it gets.
	register_shutdown_function(
		function () use ( &$result ) {
			echo 'RESULT:' . base64_encode( (string) wp_json_encode( $result ) );
		}
	);
	ob_start(
		function ( $buffer ) use ( &$result ) {
			$result['output'] .= $buffer;
			return '';
		}
	);

	foreach ( $request['constants'] as $name => $value ) {
		define( $name, $value );
	}

	$answers = new MockHandler(
		array_map(
			function ( $answer ) {
				return $answer
					? new Response( $answer['status'], array(), $answer['body'] )
					: new ConnectException( 'Timeout', new Request( 'GET', '/' ) );
			},
			$request['answers']
		)
	);
	// Another request of the same user saves the check: that changes the database, not the memory of this request.
	$save_check_elsewhere = function ( array $check ) use ( $request ) {
		global $wpdb;
		$row = array(
			'user_id'  => $request['user_id'],
			'meta_key' => $wpdb->get_blog_prefix() . 'monei_payment_methods_check',
		);
		$wpdb->delete( $wpdb->usermeta, $row );
		$wpdb->insert( $wpdb->usermeta, $row + array( 'meta_value' => serialize( $check ) ) );
	};
	$handler              = function ( $call, array $options ) use ( $answers, $request, $save_check_elsewhere, &$result ) {
		// The repository catches every error, also an empty queue: only this list shows a call too many.
		$result['calls'][] = $call->getHeaderLine( 'Authorization' );
		if ( $request['check_during_call'] ) {
			$save_check_elsewhere( $request['check_during_call'] );
		}
		return $answers( $call, $options );
	};
	$fake                 = function ( Container $container ) use ( $handler ) {
		$property = new ReflectionProperty( PaymentMethodsRepository::class, 'handler' );
		$property->setAccessible( true );
		$property->setValue( $container->get( PaymentMethodsRepository::class ), $handler );
		return $container;
	};
	$fake( ContainerProvider::getContainer() );
	add_filter(
		'pre_http_request',
		function ( $response, $args, $url ) use ( &$result ) {
			if ( false === strpos( $url, '/agent-shops/availability' ) && false !== strpos( $url, 'monei' ) ) {
				$result['calls'][] = $url;
			}
			return new WP_Error( 'http_request_failed', 'No network in this check' );
		},
		10,
		3
	);

	// WooCommerce mails the shop admin about a gateway that was turned on.
	add_filter( 'pre_wp_mail', '__return_true' );

	wp_set_current_user( $request['user_id'] );
	$_SERVER['REQUEST_METHOD'] = $request['method'];
	$_GET                      = $request['get'];
	$_POST                     = array();
	if ( $request['nonce'] ) {
		$action                                = 'monei_payment_methods_refresh';
		$_GET['monei_payment_methods_refresh'] = 'valid' === $request['nonce'] ? wp_create_nonce( $action ) : 'wrong';
	}

	// A container that built nothing yet: WooCommerce built the gateways of this process before the check started, and
	// a call of theirs would leave an answer that hides a call now.
	$new_container = function () use ( $fake ) {
		delete_option( 'monei_payment_methods_' . hash( 'sha256', get_option( 'monei_test_apikey' ) ) );
		$container = $fake( new Container( require WC_Monei()->plugin_path() . '/src/Core/container-definitions.php' ) );
		$property  = new ReflectionProperty( ContainerProvider::class, 'container' );
		$property->setAccessible( true );
		$property->setValue( null, $container );
		return $container;
	};

	$param = $request['param'];
	switch ( $request['step'] ) {
		case 'checkout':
			$result['value'] = array_values( preg_grep( '/^(bacs|monei.*)$/', array_keys( WC()->payment_gateways()->get_available_payment_gateways() ) ) );
			sort( $result['value'] );
			break;

		case 'build gateways':
			$container = $new_container();
			$built     = array();
			foreach ( WC_Monei()->add_gateways( array() ) as $gateway ) {
				if ( 'yes' === $gateway->enabled ) {
					$built[] = $gateway->id;
				}
			}
			$result['value'] = $built;
			if ( 'is_available' === $param ) {
				$result['value'] = $container->get( WCGatewayMoneiBizum::class )->is_available();
			}
			break;

		case 'card icon':
			$gateway = $new_container()->get( WCGatewayMoneiCC::class );
			$calls   = count( $result['calls'] );
			if ( $param ) {
				add_filter(
					'woocommerce_monei_icon',
					function () use ( $param ) {
						return $param;
					}
				);
			}
			$icon   = $gateway->get_icon();
			$blocks = ContainerProvider::getContainer()->get( MoneiCCBlocksSupport::class );
			$blocks->initialize();
			$result['value'] = array(
				'calls_to_build' => $calls,
				'icon'           => $icon,
				'brands'         => array_keys( $blocks->get_payment_method_data()['cardBrands'] ),
			);
			break;

		case 'page scripts':
			// WooCommerce asks each Blocks payment method if it is active only when this script is registered.
			wp_register_script( 'wc-blocks', false, array(), '1', true );
			do_action( 'wp_print_scripts' );
			$result['value'] = array(
				'is_active_ran' => wp_script_is( 'wc-monei-apple-google-blocks-integration', 'registered' ),
				'express'       => array_keys( ExpressCheckoutAssets::get_script_data()['methods'] ),
			);
			break;

		case 'blocks express data':
			ExpressCheckoutAssets::get_blocks_script_data();
			break;

		case 'blocks data':
			$result['value'] = array();
			foreach ( array( MoneiAppleGoogleBlocksSupport::class, MoneiPaypalBlocksSupport::class ) as $class ) {
				$blocks = ContainerProvider::getContainer()->get( $class );
				$blocks->initialize();
				$result['value'][] = wp_list_pluck( $blocks->get_payment_method_data()['express']['methods'], 'available' );
			}
			break;

		case 'settings page':
			set_current_screen( 'woocommerce_page_wc-settings' );
			$_GET['page'] = 'wc-settings';
			if ( null !== $param ) {
				// The browser sends each field of the form, not only the changed ones.
				$fields = array();
				if ( isset( $_GET['section'] ) ) {
					$gateway = WC()->payment_gateways()->payment_gateways()[ $_GET['section'] ];
					foreach ( $gateway->get_form_fields() as $key => $field ) {
						$fields[ $gateway->get_field_key( $key ) ] = $gateway->get_option( $key );
					}
				} else {
					foreach ( WC_Admin_Settings::get_settings_pages() as $page ) {
						foreach ( $page instanceof WC_Settings_Page && $_GET['tab'] === $page->get_id() ? $page->get_settings() : array() as $field ) {
							$fields[ $field['id'] ] = get_option( $field['id'], $field['default'] ?? '' );
						}
					}
					$fields['monei_key_fingerprint'] = ConnectHandler::connect_service()->key_fingerprints();
				}
				$_POST = $param + array_filter(
					$fields,
					function ( $value ) {
						return 'no' !== $value;
					}
				) + array(
					'save'     => 'Save changes',
					'_wpnonce' => wp_create_nonce( 'woocommerce-settings' ),
				);
			}
			$_REQUEST = array_merge( $_GET, $_POST );
			// As in a real request: the save on `wp_loaded`, then the notices, then the page.
			( new WC_Admin_Menus() )->save_settings();
			do_action( 'admin_notices' );
			WC_Admin_Settings::output();
			break;

		case 'admin notices':
			set_current_screen( 'dashboard' );
			get_current_screen()->is_block_editor( $param['is_block_editor'] ?? false );
			$GLOBALS['pagenow'] = $param['pagenow'] ?? 'index.php';
			if ( isset( $param['check_before_notices'] ) ) {
				$save_check_elsewhere( $param['check_before_notices'] );
			}
			do_action( 'admin_notices' );
			break;

		case 'switch':
			if ( $param['is_ajax'] ?? false ) {
				add_filter( 'wp_doing_ajax', '__return_true' );
			}
			WC()->payment_gateways()->payment_gateways()['monei_bizum']->update_option( $param['key'], $param['value'] );
			break;

		case 'switch filter':
			$result['value'] = apply_filters( 'pre_update_option_woocommerce_monei_bizum_settings', $param['value'], $param['old_value'], 'woocommerce_monei_bizum_settings' );
			break;

		case 'REST switch':
			$update = new WP_REST_Request( 'PUT', '/wc/v3/payment_gateways/monei_bizum' );
			$update->set_body_params( array( 'enabled' => true ) );
			$result['value'] = rest_do_request( $update )->get_status();
			break;

		case 'connect probe':
			$property = new ReflectionProperty( ConnectService::class, 'probe' );
			$property->setAccessible( true );
			$result['value'] = array_map( $property->getValue( ConnectHandler::connect_service() ), $param );
			break;

		case 'connect callback':
			// The start of the connect stores the state that the broker sends back.
			$url = ConnectHandler::connect_service()->begin( 'https://shop.example.com/wp-admin/admin-post.php?action=monei_connect' );
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			$_GET = array(
				'action' => 'monei_connect',
				'state'  => $query['state'],
				'code'   => 'code',
			);
			do_action( 'admin_post_monei_connect' );
			break;

		case 'disconnect':
			$_REQUEST['_monei_disconnect_nonce'] = wp_create_nonce( 'monei_disconnect' );
			do_action( 'admin_post_monei_disconnect' );
			break;

		case 'pay':
			ini_set( 'zend.exception_ignore_args', '0' );
			wc_load_cart();
			$result['value'] = array(
				'logs'   => array(),
				'errors' => array(),
			);
			add_filter(
				'woocommerce_logger_log_message',
				function ( $message ) use ( &$result ) {
					$result['value']['logs'][] = $message;
					return null;
				}
			);
			add_action(
				'wc_gateway_monei_process_payment_error',
				function ( $error ) use ( &$result ) {
					// Only the texts: the other values can be services of the shop.
					$texts = array( $error->getTraceAsString() );
					$trace = $error->getTrace();
					array_walk_recursive(
						$trace,
						function ( $value ) use ( &$texts ) {
							if ( is_string( $value ) ) {
								$texts[] = $value;
							}
						}
					);
					$result['value']['errors'][] = array(
						'message'      => $error->getMessage(),
						'has_previous' => null !== $error->getPrevious(),
						'trace'        => $texts,
					);
				}
			);
			$gateway = WC()->payment_gateways()->payment_gateways()[ $param['gateway'] ];
			if ( $param['is_new_card'] ?? false ) {
				$_POST['woocommerce-add-payment-method-nonce'] = wp_create_nonce( 'woocommerce-add-payment-method' );
				$result['value']['result']                     = $gateway->add_payment_method()['result'];
			} else {
				$order = wc_create_order( array( 'customer_id' => $request['user_id'] ) );
				$order->set_total( 10 );
				$order->save();
				try {
					$result['value']['result'] = $gateway->process_payment( $order->get_id() )['result'];
				} finally {
					$order->delete( true );
				}
			}
			$result['value']['notices'] = wp_list_pluck( wc_get_notices( 'error' ), 'notice' );
			break;

		default:
			WP_CLI::error( 'Unknown step ' . $request['step'] );
	}
	$result['ended'] = true;
	return;
}

// ---------- The check ----------

const TEST_KEY = 'pk_test_payment_methods_check';
const LIVE_KEY = 'pk_live_payment_methods_check';
const ACCOUNT  = '00000000-0000-4000-8000-0000000c0001';
// A wrong format: it has a line break. Keep it at 15 characters or less: the checks look for both parts.
const BAD_KEY = "pk_bad1\nbad2key";

$bizum_page = array(
	'tab'     => 'checkout',
	'section' => 'monei_bizum',
);
$monei_page = array( 'tab' => 'monei_settings' );

$fails     = array();
$passed    = 0;
$case      = '';
$admin_id  = (int) get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
)[0];
$buyer_id  = 0;
$post_ids  = array();
$broker    = null;
$check_key = 'monei_payment_methods_check';

/** What MONEI answers. */
$list      = function ( array $methods, array $metadata = array() ) {
	return array(
		'status' => 200,
		'body'   => (string) wp_json_encode(
			array(
				'paymentMethods' => $methods,
				'metadata'       => (object) $metadata,
			)
		),
	);
};
$none      = array(
	'status' => 400,
	'body'   => '{"message":"No payment methods"}',
);
$rejected  = array(
	'status' => 401,
	'body'   => '{"message":"Unauthorized"}',
);
$no_answer = null;

$same    = function ( string $what, $expected, $actual ) use ( &$fails, &$passed, &$case ) {
	if ( $expected === $actual ) {
		++$passed;
		return;
	}
	$fails[] = "$case: $what is " . wp_json_encode( $actual ) . ', not ' . wp_json_encode( $expected );
};
$has     = function ( string $text, array $result ) use ( $same ) {
	$same( "\"$text\" on the page", true, false !== strpos( $result['output'], $text ) );
};
$has_not = function ( string $text, array $result ) use ( $same ) {
	$same( "\"$text\" on the page", false, false !== strpos( $result['output'], $text ) );
};

/** The style of the notice that holds a text. */
$style   = function ( string $text, array $result ) {
	return preg_match( '~<div class="notice notice-(\w+) inline">\s*<p>\s*' . preg_quote( $text, '~' ) . '~', $result['output'], $match ) ? $match[1] : null;
};

/** Run one request of the shop. */
$run = function ( string $step, array $answers = array(), $param = null, array $request = array() ) use ( &$fails, &$case, $admin_id ) {
	$is_route = in_array( $step, array( 'connect callback', 'disconnect' ), true );
	$is_admin = $is_route || in_array( $step, array( 'settings page', 'admin notices' ), true );
	$request += array(
		'step'      => $step,
		'answers'   => $answers,
		'param'     => $param,
		'user_id'   => in_array( $step, array( 'checkout', 'build gateways', 'card icon', 'page scripts', 'blocks express data', 'blocks data' ), true ) ? 0 : $admin_id,
		'method'    => 'settings page' === $step && null !== $param ? 'POST' : 'GET',
		'get'       => array(),
		'nonce'     => '',
		'constants' => array(),
		// The gateways to check that another request of the user saves while MONEI answers this one.
		'check_during_call' => null,
	);
	// With exit_error, a failed child would halt this process before `finally` restores the options.
	$child  = WP_CLI::runcommand(
		'eval-file ' . escapeshellarg( __FILE__ ) . ' request ' . base64_encode( (string) wp_json_encode( $request ) ) . ' --context=' . ( $is_admin ? 'admin' : 'cli' ),
		array(
			'launch'     => true,
			'return'     => 'all',
			'exit_error' => false,
		)
	);
	$parts  = explode( 'RESULT:', $child->stdout );
	$result = json_decode( (string) base64_decode( $parts[1] ?? '' ), true );
	// A redirect also ends a process, with status 0 and no output. Only the connect routes may do that.
	if ( 0 !== $child->return_code || ! is_array( $result ) || $is_route === $result['ended'] ) {
		$fails[] = "$case: the step \"$step\" failed: " . trim( $child->stderr );
		$result  = array(
			'calls'  => array( 'failed step' ),
			'value'  => null,
			'output' => '',
		);
	}
	// The child wrote to the database.
	wp_cache_flush();
	return $result;
};

/** The rows of options, past the filters that change what get_option() returns. */
$rows = function ( string $where ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- Literals of this check.
	return $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE $where", ARRAY_A );
};

$entry_name = function ( string $api_key ) {
	return 'monei_payment_methods_' . hash( 'sha256', $api_key );
};
/** The payment methods that are stored for a key. Null when nothing is stored. */
$stored = function ( string $api_key ) use ( $entry_name ) {
	$entry = get_option( $entry_name( $api_key ) );
	return is_array( $entry ) ? $entry['list']['paymentMethods'] ?? array() : null;
};
$checked = function () use ( $check_key, $admin_id ) {
	wp_cache_flush();
	$check = get_user_option( $check_key, $admin_id );
	return is_array( $check ) ? $check['gateway_ids'] : null;
};

$settings = array(
	'monei_apikey_mode'                       => 'test',
	'monei_test_apikey'                       => TEST_KEY,
	'monei_test_accountid'                    => ACCOUNT,
	'monei_live_apikey'                       => LIVE_KEY,
	'monei_live_accountid'                    => ACCOUNT,
	'monei_orderdo'                           => 'processing',
	'monei_pre_authorize'                     => 'no',
	'monei_log_level'                         => '3',
	'monei_webmcp_enabled'                    => 'yes',
	'woocommerce_monei_settings'              => array( 'enabled' => 'yes' ),
	'woocommerce_monei_bizum_settings'        => array( 'enabled' => 'yes' ),
	'woocommerce_monei_paypal_settings'       => array( 'enabled' => 'no' ),
	'woocommerce_monei_apple_google_settings' => array( 'enabled' => 'no' ),
	'woocommerce_monei_mbway_settings'        => array( 'enabled' => 'no' ),
	'woocommerce_monei_multibanco_settings'   => array( 'enabled' => 'no' ),
);
$shop     = array(
	'woocommerce_currency'          => 'EUR',
	'woocommerce_bacs_settings'     => array( 'enabled' => 'yes' ),
	'hide-new-version-monei-notice' => 'yes',
	// Without a profile, WooCommerce redirects its own pages to the setup wizard.
	'woocommerce_onboarding_profile' => array( 'skipped' => true ),
	'time_format'                   => 'H:i',
	'timezone_string'               => 'Asia/Tokyo',
	'woocommerce_coming_soon'       => 'no',
	// The tests WordPress has no rewrite rules.
	'permalink_structure'           => '',
);
$owned    = "option_name LIKE 'monei\\_%' OR option_name LIKE 'woocommerce\\_monei%' OR option_name LIKE '\\_transient%monei%'"
	. " OR option_name IN ( 'woocommerce_queue_flush_rewrite_rules', '" . implode( "', '", array_keys( $shop ) ) . "' )";

$delete_owned = function () use ( $owned ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- Literals of this check.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE $owned" );
	wp_cache_flush();
};
/** Start a case: the seeds with its changes, and nothing stored. Null deletes an option. */
$start = function ( string $name, array $changes = array() ) use ( &$case, $delete_owned, $settings, $shop, $admin_id, $check_key ) {
	$case = $name;
	$delete_owned();
	delete_user_option( $admin_id, $check_key );
	// WooCommerce sets it on activation. It redirects the next admin request to the setup wizard.
	delete_transient( '_wc_activation_redirect' );
	foreach ( array_filter( array_merge( $settings, $shop, $changes ), fn( $value ) => null !== $value ) as $option => $value ) {
		update_option( $option, $value );
	}
	ContainerProvider::getContainer()->get( ApiKeyService::class )->update_keys();
};
/** Let a checkout store an answer. The next checkout is then not due. */
$store = function ( ?array $answer, string $api_key = TEST_KEY ) use ( $run, $same, $entry_name ) {
	$same( 'the call that stores an answer', array( $api_key ), $run( 'checkout', array( $answer ) )['calls'] );
	$entry = get_option( $entry_name( $api_key ) );
	$same( 'a stored answer that is not due', true, is_array( $entry ) && $entry['next_call'] > time() + 10 );
};
/** The settings after a save are the seeds with these changes. */
$settings_are = function ( array $changes = array() ) use ( $same, $rows, $settings ) {
	$expected = array_merge( $settings, $changes );
	$actual   = array_map( 'maybe_unserialize', wp_list_pluck( $rows( "option_name IN ( '" . implode( "', '", array_keys( $settings ) ) . "' )" ), 'option_value', 'option_name' ) );
	ksort( $expected );
	ksort( $actual );
	$same( 'the settings', $expected, $actual );
};

$all_gateways_on = array_fill_keys( preg_grep( '/_settings$/', array_keys( $settings ) ), array( 'enabled' => 'yes' ) );
$recent_change   = 'Changed it in MONEI less than a minute ago? Try again in a minute.';
$bizum_is_off    = "Not on in MONEI: Bizum. Turn on payment methods in the MONEI Dashboard. $recent_change";
$no_answer_text  = 'MONEI did not answer. Try again in a minute. If this continues, enter the API key again in the MONEI settings.';
$rejected_notice = 'The plugin asks MONEI again by itself.';
$bizum_form      = 'name="woocommerce_monei_bizum_enabled"';
$refresh_button  = '>Refresh payment methods</a>';
$dashboard_link  = '>Go to Dashboard</a>';

// A call before a step sets its handler must not reach MONEI. The connect broker is not HTTPS.
putenv( 'HTTPS_PROXY=http://127.0.0.1:9' );

$saved_rows  = $rows( $owned );
$saved_check = get_user_option( $check_key, $admin_id );

try {
	// ----- The checkout and the pages of the shop -----

	$start( 'checkout with a good answer' );
	$result = $run( 'checkout', array( $list( array( 'card' ) ) ) );
	$same( 'the list of payment methods', array( 'bacs', 'monei' ), $result['value'] );

	$start( 'checkout in an outage with nothing stored' );
	$result = $run( 'checkout', array( $no_answer ) );
	$same( 'the list of payment methods', array( 'bacs' ), $result['value'] );
	$same( 'the calls', array( TEST_KEY ), $result['calls'] );

	$start( 'building the gateways', $all_gateways_on );
	$result = $run( 'build gateways', array( $list( array( 'bizum' ) ) ) );
	$same( 'the gateways that are on', array( 'monei', 'monei_apple_google', 'monei_bizum', 'monei_paypal', 'monei_multibanco', 'monei_mbway' ), $result['value'] );
	$same( 'the calls', array(), $result['calls'] );
	$result = $run( 'build gateways', array( $list( array( 'bizum' ) ) ), 'is_available' );
	$same( 'is_available()', true, $result['value'] );
	$same( 'the calls with is_available()', array( TEST_KEY ), $result['calls'] );

	$start( 'card icon' );
	// JCB is not in the brands that the plugin shows without an answer.
	$result = $run( 'card icon', array( $list( array( 'card' ), array( 'card' => array( 'brands' => array( 'visa', 'jcb' ) ) ) ) ) );
	$same(
		'the icon with card brands',
		array(
			'calls_to_build' => 0,
			'icon'           => '',
			'brands'         => array( 'visa', 'jcb', 'default' ),
		),
		$result['value']
	);
	$same( 'the calls', array( TEST_KEY ), $result['calls'] );
	$start( 'card icon without card brands' );
	$no_brands = $list( array( 'card' ), array( 'card' => array( 'brands' => array() ) ) );
	$result    = $run( 'card icon', array( $no_brands ) );
	$same( 'the MONEI cards icon', 1, preg_match( '~^<img src="[^"]+/public/images/monei-cards\.svg" alt="MONEI" class="monei-icons-cc" />$~', $result['value']['icon'] ) );
	$start( 'card icon with the filter of a merchant' );
	$result = $run( 'card icon', array( $no_brands ), 'https://shop.example.com/cards.png' );
	$same( 'the icon', '<img src="https://shop.example.com/cards.png" alt="MONEI" class="monei-icons-cc" />', $result['value']['icon'] );

	$wallets_on = array(
		'woocommerce_monei_apple_google_settings' => array( 'enabled' => 'yes' ),
		'woocommerce_monei_paypal_settings'       => array( 'enabled' => 'yes' ),
	);
	$start( 'the scripts that every page registers', $wallets_on );
	$result = $run( 'page scripts', array( $list( array( 'applePay' ) ) ) );
	$same(
		'the guarded code',
		array(
			'is_active_ran' => true,
			'express'       => array( 'payment_request', 'paypal' ),
		),
		$result['value']
	);
	$same( 'the calls', array(), $result['calls'] );
	$same( 'the calls of the express data for Blocks', array( TEST_KEY ), $run( 'blocks express data', array( $list( array( 'applePay' ) ) ) )['calls'] );

	foreach (
		array(
			'applePay'  => array(
				'payment_request' => true,
				'paypal'          => false,
			),
			'googlePay' => array(
				'payment_request' => true,
				'paypal'          => false,
			),
			'paypal'    => array(
				'payment_request' => false,
				'paypal'          => true,
			),
		) as $method => $available
	) {
		$start( "express wallets with only $method", $wallets_on );
		$same( 'the available wallets in both Blocks classes', array( $available, $available ), $run( 'blocks data', array( $list( array( $method ) ) ) )['value'] );
	}

	// ----- The settings page of a method -----

	$start( 'an account with only Google Pay', $wallets_on );
	$result = $run(
		'settings page',
		array( $list( array( 'googlePay' ) ) ),
		null,
		array(
			'get' => array(
				'tab'     => 'checkout',
				'section' => 'monei_apple_google',
			),
		)
	);
	$has( "Not on in MONEI: Apple Pay. Turn on payment methods in the MONEI Dashboard. $recent_change", $result );
	$same( 'the number of notices', 1, substr_count( $result['output'], 'Not on in MONEI' ) );
	$result = $run(
		'settings page',
		array( $list( array( 'googlePay' ) ) ),
		null,
		array(
			'get'   => $monei_page,
			'nonce' => 'valid',
		)
	);
	$has( 'On in MONEI: Google Pay. ', $result );

	$start( 'the method page sees a method that was just turned on' );
	$store( $list( array( 'card' ) ) );
	$result = $run( 'settings page', array( $list( array( 'card', 'bizum' ) ) ), null, array( 'get' => $bizum_page ) );
	$same( 'the calls', array( TEST_KEY ), $result['calls'] );
	$has_not( 'Not on in MONEI', $result );
	$has( $bizum_form, $result );
	$same( 'the stored list', array( 'card', 'bizum' ), $stored( TEST_KEY ) );

	$start( 'the method page of a method that is off' );
	$result = $run( 'settings page', array( $list( array( 'card' ) ) ), null, array( 'get' => $bizum_page ) );
	$has( $bizum_is_off, $result );
	$has( $dashboard_link, $result );
	$has( $bizum_form, $result );

	$start( 'the method page in an outage' );
	$store( $list( array( 'card' ) ) );
	$result = $run( 'settings page', array( $no_answer ), null, array( 'get' => $bizum_page ) );
	$same( 'the style of the notice', 'warning', $style( $no_answer_text, $result ) );
	$has_not( 'Not on in MONEI', $result );
	$has_not( $dashboard_link, $result );
	$has( $bizum_form, $result );

	$start( 'the method page with a rejected key' );
	$store( $rejected );
	$result = $run( 'settings page', array( $rejected ), null, array( 'get' => $bizum_page ) );
	$same( 'the notices about the key', 1, substr_count( $result['output'], 'MONEI rejected the API key.' ) );
	$same( 'the style of the notice', 'error', $style( 'MONEI rejected the API key.', $result ) );
	$has( $dashboard_link, $result );
	$has_not( $rejected_notice, $result );
	$has( $bizum_form, $result );
	$result = $run( 'admin notices' );
	$has( 'MONEI rejected the API key.', $result );
	$has( $rejected_notice, $result );
	$same( 'the calls of another admin page', array(), $result['calls'] );

	$start( 'a currency that MONEI does not support', array( 'woocommerce_currency' => 'JPY' ) );
	$both = $list( array( 'card', 'bizum' ) );
	$same( 'the list of payment methods', array( 'bacs' ), $run( 'checkout', array( $both ) )['value'] );
	$result = $run( 'settings page', array( $both ), null, array( 'get' => $bizum_page ) );
	$has( 'MONEI only support EUROS, USD &amp; GBP currencies.', $result );
	$has_not( $bizum_form, $result );
	$same( 'the calls of the method page', array(), $result['calls'] );

	foreach (
		array(
			'a currency that MONEI does not support' => array( 'woocommerce_currency' => 'JPY' ),
			'no account ID'                          => array( 'monei_test_accountid' => '' ),
		) as $name => $change
	) {
		$start( "a method page that does not ask MONEI, with $name and a rejected key" );
		$store( $rejected );
		foreach ( $change as $option => $value ) {
			update_option( $option, $value );
		}
		$has( $rejected_notice, $run( 'settings page', array(), null, array( 'get' => $bizum_page ) ) );
	}

	// ----- A save of the settings -----

	$start( 'a save of the mode and the key together', array( 'monei_apikey_mode' => 'live' ) );
	$store( $list( array( 'card' ) ), LIVE_KEY );
	update_option( 'monei_apikey_mode', 'test' );
	$store( $list( array( 'card', 'paypal' ) ) );
	$new_key = array(
		'monei_apikey_mode' => 'live',
		'monei_live_apikey' => 'pk_live_new',
	);
	$result  = $run( 'settings page', array( $list( array( 'card', 'bizum' ) ) ), $new_key, array( 'get' => $monei_page ) );
	$same( 'the calls', array( 'pk_live_new' ), $result['calls'] );
	$same( 'the list of the new key', array( 'card', 'bizum' ), $stored( 'pk_live_new' ) );
	$same( 'the list of the replaced key', null, $stored( LIVE_KEY ) );
	$same( 'the list of the key of the other mode', array( 'card', 'paypal' ), $stored( TEST_KEY ) );
	$settings_are( $new_key );

	$new_account = array( 'monei_test_accountid' => '00000000-0000-4000-8000-0000000c0003' );
	foreach (
		array(
			'no answer'                => array( $no_answer, $no_answer_text ),
			'all methods off'          => array( $none, "No payment method is on in MONEI. Turn on payment methods in the MONEI Dashboard. $recent_change" ),
			'a rejected key'           => array( $rejected, 'MONEI rejected the API key.' ),
			'a list that lacks Bizum'  => array( $list( array( 'card' ) ), $bizum_is_off ),
			'a list with both methods' => array( $list( array( 'card', 'bizum' ) ), '' ),
		) as $name => list( $answer, $text )
	) {
		$start( "a save with $name" );
		$result = $run( 'settings page', array( $answer ), $new_account, array( 'get' => $monei_page ) );
		$same( 'the calls', array( TEST_KEY ), $result['calls'] );
		$has( 'Your settings have been saved.', $result );
		$settings_are( $new_account );
		if ( '' === $text ) {
			$has_not( 'on in MONEI', $result );
		} else {
			$has( $text, $result );
		}
	}

	$start( 'a save with no answer after a rejected key' );
	$store( $rejected );
	$result = $run( 'settings page', array( $no_answer ), $new_account, array( 'get' => $monei_page ) );
	$has( $no_answer_text, $result );
	$has_not( $rejected_notice, $result );

	$start( 'a save of the account ID while the stored list is fresh' );
	$store( $list( array( 'card' ) ) );
	$result = $run( 'settings page', array( $list( array( 'card', 'bizum' ) ) ), $new_account, array( 'get' => $monei_page ) );
	$same( 'the calls', array( TEST_KEY ), $result['calls'] );
	$same( 'the stored list', array( 'card', 'bizum' ), $stored( TEST_KEY ) );

	$start( 'a save of the log level' );
	$result = $run( 'settings page', array( $list( array( 'card' ) ) ), array( 'monei_log_level' => '1' ), array( 'get' => $monei_page ) );
	$same( 'the calls', array(), $result['calls'] );
	$has( 'Your settings have been saved.', $result );
	$settings_are( array( 'monei_log_level' => '1' ) );

	$start( 'a save of the Bizum page without an account ID', array( 'monei_test_accountid' => '' ) );
	$result = $run( 'settings page', array( $list( array( 'card' ) ) ), array( 'woocommerce_monei_bizum_title' => 'New title' ), array( 'get' => $bizum_page ) );
	$has( 'MONEI API Key or Account ID is missing. The checkout does not show this payment method until you add them.', $result );
	$bizum = maybe_unserialize( $rows( "option_name = 'woocommerce_monei_bizum_settings'" )[0]['option_value'] );
	$same( 'the title', 'New title', $bizum['title'] ?? null );
	$same( 'the switch', 'yes', $bizum['enabled'] );
	$same( 'the calls', array(), $result['calls'] );

	// ----- The switch of a method -----

	$both_on    = array( $list( array( 'card', 'bizum' ) ) );
	$turn_on    = array(
		'key'   => 'enabled',
		'value' => 'yes',
	);
	$turn_off   = array(
		'key'   => 'enabled',
		'value' => 'no',
	);
	$bizum_off  = array( 'woocommerce_monei_bizum_settings' => array( 'enabled' => 'no' ) );
	$is_enabled = function () use ( $rows ) {
		return maybe_unserialize( $rows( "option_name = 'woocommerce_monei_bizum_settings'" )[0]['option_value'] )['enabled'];
	};
	foreach (
		array(
			'with stored settings' => array( array(), $turn_off ),
			'without settings'     => array( array( 'woocommerce_monei_bizum_settings' => null ), $turn_on ),
		) as $name => list( $changes, $switch )
	) {
		$start( "the switch of a gateway $name", $changes );
		$store( $list( array( 'card' ) ) );
		$same( 'the calls', array( TEST_KEY ), $run( 'switch', $both_on, $switch )['calls'] );
		$same( 'the stored list', array( 'card', 'bizum' ), $stored( TEST_KEY ) );
		$same( 'the switch', $switch['value'], $is_enabled() );
	}

	$start( 'a change of the title of a gateway' );
	$title = array(
		'key'   => 'title',
		'value' => 'New title',
	);
	$same( 'the calls', array(), $run( 'switch', $both_on, $title )['calls'] );
	$same( 'the title', 'New title', maybe_unserialize( $rows( "option_name = 'woocommerce_monei_bizum_settings'" )[0]['option_value'] )['title'] );

	$start( 'the switch by a script without a user' );
	$same( 'the calls', array(), $run( 'switch', $both_on, $turn_off, array( 'user_id' => 0 ) )['calls'] );
	$same( 'the switch', 'no', $is_enabled() );

	$start( 'the switch in a shop without an account ID', array( 'monei_test_accountid' => '' ) );
	$same( 'the calls', array(), $run( 'switch', $both_on, $turn_off )['calls'] );
	$same( 'the switch', 'no', $is_enabled() );

	$change = array(
		'value'     => array(
			'enabled' => 'yes',
			'title'   => 'Bizum',
			'custom'  => array( 'a' => 1 ),
		),
		'old_value' => array( 'enabled' => 'no' ),
	);
	foreach (
		array(
			'a good answer' => $list( array( 'card' ) ),
			'no answer'     => $no_answer,
		) as $name => $answer
	) {
		$start( "the settings that the switch saves with $name" );
		$result = $run( 'switch filter', array( $answer ), $change );
		$same( 'the calls', array( TEST_KEY ), $result['calls'] );
		$same( 'the settings', $change['value'], $result['value'] );
	}

	// ----- The notice after a switch that shows no page -----

	$only_card    = array( $list( array( 'card' ) ) );
	$start_switch = function ( string $name ) use ( $start, $run, $same, $checked, $bizum_off, $only_card, $turn_on ) {
		$start( $name, $bizum_off );
		$same( 'the calls of the switch', array( TEST_KEY ), $run( 'switch', $only_card, $turn_on + array( 'is_ajax' => true ) )['calls'] );
		$same( 'the gateways to check after the switch', array( 'monei_bizum' ), $checked() );
	};

	$start_switch( 'the switch in the payments list' );
	$check = get_user_option( $check_key, $admin_id );
	foreach (
		array(
			'WooCommerce Home'  => array( null, array( 'page' => 'wc-admin' ) ),
			'the block editor'  => array( array( 'is_block_editor' => true ), array() ),
			'the site editor'   => array( array( 'pagenow' => 'site-editor.php' ), array() ),
			'the MONEI page'    => array( null, array( 'page' => 'wc-settings' ) + $monei_page ),
			'the page of Bizum' => array( null, array( 'page' => 'wc-settings' ) + $bizum_page ),
		) as $name => list( $param, $get )
	) {
		update_user_option( $admin_id, $check_key, $check );
		$result = $run( 'admin notices', $only_card, $param, array( 'get' => $get ) );
		$has_not( 'on in MONEI', $result );
		$same( "the calls of the notice on $name", array(), $result['calls'] );
		$same( "the gateways to check after $name", array( 'monei_bizum' ), $checked() );
	}
	$result = $run( 'admin notices', $only_card );
	$has( $bizum_is_off, $result );
	$same( 'the calls of the next page', array( TEST_KEY ), $result['calls'] );
	$same( 'the gateways to check after the notice', null, $checked() );
	$result = $run( 'admin notices', $only_card );
	$has_not( 'on in MONEI', $result );
	$same( 'the calls after the notice', array(), $result['calls'] );

	$start_switch( 'a method that is on in MONEI by the next page' );
	$result = $run( 'admin notices', $both_on );
	$has_not( 'on in MONEI', $result );
	$same( 'the calls', array( TEST_KEY ), $result['calls'] );
	$same( 'the gateways to check', null, $checked() );

	$start_switch( 'no answer on the next page' );
	$result = $run( 'admin notices', array( $no_answer ) );
	$has_not( 'MONEI did not answer', $result );
	$has_not( 'on in MONEI', $result );
	$same( 'the calls', array( TEST_KEY ), $result['calls'] );
	$same( 'the gateways to check', array( 'monei_bizum' ), $checked() );
	$same( 'the calls of the page after it', array(), $run( 'admin notices', $only_card )['calls'] );
	$check = get_user_option( $check_key, $admin_id );
	update_user_option( $admin_id, $check_key, array( 'next_call' => time() ) + $check );
	$result = $run( 'admin notices', $only_card );
	$has( $bizum_is_off, $result );
	$same( 'the calls after the wait', array( TEST_KEY ), $result['calls'] );

	$start_switch( 'a method that is off in WooCommerce again by the next page' );
	$run( 'switch', $only_card, $turn_off + array( 'is_ajax' => true ) );
	$result = $run( 'admin notices', $only_card );
	$has_not( 'on in MONEI', $result );
	$same( 'the calls', array(), $result['calls'] );
	$same( 'the gateways to check', null, $checked() );

	$paypal_on        = array( 'woocommerce_monei_paypal_settings' => array( 'enabled' => 'yes' ) );
	$check_of         = function ( string ...$gateway_ids ) {
		return array(
			'gateway_ids' => $gateway_ids,
			'next_call'   => 0,
		);
	};
	$paypal_meanwhile = array( 'check_during_call' => $check_of( 'monei_bizum', 'monei_paypal' ) );
	foreach (
		array(
			'a good answer' => array( $only_card, array( 'monei_paypal' ) ),
			'no answer'     => array( array( $no_answer ), array( 'monei_bizum', 'monei_paypal' ) ),
		) as $name => list( $answers, $left )
	) {
		$start( "a switch of PayPal while a page asks MONEI about Bizum, with $name", $paypal_on );
		update_user_option( $admin_id, $check_key, $check_of( 'monei_bizum' ) );
		$result = $run( 'admin notices', $answers, null, $paypal_meanwhile );
		$same( 'the calls', array( TEST_KEY ), $result['calls'] );
		$has_not( 'PayPal', $result );
		$same( 'the gateways to check', $left, $checked() );
	}

	$start( 'a switch of PayPal while a page loads, with Bizum off in WooCommerce again', $bizum_off + $paypal_on );
	update_user_option( $admin_id, $check_key, $check_of( 'monei_bizum' ) );
	$result = $run( 'admin notices', $only_card, array( 'check_before_notices' => $check_of( 'monei_bizum', 'monei_paypal' ) ) );
	$same( 'the calls', array(), $result['calls'] );
	$same( 'the gateways to check', array( 'monei_paypal' ), $checked() );

	$start( 'a switch of PayPal while the switch of Bizum asks MONEI', $bizum_off + $paypal_on );
	$run( 'switch', $only_card, $turn_on + array( 'is_ajax' => true ), array( 'check_during_call' => $check_of( 'monei_paypal' ) ) );
	$same( 'the gateways to check', array( 'monei_paypal', 'monei_bizum' ), $checked() );

	$start( 'a page that asks MONEI after a switch, with a rejected key in the storage' );
	$store( $rejected );
	update_user_option( $admin_id, $check_key, $check_of( 'monei_bizum' ) );
	$result = $run( 'admin notices', $only_card );
	$same( 'the calls', array( TEST_KEY ), $result['calls'] );
	$has( $bizum_is_off, $result );
	$has_not( 'MONEI rejected the API key.', $result );

	$start( 'the switch through the REST API', $bizum_off );
	$result = $run( 'REST switch', $only_card, null, array( 'constants' => array( 'REST_REQUEST' => true ) ) );
	$same( 'the status', 200, $result['value'] );
	$same( 'the calls', array( TEST_KEY ), $result['calls'] );
	$same( 'the switch', 'yes', $is_enabled() );
	$same( 'the gateways to check', array( 'monei_bizum' ), $checked() );

	// ----- The refresh button -----

	$click = array(
		'get'   => $monei_page,
		'nonce' => 'valid',
	);
	$start( 'a click on the button during a pause' );
	$store( $rejected );
	$same( 'the calls of a checkout during the pause', array(), $run( 'checkout', $both_on )['calls'] );
	$before = gmdate( 'H:i', time() + 9 * HOUR_IN_SECONDS );
	$result = $run( 'settings page', array( $list( array( 'card', 'bizum', 'methodOfTheFuture' ) ) ), null, $click );
	$after  = gmdate( 'H:i', time() + 9 * HOUR_IN_SECONDS );
	$same( 'the calls', array( TEST_KEY ), $result['calls'] );
	$same( 'the text', 1, preg_match( '/MONEI answered at (\d\d:\d\d)\. On in MONEI: Card, Bizum\. ' . preg_quote( $recent_change, '/' ) . '/', $result['output'], $match ) );
	$same( 'the style of the notice', 'success', $style( 'MONEI answered at ', $result ) );
	$has_not( $rejected_notice, $result );
	$same( 'the time of the shop', true, in_array( $match[1] ?? '', array( $before, $after ), true ) );
	$same( 'an unknown method on the page', false, false !== stripos( $result['output'], 'methodOfTheFuture' ) );
	$result = $run( 'checkout', array( $no_answer ) );
	$same( 'the list of payment methods at the checkout', array( 'bacs', 'monei', 'monei_bizum' ), $result['value'] );
	$same( 'the calls of the checkout', array(), $result['calls'] );

	$start( 'a click on the button for an account with only a method that the plugin does not know' );
	$result = $run( 'settings page', array( $list( array( 'methodOfTheFuture' ) ) ), null, $click );
	$same( 'the style of the notice', 'warning', $style( 'MONEI answered at ', $result ) );
	$has( 'Not on in MONEI: Card, ', $result );

	$start( 'the URL of an earlier click without an account ID, with a rejected key' );
	$store( $rejected );
	update_option( 'monei_test_accountid', '' );
	$result = $run( 'settings page', array(), null, $click );
	$same( 'the calls', array(), $result['calls'] );
	$has( $rejected_notice, $result );

	$start( 'a click on the button in an outage' );
	$result = $run( 'settings page', array( $no_answer ), null, $click );
	$same( 'the calls', array( TEST_KEY ), $result['calls'] );
	$has( $no_answer_text, $result );
	$has_not( 'MONEI answered at', $result );

	$buyer_id = wp_insert_user(
		array(
			'user_login' => 'monei-payment-methods-check',
			'user_pass'  => wp_generate_password(),
			'role'       => 'customer',
		)
	);
	foreach (
		array(
			'a buyer with a valid nonce'               => array( 'user_id' => $buyer_id ),
			'an admin with a wrong nonce'              => array( 'nonce' => 'wrong' ),
			'an admin who only opens the page'         => array( 'nonce' => '' ),
			'a POST by an admin with a valid nonce'    => array( 'method' => 'POST' ),
		) as $name => $changes
	) {
		$start( "no refresh for $name" );
		$result = $run( 'settings page', $both_on, null, $changes + $click );
		$same( 'the calls', array(), $result['calls'] );
		$has( $refresh_button, $result );
		$has_not( 'MONEI answered at', $result );
	}

	// ----- An API key with a wrong format -----

	$bad_key         = array( 'monei_test_apikey' => BAD_KEY );
	$has_no_test_key = function ( string $what, $value ) use ( $same ) {
		$text = is_string( $value ) ? $value : print_r( $value, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		$same( "the test key in $what", false, false !== strpos( $text, 'pk_bad1' ) || false !== strpos( $text, 'bad2key' ) );
	};
	$not_available   = 'This payment method is not available now.';
	foreach (
		array(
			'a card payment'  => array( 'gateway' => 'monei' ),
			'a Bizum payment' => array( 'gateway' => 'monei_bizum' ),
			'a new card'      => array(
				'gateway'     => 'monei',
				'is_new_card' => true,
			),
		) as $name => $payment
	) {
		$start( "$name with a key of a wrong format", $bad_key );
		$paid = $run( 'pay', array(), $payment )['value'] ?? array(
			'result'  => null,
			'notices' => array(),
			'logs'    => array(),
			'errors'  => array(),
		);
		$same( 'the result', 'failure', $paid['result'] );
		$same( 'the notices', array( $not_available ), $paid['notices'] );
		$same( 'a log line about the key', true, (bool) preg_grep( '/The API key of the shop is not valid/', $paid['logs'] ) );
		$has_no_test_key( 'the logs', $paid['logs'] );
		$same( 'the number of errors for other plugins', isset( $payment['is_new_card'] ) ? 0 : 1, count( $paid['errors'] ) );
		foreach ( $paid['errors'] as $error ) {
			$same( 'the error', $not_available, $error['message'] );
			$same( 'a previous error', false, $error['has_previous'] );
			$has_no_test_key( 'the error', $error['trace'] );
		}
	}

	$start( 'the shop with a key of a wrong format', $bad_key + $wallets_on );
	$same( 'the gateways that are on', array( 'monei', 'monei_apple_google', 'monei_bizum', 'monei_paypal' ), $run( 'build gateways' )['value'] );
	$same( 'the list of payment methods', array( 'bacs' ), $run( 'checkout' )['value'] );
	$none_available = array_fill_keys( array( 'payment_request', 'paypal' ), false );
	$same( 'the available wallets in both Blocks classes', array( $none_available, $none_available ), $run( 'blocks data' )['value'] );
	$same( 'the status for a connect', array( 0 ), $run( 'connect probe', array(), array( BAD_KEY ) )['value'] );

	$product = new WC_Product_Simple();
	$product->set_name( 'Key format product' );
	$product->set_regular_price( '10' );
	$product->set_virtual( true );
	$post_ids[] = $product->save();
	$classic    = wp_insert_post(
		array(
			'post_title'   => 'Key format checkout',
			'post_status'  => 'publish',
			'post_type'    => 'page',
			'post_content' => '[woocommerce_checkout]',
		)
	);
	$post_ids[] = $classic;
	$cookies    = array();
	/** Open a page of the shop as a buyer. */
	$visit = function ( string $query ) use ( &$cookies, $same ) {
		$home     = wp_parse_url( home_url() );
		$response = wp_remote_get(
			"http://tests-wordpress/?$query",
			array(
				'headers'     => array( 'Host' => $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) ),
				'cookies'     => $cookies,
				'redirection' => 0,
				'timeout'     => 60,
			)
		);
		$cookies  = array_merge( $cookies, wp_remote_retrieve_cookies( $response ) );
		$same( "the status of the page \"$query\"", 200, wp_remote_retrieve_response_code( $response ) );
		return array( 'output' => wp_remote_retrieve_body( $response ) );
	};
	$start( 'the pages of the shop with a good key, then with a key of a wrong format' );
	$store( $list( array( 'card' ) ) );
	$visit( 'add-to-cart=' . $product->get_id() );
	$result = $visit( "page_id=$classic" );
	$has( 'id="payment_method_bacs"', $result );
	$has( 'id="payment_method_monei"', $result );
	update_option( 'monei_test_apikey', BAD_KEY );
	foreach (
		array(
			'post_type=product'                      => 'Key format product',
			'page_id=' . wc_get_page_id( 'cart' )     => 'wp-block-woocommerce-cart',
			'page_id=' . wc_get_page_id( 'checkout' ) => 'wp-block-woocommerce-checkout',
			"page_id=$classic"                       => 'id="payment_method_bacs"',
		) as $query => $text
	) {
		$result = $visit( $query );
		$has( $text, $result );
		$has( '</html>', $result );
		$has_not( 'id="payment_method_monei', $result );
		$has_no_test_key( "the page \"$query\"", $result['output'] );
	}
	$cart = json_decode( $visit( 'rest_route=/wc/store/v1/cart' )['output'], true );
	$same( 'the payment methods of the Blocks checkout', array( 'bacs' ), $cart['payment_methods'] ?? null );

	$start( 'the settings pages with a key of a wrong format', $bad_key + $wallets_on );
	$has( $refresh_button, $run( 'settings page', array(), null, array( 'get' => $monei_page ) ) );
	$result = $run( 'settings page', array(), null, array( 'get' => $bizum_page ) );
	$has( $no_answer_text, $result );
	$has( $bizum_form, $result );
	$has_no_test_key( 'the page of Bizum', $result['output'] );
	foreach (
		array(
			'monei_bizum'        => 'Your settings have been saved.',
			// WooCommerce shows an error in place of that text. This save also registers the domain at MONEI.
			'monei_apple_google' => 'Apple Pay domain registration failed. Please check the logs.',
		) as $section => $text
	) {
		$get    = array(
			'tab'     => 'checkout',
			'section' => $section,
		);
		$result = $run( 'settings page', array(), array( "woocommerce_{$section}_title" => 'New title' ), array( 'get' => $get ) );
		$has( $text, $result );
		$has_no_test_key( "the page after a save of $section", $result['output'] );
		$same( "the title of $section", 'New title', get_option( "woocommerce_{$section}_settings" )['title'] ?? null );
	}
	// A browser sends a text field without line breaks.
	$result = $run( 'settings page', array( $rejected ), array( 'monei_test_apikey' => 'pk_bad1bad2key' ), array( 'get' => $monei_page ) );
	$has( 'Your settings have been saved.', $result );
	$same( 'the calls after a save of the MONEI page', array( 'pk_bad1bad2key' ), $result['calls'] );

	// ----- Connect with MONEI -----

	$start( 'the check of a new key in a connect' );
	$new_keys = array( 'mk_test_methods', 'mk_test_none', 'mk_test_rejected', 'mk_test_silent' );
	$result   = $run( 'connect probe', array( $list( array( 'card' ) ), $none, $rejected, $no_answer ), $new_keys );
	$same( 'the statuses', array( 200, 400, 401, 0 ), $result['value'] );
	$same( 'the calls', $new_keys, $result['calls'] );

	$start( 'the result page of a connect' );
	$store( $list( array( 'card', 'bizum' ) ) );
	$socket  = stream_socket_server( 'tcp://127.0.0.1:0' );
	$address = stream_socket_get_name( $socket, false );
	fclose( $socket );
	$broker   = proc_open( array( PHP_BINARY, '-S', $address, __FILE__ ), array_fill( 0, 3, array( 'file', '/dev/null', 'w' ) ), $pipes );
	$deadline = microtime( true ) + 10;
	do {
		usleep( 50000 );
		$socket = @stream_socket_client( "tcp://$address" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- Refused until the server listens.
	} while ( ! $socket && microtime( true ) < $deadline );
	$result = $run( 'connect callback', array( $list( array( 'card' ) ) ), null, array( 'constants' => array( 'MONEI_CONNECT_BASE_URL' => "http://$address" ) ) );
	$has( 'MONEI is connected', $result );
	$has( $bizum_is_off, $result );
	$same( 'the calls', array( 'mk_test_connected' ), $result['calls'] );
	$same( 'the list of the new key', array( 'card' ), $stored( 'mk_test_connected' ) );
	$same( 'the list of the replaced key', null, $stored( TEST_KEY ) );
	// The settings page prints these later, when the answer is old.
	$same( 'the messages for the settings page', array( 'MONEI connected.' ), get_option( 'monei_connect_messages' ) );

	$start( 'a disconnect', array( 'monei_test_apikey' => 'mk_test_connected' ) );
	$store( $list( array( 'card' ) ), 'mk_test_connected' );
	$run( 'disconnect', array(), null, array( 'method' => 'POST' ) );
	$same( 'the key', '', get_option( 'monei_test_apikey', '' ) );
	$same( 'the list of the removed key', null, $stored( 'mk_test_connected' ) );
} finally {
	if ( is_resource( $broker ) ) {
		proc_terminate( $broker );
	}
	if ( is_int( $buyer_id ) && $buyer_id ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $buyer_id );
	}
	foreach ( $post_ids as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	$delete_owned();
	foreach ( $saved_rows as $row ) {
		$GLOBALS['wpdb']->insert( $GLOBALS['wpdb']->options, $row );
	}
	wp_cache_flush();
	delete_user_option( $admin_id, $check_key );
	if ( $saved_check ) {
		update_user_option( $admin_id, $check_key, $saved_check );
	}
}

if ( $fails ) {
	WP_CLI::error( "payment methods cache:\n" . implode( "\n", $fails ) );
}
WP_CLI::success( "payment methods cache: $passed checks passed" );
