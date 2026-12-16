<?php

namespace Monei\Services\agent;

use Monei\Services\express\ExpressCheckoutAjaxHandler;
use WC_Cart;
use WC_Order;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;
use WC_Product;
use WC_Session_Handler;

class AgentCatalog {
	public function product( string $id ): ?WC_Product {
		if ( ! preg_match( '/^[1-9][0-9]*\z/', $id ) ) {
			return null;
		}
		$product = wc_get_product( (int) $id );
		if ( ! $product || ! $product->is_type( array( 'simple', 'variation' ) ) || ! $this->is_visible( $product ) ) {
			return null;
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( ! $parent || ! $this->is_visible( $parent ) ) {
				return null;
			}
			// A wildcard variation does not identify a complete set of purchase options.
			if ( in_array( '', $product->get_attributes(), true ) ) {
				return null;
			}
		}
		return $product->is_purchasable() ? $product : null;
	}

	private function is_visible( WC_Product $product ): bool {
		return 'publish' === $product->get_status() && 'hidden' !== $product->get_catalog_visibility()
			&& ! get_post_field( 'post_password', $product->get_id() ) && $product->is_visible();
	}

	public static function minor( $amount, string $currency ): int {
		// JOD is MONEI's three-decimal currency.
		return 'JOD' === $currency ? (int) round( (float) $amount * 1000 ) : ExpressCheckoutAjaxHandler::to_minor_units( $amount, $currency );
	}

	/**
	 * Contract v1.2 leaves out JPY and JOD: MONEI is not consistent on the unit of their amounts.
	 */
	public static function is_supported_currency( string $currency ): bool {
		return in_array( $currency, array( 'EUR', 'USD', 'GBP', 'CHF', 'SEK', 'DKK', 'PLN' ), true );
	}

	public static function decimals( string $currency ): int {
		return 'JOD' === $currency ? 3 : ( 1 === self::minor( 1, $currency ) ? 0 : 2 );
	}

	public static function address( array $address ): array {
		$fields = array(
			'street_address'   => 'address_1',
			'extended_address' => 'address_2',
			'address_locality' => 'city',
			'address_region'   => 'state',
			'address_country'  => 'country',
			'postal_code'      => 'postcode',
			'first_name'       => 'first_name',
			'last_name'        => 'last_name',
			'phone_number'     => 'phone',
		);
		$result = array();
		foreach ( $fields as $wire_key => $wc_key ) {
			$result[ $wc_key ] = wc_clean( (string) ( $address[ $wire_key ] ?? '' ) );
		}
		return $result;
	}

