<?php

namespace Monei\Services\agent;

use Monei\Services\express\ExpressCheckoutAjaxHandler;
use WC_Order;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;
use WC_Product;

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
		$can_ship         = wc_shipping_enabled() && wc_get_shipping_method_count( true ) > 0;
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
			if ( $product->needs_shipping() && $can_ship ) {
				$shipping_items[ $id ] = array(
					'data'          => $product,
					'product_id'    => $product->get_parent_id() ?: $product->get_id(),
					'variation_id'  => $product->get_parent_id() ? $product->get_id() : 0,
					'quantity'      => $quantity,
					'line_total'    => $subtotal,
					'line_subtotal' => $subtotal,
				);
			}
		}

		$rates    = array();
		$shipping = array();
		$selected = $request['selectedShipping'] ?? '';
		if ( $shipping_items && '' !== $shipping_address['country'] ) {
			$cost    = array_sum( array_column( $shipping_items, 'line_total' ) );
			$package = WC()->shipping()->calculate_shipping_for_package(
				array(
					'contents'        => $shipping_items,
					'contents_cost'   => $cost,
					'cart_subtotal'   => $cost,
					'applied_coupons' => array(),
					'user'            => array( 'ID' => 0 ),
					'destination'     => $shipping_address + array( 'address' => $shipping_address['address_1'] ),
				)
			);
			$rates   = $package['rates'] ?? array();
			foreach ( $rates as $rate ) {
				$shipping[] = array(
					'id'     => $rate->get_id(),
					'title'  => $rate->get_label(),
					'amount' => self::minor( $rate->get_cost(), $currency ),
				);
			}
		}
		if ( isset( $rates[ $selected ] ) ) {
			$item = new WC_Order_Item_Shipping();
			$item->set_shipping_rate( $rates[ $selected ] );
			$order->add_item( $item );
		} elseif ( '' !== $selected || ( $shipping_items && '' !== $shipping_address['country'] && ! $rates ) ) {
			$messages[] = array( 'code' => 'no_shipping' );
		}

		$order->calculate_totals();
		$total         = self::minor( $order->get_total(), $currency );
		$shipping_cost = self::minor( $order->get_shipping_total(), $currency );
		$tax           = self::minor( $order->get_total_tax(), $currency );
		$subtotal      = $total - $shipping_cost - $tax;
		$lines         = array();
		$running_net   = 0.0;
		$running_tax   = 0.0;
		foreach ( $order->get_items() as $item ) {
			/** @var WC_Order_Item_Product $item */
			$line_net     = (float) $item->get_total();
			$line_tax     = (float) $item->get_total_tax();
			$net          = self::minor( $running_net + $line_net, $currency ) - self::minor( $running_net, $currency );
			$amount_tax   = self::minor( $running_tax + $line_tax, $currency ) - self::minor( $running_tax, $currency );
			$running_net += $line_net;
			$running_tax += $line_tax;
			$lines[]      = array(
				'id'          => (string) ( $item->get_variation_id() ?: $item->get_product_id() ),
				'title'       => $item->get_name(),
				'quantity'    => $item->get_quantity(),
				'unitAmount'  => self::minor( $line_net / $item->get_quantity(), $currency ),
				'amountTax'   => $amount_tax,
				'amountTotal' => $net + $amount_tax,
			);
		}
		if ( $request['currency'] !== $order->get_currency() ) {
			$messages[] = array( 'code' => 'price_changed' );
		}

		return array(
			'order'         => $order,
			'needsShipping' => (bool) $shipping_items,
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
}
