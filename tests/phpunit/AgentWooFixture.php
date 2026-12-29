<?php
/**
 * Minimal WooCommerce fixtures for exercising the agent services without WordPress.
 * The database reservation and real price rounding belong to WooCommerce integration testing.
 */

namespace Automattic\WooCommerce\Checkout\Helpers {
	class ReserveStockException extends \Exception {}
}

namespace Monei\Services\agent {
	function wp_cache_delete( $key, $group = '' ) { return true; }
}

namespace {
	define( 'MONEI_GATEWAY_ID', 'monei' );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'HOUR_IN_SECONDS', 3600 );

	class WC_Order {
		public static array $orders = array();
		public static ?float $adjust_saved_total = null;
		/** Runs when a saved order recalculates its totals, as a slow WooCommerce save would let time pass. */
		public static ?\Closure $on_saved_totals = null;
		public static string $store_currency = 'EUR';
		public static array $shipping_rates = array();
		public static array $stock_holds = array();
		public static ?float $minimum_shipping_subtotal = null;
		public static int $orphan_tax_saves = 0;
		public static bool $display_prices_with_tax = false;
		public static bool $shipping_enabled = true;
		/** @var array<string, string> The merchant's `enabled` setting of each gateway. */
		public static array $gateways = array();

		private int $id = 0;
		private string $key = '';
		private array $addresses = array();
		private array $meta = array();
		public array $notes = array();
		private array $items = array();
		private string $status = 'pending';
		private float $total = 0;
		private string $currency = 'EUR';
		private string $payment_method = '';
		private string $transaction_id = '';
		private ?int $date_paid = null;
		private int $customer_id = 123;
		private bool $has_tax_items = false;

		public function save() {
			if ( ! $this->id ) {
				$this->id = 100 + count( self::$orders );
			}
			self::$orders[ $this->id ] = $this;
			return $this->id;
		}

		public function get_id() { return $this->id; }
		public function get_order_key() { return $this->key; }
		public function set_order_key( $key ) { $this->key = substr( $key, 0, 22 ); }
		public function set_created_via( $value ) {}
		public function set_customer_id( $id ) { $this->customer_id = $id; }
		public function get_customer_id() { return $this->customer_id; }
		public function set_prices_include_tax( $value ) {}
		public function get_prices_include_tax() { return false; }
		public function set_currency( $value ) { $this->currency = $value; }
		public function get_currency() { return $this->currency; }
		// As WooCommerce: the first paid status sets the paid date, and no later status clears it.
		public function set_status( $status ) {
			$this->status = $status;
			if ( null === $this->date_paid && $this->is_paid() ) {
				$this->date_paid = time();
			}
		}
		public function get_status() { return $this->status; }
		public function get_date_paid() { return $this->date_paid; }
		public function update_status( $status, $message = '' ) { $this->set_status( $status ); }
		public function is_paid() { return in_array( $this->status, array( 'processing', 'completed' ), true ); }
		// As WooCommerce: a paid order keeps its status and transaction ID, and an empty ID is not stored.
		public function payment_complete( $transaction_id = '' ) {
			if ( ! in_array( $this->status, array( 'on-hold', 'pending', 'failed', 'cancelled' ), true ) ) {
				return false;
			}
			if ( ! empty( $transaction_id ) ) {
				$this->transaction_id = (string) $transaction_id;
			}
			$this->set_status( 'processing' );
			return true;
		}
		public function get_transaction_id() { return $this->transaction_id; }
		public function add_order_note( $note ) { $this->notes[] = $note; }
		public function set_address( $value, $type ) { $this->addresses[ $type ] = $value; }
		public function get_address( $type ) { return $this->addresses[ $type ]; }
		public function set_billing_first_name( $name ) { $this->addresses['billing']['first_name'] = $name; }
		public function get_billing_first_name() { return $this->addresses['billing']['first_name']; }
		public function set_billing_last_name( $name ) { $this->addresses['billing']['last_name'] = $name; }
		public function get_billing_last_name() { return $this->addresses['billing']['last_name']; }
		public function set_billing_email( $email ) { $this->addresses['billing']['email'] = $email; }
		public function set_billing_phone( $phone ) { $this->addresses['billing']['phone'] = $phone; }
		public function get_billing_phone() { return $this->addresses['billing']['phone']; }
		public function set_payment_method( $method ) { $this->payment_method = $method; }
		public function set_payment_method_title( $title ) {}
		public function get_payment_method() { return $this->payment_method; }
		public function get_meta( $key, $single ) { return $this->meta[ $key ] ?? ''; }
		public function update_meta_data( $key, $value ) { $this->meta[ $key ] = $value; }
		public function delete_meta_data( $key ) { unset( $this->meta[ $key ] ); }
		public function payment_meta() { return $this->meta; }
		public function get_items( $types = 'line_item' ) {
			return array_values(
				array_filter(
					$this->items,
					fn( $item ) => in_array( $item instanceof WC_Order_Item_Shipping ? 'shipping' : 'line_item', (array) $types, true )
				)
			);
		}
		public function remove_order_items() { $this->items = array(); }
		public function add_item( $item ) { $this->items[] = $item; }
		public function calculate_totals() {
			$this->calculate_taxes();
			$net = array_sum( array_map( fn( $item ) => round( $item->get_total(), wc_get_price_decimals() ), $this->get_items() ) );
			$this->total = round( $net + $this->get_shipping_total() + $this->get_total_tax(), wc_get_price_decimals() );
			if ( $this->id ) {
				$this->total += self::$adjust_saved_total ?? 0;
				if ( self::$on_saved_totals ) {
					( self::$on_saved_totals )();
				}
			}
			$this->save();
		}
		public function get_total() { return $this->total; }
		public function calculate_taxes() {
			if ( $this->get_total_tax() > 0 ) {
				if ( ! $this->id && $this->has_tax_items ) {
					++self::$orphan_tax_saves;
				}
				$this->has_tax_items = true;
			}
		}
		public function get_cart_tax() { return $this->get_total_tax(); }
		public function set_total( $total ) { $this->total = $total; }
		public static function round_item_subtotal( $value ) { return round( $value ); }
		public function get_total_tax() {
			return round( array_sum( array_map( fn( $item ) => $item->get_total_tax(), $this->items ) ), wc_get_price_decimals() );
		}
		public function get_shipping_total() {
			return array_sum( array_map( fn( $item ) => round( $item->get_total(), wc_get_price_decimals() ), $this->get_items( 'shipping' ) ) );
		}
		public function get_checkout_order_received_url() { return home_url( '/checkout/order-received/?order=' . $this->id . '&key=' . $this->key ); }
	}

	class WC_Product {
		public static array $products = array();
		private int $id;
		private array $data;

		public function __construct( int $id, array $data = array() ) {
			$this->id   = $id;
			$this->data = $data + array(
				'type'     => 'simple',
				'status'   => 'publish',
				'visible'  => true,
				'password' => '',
				'price'    => 10,
				'tax_rate' => 0.0,
				'shipping' => false,
				'stock'    => 5,
				'children' => array(),
				'parent'   => 0,
				'name'     => 'Item ' . $id,
			);
			self::$products[ $id ] = $this;
		}
		public function get_id() { return $this->id; }
		public function is_type( $types ) { return in_array( $this->data['type'], (array) $types, true ); }
		public function get_parent_id() { return $this->data['parent']; }
		public function get_status() { return $this->data['status']; }
		public function get_catalog_visibility() { return $this->data['visible'] ? 'visible' : 'hidden'; }
		public function is_visible() { return $this->data['visible']; }
		public function password() { return $this->data['password']; }
		public function is_purchasable() { return null !== $this->data['price']; }
		public function get_name() { return $this->data['name']; }
		public function get_description() { return 'Description of ' . $this->get_name(); }
		public function get_short_description() { return ''; }
		public function get_image_id() { return $this->id; }
		public function get_permalink() { return home_url( '/?product=' . $this->id ); }
		public function get_price() { return $this->data['price']; }
		public function get_regular_price() { return array_key_exists( 'regular_price', $this->data ) ? $this->data['regular_price'] : $this->data['price']; }
		public function tax_rate() { return $this->data['tax_rate']; }
		public function get_stock_managed_by_id() { return $this->id; }
		public function is_in_stock() { return $this->data['stock'] > 0; }
		public function is_sold_individually() { return false; }
		public function has_enough_stock( $quantity ) { return $this->data['stock'] >= $quantity; }
		public function needs_shipping() { return $this->data['shipping']; }
		public function is_on_backorder( $quantity ) { return false; }
		public function get_children() { return $this->data['children']; }
		public function get_attributes() { return array( 'size' => 'Medium' ); }
	}

	class WC_Order_Item_Product {
		private WC_Product $product;
		private int $quantity;
		private float $total;

		public function set_product( $product ) { $this->product = $product; }
		public function get_product() { return $this->product; }
		public function set_quantity( $quantity ) { $this->quantity = $quantity; }
		public function set_subtotal( $subtotal ) {}
		public function set_total( $total ) { $this->total = $total; }
		public function get_total() { return $this->total; }
		public function get_total_tax() { return round( $this->total * $this->product->tax_rate(), wc_get_price_decimals() ); }
		public function get_name() { return $this->product->get_name(); }
		public function get_quantity() { return $this->quantity; }
		public function get_product_id() { return $this->product->get_parent_id() ?: $this->product->get_id(); }
		public function get_variation_id() { return $this->product->is_type( 'variation' ) ? $this->product->get_id() : 0; }
	}

	/** The argument order of WooCommerce's own constructor. */
	class WC_Shipping_Rate {
		public function __construct(
			private string $id = 'flat_rate:1',
			private string $label = 'Standard delivery',
			private float $cost = 5.00,
			private array $taxes = array( 1 => 1.05 ),
			private string $method_id = 'flat_rate',
			private int $instance_id = 1
		) {}
		public function get_id() { return $this->id; }
		public function get_label() { return $this->label; }
		public function get_cost() { return $this->cost; }
		public function get_taxes() { return $this->taxes; }
		public function get_method_id() { return $this->method_id; }
		public function get_instance_id() { return $this->instance_id; }
	}

	/** Like WooCommerce, the item keeps the rate's method, instance and label (as its name). */
	class WC_Order_Item_Shipping {
		private WC_Shipping_Rate $rate;

		public function set_shipping_rate( $rate ) { $this->rate = $rate; }
		public function get_total() { return $this->rate->get_cost(); }
		public function get_total_tax() { return array_sum( $this->rate->get_taxes() ); }
		public function get_method_id() { return $this->rate->get_method_id(); }
		public function get_instance_id() { return $this->rate->get_instance_id(); }
		public function get_name() { return $this->rate->get_label(); }
	}

	class WC_Cart {
		private array $contents = array();
		private float $subtotal = 0;
		private float $subtotal_tax = 0;
		public function set_cart_contents( $items ) { $this->contents = $items; }
		public function get_cart_contents() { return $this->contents; }
		public function set_subtotal( $subtotal ) { $this->subtotal = $subtotal; }
		public function set_subtotal_tax( $tax ) { $this->subtotal_tax = $tax; }
		public function get_displayed_subtotal() { return $this->subtotal + ( WC_Order::$display_prices_with_tax ? $this->subtotal_tax : 0 ); }
	}

	class WC_Session_Handler {}

	class WP_Rewrite {
		public $permalink_structure = '';

		public function using_permalinks() { return ! empty( $this->permalink_structure ); }
		public function using_index_permalinks() { return (bool) preg_match( '#^/*index.php#', $this->permalink_structure ); }
	}

	function home_url( $path = '' ) { return ( $GLOBALS['agent_fixture_home'] ?? 'https://store.example/shop' ) . $path; }
	function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
	function __( $message, $domain ) { return $message; }
	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['agent_fixture_hooks'][ $hook ]           = $callback;
		$GLOBALS['agent_fixture_hook_priorities'][ $hook ] = $priority;
	}
	function wp_json_encode( $data, $flags = 0, $depth = 512 ) { return json_encode( $data, $flags, $depth ); }
	function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
	function get_transient( $key ) { return $GLOBALS['agent_fixture_transients'][ $key ]['value'] ?? false; }
	function set_transient( $key, $value, $expiration = 0 ) {
		$GLOBALS['agent_fixture_transients'][ $key ] = array( 'value' => $value, 'ttl' => $expiration );
		return true;
	}
	function delete_transient( $key ) {
		unset( $GLOBALS['agent_fixture_transients'][ $key ] );
		return true;
	}
	function wp_doing_ajax() { return $GLOBALS['agent_fixture_ajax'] ?? false; }
	function current_user_can( $capability, ...$args ) { return 'manage_woocommerce' === $capability; }
	function get_current_blog_id() { return 1; }
	function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }

	function wp_salt( $type ) { return 'unit-test-only'; }
	function is_email( $email ) { return filter_var( $email, FILTER_VALIDATE_EMAIL ); }
	function wc_clean( $value ) { return trim( $value ); }
	function wc_get_order( $id ) { return WC_Order::$orders[ (int) $id ] ?? false; }
	function wc_get_order_id_by_order_key( $key ) {
		foreach ( WC_Order::$orders as $order ) {
			if ( $order->get_order_key() === $key ) {
				return $order->get_id();
			}
		}
		return 0;
	}
	function get_woocommerce_currency() { return WC_Order::$store_currency; }
	function wc_prices_include_tax() { return false; }
	function wc_get_price_decimals() { return 2; }
	function wc_add_number_precision( ?float $value, bool $round = true ) { return $value * 100; }
	function wc_remove_number_precision( ?float $value ) { return $value / 100; }
	function wc_shipping_enabled() { return WC_Order::$shipping_enabled; }
	function wc_get_shipping_method_count( $enabled_only = false ) { return count( WC_Order::$shipping_rates ); }
	function wc_get_held_stock_quantity( $product, $exclude ) { return 0; }
	function wc_reserve_stock_for_order( $order ) {
		$hold = array();
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			$id = $product->get_stock_managed_by_id();
			$hold[ $id ] = ( $hold[ $id ] ?? 0 ) + $item->get_quantity();
			$reserved = array_sum( array_column( array_diff_key( WC_Order::$stock_holds, array( $order->get_id() => true ) ), $id ) );
			if ( ! $product->has_enough_stock( $reserved + $hold[ $id ] ) ) {
				wc_release_stock_for_order( $order );
				throw new \Automattic\WooCommerce\Checkout\Helpers\ReserveStockException( 'No stock remaining' );
			}
		}
		// WooCommerce upserts the rows for the current products and leaves other rows in place.
		WC_Order::$stock_holds[ $order->get_id() ] = $hold + ( WC_Order::$stock_holds[ $order->get_id() ] ?? array() );
	}
	function wc_release_stock_for_order( $order ) {
		unset( WC_Order::$stock_holds[ $order instanceof WC_Order ? $order->get_id() : (int) $order ] );
	}
	function wc_get_product( $id ) { return WC_Product::$products[ $id ] ?? false; }
	function wc_get_products( $args ) { return array_filter( WC_Product::$products, fn( $item ) => $item->is_type( $args['type'] ) ); }
	function wc_get_price_excluding_tax( $product, $args ) { return $product->get_price() * $args['qty']; }
	// WooCommerce falls back to get_price() when the price arg is '' and applies tax on the display setting.
	function wc_get_price_to_display( $product, $args = array() ) {
		$price = isset( $args['price'] ) && '' !== $args['price'] ? (float) $args['price'] : (float) $product->get_price();
		return WC_Order::$display_prices_with_tax ? $price * ( 1 + $product->tax_rate() ) : $price;
	}
	function wp_get_attachment_image_url( $id, $size ) { return home_url( '/uploads/' . $id . '.jpg' ); }
	function wp_strip_all_tags( $text ) { return strip_tags( $text ); }
	function wp_get_post_terms( $id, $type, $args ) { return array( 'MONEI Tests' ); }
	function get_bloginfo( $name ) { return 'MONEI Tests Store'; }
	// Pages as name => array( id, status ). Like WordPress, the privacy URL is '' unless its page is published, and get_permalink() answers for drafts too.
	function wc_get_page_id( $page ) { return $GLOBALS['agent_fixture_pages'][ $page ][0] ?? -1; }
	function get_post_status( $id ) {
		foreach ( $GLOBALS['agent_fixture_pages'] as $page ) {
			if ( $id === $page[0] ) {
				return $page[1];
			}
		}
		return false;
	}
	function get_permalink( $id ) { return home_url( '/?page_id=' . $id ); }
	function get_privacy_policy_url() {
		$id = $GLOBALS['agent_fixture_pages']['privacy'][0] ?? 0;
		return 'publish' === get_post_status( $id ) ? get_permalink( $id ) : '';
	}
	function taxonomy_exists( $name ) { return false; }
	function wc_attribute_label( $name, $product ) { return ucfirst( $name ); }
	function get_post_field( $field, $id ) { return WC_Product::$products[ $id ]->password(); }
	function get_option( $key, $default = false ) { return $default; }
	function WC_Monei() {
		return new class() {
			public function get_ipn_url() { return home_url( '/?wc-api=monei_ipn' ); }
		};
	}
	function WC() {
		return $GLOBALS['agent_fixture_woo'] ??= new class() {
			public $countries;
			public $cart;
			public $session;

			public function __construct() {
				$this->cart = new WC_Cart();
				$this->session = new WC_Session_Handler();
				$this->countries = new class() {
					public function get_allowed_countries() { return array( 'ES' => 'Spain' ); }
					public function get_shipping_countries() { return $this->get_allowed_countries(); }
					public function get_base_country() { return 'ES'; }
				};
			}

			public function payment_gateways() {
				return new class() {
					public function payment_gateways() {
						return array_map( fn( $enabled ) => (object) array( 'enabled' => $enabled ), WC_Order::$gateways );
					}
				};
			}

			public function shipping() {
				return new class() {
					public function calculate_shipping_for_package( $package = array(), $package_key = 0 ) {
						if ( null !== WC_Order::$minimum_shipping_subtotal && WC()->cart->get_displayed_subtotal() < WC_Order::$minimum_shipping_subtotal ) {
							return $package + array( 'rates' => array() );
						}
						return $package + array( 'rates' => WC_Order::$shipping_rates );
					}
				};
			}
		};
	}
}