	/**
	 * Use WooCommerce's order tax and rounding rules without creating an order for a quote.
	 *
	 * @return array{order: WC_Order, quote: array, needsShipping: bool}
	 */
	public function calculate( array $request ): array {
		$order    = new class() extends WC_Order {
			public function save() {
				return 0;
			}
		};
		$currency = get_woocommerce_currency();
		$order->set_currency( $currency );
		$order->set_prices_include_tax( wc_prices_include_tax() );
		$shipping_address = self::address( $request['shippingAddress'] ?? array() );
		$order->set_address( $shipping_address, 'shipping' );
		$order->set_address( self::address( $request['billingAddress'] ?? $request['shippingAddress'] ?? array() ), 'billing' );

		$messages   = array();
		$quantities = array();
		foreach ( $request['lines'] as $line ) {
			$id                = (string) $line['id'];
			$quantities[ $id ] = ( $quantities[ $id ] ?? 0 ) + $line['quantity'];
		}

		$items            = array();
		$stock_quantities = array();
		$shipping_items   = array();
		$cart_items       = array();
		foreach ( $quantities as $id => $quantity ) {
			$product = $this->product( (string) $id );
			if ( ! $product ) {
				$messages[] = array(
					'code'   => 'not_found',
					'lineId' => (string) $id,
				);
				continue;
			}

			$stock_id                      = $product->get_stock_managed_by_id();
			$stock_quantities[ $stock_id ] = ( $stock_quantities[ $stock_id ] ?? 0 ) + $quantity;
			$items[ $id ]                  = $product;
		}

		foreach ( $items as $id => $product ) {
			$quantity       = $quantities[ $id ];
			$stock_quantity = $stock_quantities[ $product->get_stock_managed_by_id() ];
			if ( ! $product->is_in_stock() || ( $product->is_sold_individually() && $quantity > 1 )
				|| ! $product->has_enough_stock( $stock_quantity + wc_get_held_stock_quantity( $product, (int) ( $request['orderId'] ?? 0 ) ) ) ) {
				$messages[] = array(
					'code'   => 'out_of_stock',
					'lineId' => (string) $id,
				);
				continue;
			}
			$subtotal = wc_get_price_excluding_tax( $product, array( 'qty' => $quantity ) );
			$item     = new WC_Order_Item_Product();
			$item->set_product( $product );
			$item->set_quantity( $quantity );
			$item->set_subtotal( $subtotal );
			$item->set_total( $subtotal );
			$order->add_item( $item );
			$cart_items[ $id ] = array(
				'data'          => $product,
				'product_id'    => $product->get_parent_id() ?: $product->get_id(),
				'variation_id'  => $product->get_parent_id() ? $product->get_id() : 0,
				'quantity'      => $quantity,
				'line_total'    => $subtotal,
				'line_subtotal' => $subtotal,
			);
			if ( $product->needs_shipping() ) {
				$shipping_items[ $id ] = $cart_items[ $id ];
			}
		}

		$rates          = array();
		$shipping       = array();
		$shipping_cost  = 0;
		$price_decimals = wc_get_price_decimals();
		$selected       = $request['selectedShipping'] ?? '';
		$shipping_on    = wc_shipping_enabled();
		$needs_shipping = $shipping_on && (bool) $shipping_items;
		if ( $needs_shipping && '' !== $shipping_address['country'] && wc_get_shipping_method_count( true ) > 0 ) {
			$cost  = array_sum( array_column( $shipping_items, 'line_total' ) );
			$rates = $this->shipping_rates(
				$order,
				$cart_items,
				array(
					'contents'        => $shipping_items,
					'contents_cost'   => $cost,
					'cart_subtotal'   => $cost,
					'applied_coupons' => array(),
					'user'            => array( 'ID' => 0 ),
					'destination'     => $shipping_address + array( 'address' => $shipping_address['address_1'] ),
				)
			);
			foreach ( $rates as $rate ) {
				$amount     = self::minor( round( (float) $rate->get_cost(), $price_decimals ), $currency );
				$shipping[] = array(
					'id'     => $rate->get_id(),
					'title'  => $rate->get_label(),
					'amount' => $amount,
				);
				if ( $selected === $rate->get_id() ) {
					$shipping_cost = $amount;
				}
			}
		}
		if ( isset( $rates[ $selected ] ) ) {
			$item = new WC_Order_Item_Shipping();
			$item->set_shipping_rate( $rates[ $selected ] );
			$order->add_item( $item );
		} elseif ( $shipping_on && ( '' !== $selected || ( $needs_shipping && '' !== $shipping_address['country'] && ! $rates ) ) ) {
			$messages[] = array( 'code' => 'no_shipping' );
		}

		$order->calculate_totals();
		$total       = self::minor( $order->get_total(), $currency );
		$tax         = self::minor( $order->get_total_tax(), $currency );
		$items       = $order->get_items();
		$last_priced = array_key_last( array_filter( $items, fn( WC_Order_Item_Product $item ) => (float) $item->get_total() > 0 ) );
		$lines       = array();
		$subtotal    = 0;
		$running_net = 0.0;
		$running_tax = 0.0;
		$line_taxes  = 0;
		foreach ( $items as $key => $item ) {
			/** @var WC_Order_Item_Product $item */
			$line_net     = (float) $item->get_total();
			$running_net += wc_remove_number_precision( WC_Order::round_item_subtotal( wc_add_number_precision( $line_net, false ) ) );
			$running_tax += (float) $item->get_total_tax();
			$cart_tax     = self::minor( round( $running_tax, $price_decimals ), $currency );

			// Assign any subtotal-rounding remainder to the last priced line so the shop's charge reconciles.
			$net = 0;
			if ( 0.0 !== $line_net ) {
				$net = ( $key === $last_priced ? $total - $shipping_cost - $tax : self::minor( $running_net, $currency ) ) - $subtotal;
			}
			$amount_tax = $cart_tax - $line_taxes;
			$subtotal  += $net;
			$line_taxes = $cart_tax;
			$lines[]    = array(
				'id'          => (string) ( $item->get_variation_id() ?: $item->get_product_id() ),
				'title'       => $item->get_name(),
				'quantity'    => $item->get_quantity(),
				'unitAmount'  => self::minor( $line_net / $item->get_quantity(), $currency ),
				'amountTax'   => $amount_tax,
				'amountTotal' => $net + $amount_tax,
			);
		}
		if ( $request['currency'] !== $order->get_currency() || ! self::is_supported_currency( $request['currency'] ) ) {
			$messages[] = array( 'code' => 'price_changed' );
		}

		return array(
			'order'         => $order,
			'needsShipping' => $needs_shipping,
			'quote'         => array(
				'lines'           => $lines,
				'shippingOptions' => $shipping,
				'totals'          => array(
					'subtotal' => $subtotal,
					'tax'      => $tax,
					'shipping' => $shipping_cost,
					'total'    => $total,
				),
				'currency'        => $order->get_currency(),
				'messages'        => $messages,
			),
		);
	}

	private function shipping_rates( WC_Order $order, array $items, array $package ): array {
		$woo     = WC();
		$cart    = $woo->cart;
		$session = $woo->session;
		// Avoid WC_Cart's session hooks. The signed basket is local to this calculation.
		$basket = new class() extends WC_Cart {
			public function __construct() {}

			public function get_cart() {
				return $this->get_cart_contents();
			}
		};
		// WooCommerce directly saves existing tax items when recalculating taxes.
		// Keep the preliminary tax items off the order used for the final totals.
		$tax_estimate = clone $order;
		$tax_estimate->calculate_taxes();
		$subtotal = array_sum( array_column( $items, 'line_subtotal' ) );
		$basket->set_cart_contents( $items );
		$basket->set_subtotal( $subtotal );
		$basket->set_subtotal_tax( (float) $tax_estimate->get_cart_tax() );
		$package['cart_subtotal'] = $basket->get_displayed_subtotal();
		$woo->cart                = $basket;
		$woo->session             = new WC_Session_Handler();
		try {
			return $woo->shipping()->calculate_shipping_for_package( $package )['rates'] ?? array();
		} finally {
			$woo->cart    = $cart;
			$woo->session = $session;
		}
	}
}
