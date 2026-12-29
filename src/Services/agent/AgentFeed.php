<?php

namespace Monei\Services\agent;

use Generator;
use RuntimeException;
use WC_Product;

class AgentFeed {
	private const CACHE = 'monei_agent_feed';
	private const STALE = 'monei_agent_feed_stale';
	private AgentCatalog $catalog;
	private AgentLock $lock;

	public function __construct( AgentCatalog $catalog, AgentLock $lock ) {
		$this->catalog = $catalog;
		$this->lock    = $lock;
	}

	public function body(): ?string {
		$cached = get_transient( self::CACHE );
		if ( is_string( $cached ) ) {
			return $cached;
		}
		try {
			return $this->lock->run(
				'feed:' . get_current_blog_id(),
				function () {
					wp_cache_delete( 'notoptions', 'options' );
					wp_cache_delete( '_transient_' . self::CACHE, 'options' );
					wp_cache_delete( '_transient_timeout_' . self::CACHE, 'options' );
					$cached = get_transient( self::CACHE );
					if ( is_string( $cached ) ) {
						return $cached;
					}
					$body = '';
					foreach ( $this->rows() as $row ) {
						$line = wp_json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
						if ( false !== $line ) {
							$body .= $line . "\n";
						}
					}
					set_transient( self::STALE, $body, 5 * MINUTE_IN_SECONDS );
					set_transient( self::CACHE, $body, MINUTE_IN_SECONDS );
					return $body;
				},
				0
			);
		} catch ( RuntimeException $e ) {
			$stale = get_transient( self::STALE );
			return is_string( $stale ) ? $stale : null;
		}
	}

	public function rows(): Generator {
		$page = 1;
		do {
			$batch = wc_get_products(
				array(
					'status'  => 'publish',
					'type'    => array( 'simple', 'variable' ),
					'orderby' => 'ID',
					'order'   => 'ASC',
					'limit'   => 100,
					'page'    => $page++,
					'return'  => 'objects',
				)
			);
			$count = count( $batch );
			yield from $this->product_rows( $batch );
		} while ( 100 === $count );
	}

	public function product_rows( array $products ): Generator {
		$seller    = get_bloginfo( 'name' );
		$terms_id  = wc_get_page_id( 'terms' );
		$urls      = array_filter(
			array(
				'seller_url'            => home_url( '/' ),
				'seller_privacy_policy' => get_privacy_policy_url(),
				// Not wc_get_page_permalink(): it gives the home URL when no terms page is set, and does not check that the page is published.
				'seller_tos'            => $terms_id > 0 && 'publish' === get_post_status( $terms_id ) ? get_permalink( $terms_id ) : '',
			)
		);
		$currency  = get_woocommerce_currency();
		$countries = WC()->countries;
		foreach ( $products as $product ) {
			$ids = $product->is_type( 'variable' ) ? $product->get_children() : array( $product->get_id() );
			foreach ( $ids as $id ) {
				$item = $this->catalog->product( (string) $id );
				if ( ! $item ) {
					continue;
				}
				$image = wp_get_attachment_image_url( $item->get_image_id(), 'full' );
				$url   = $item->get_permalink();
				if ( ! $image || ! $url ) {
					continue;
				}
				$prices = $this->price_fields( $item, $currency );
				if ( null === $prices ) {
					continue;
				}
				$description = wp_strip_all_tags( $item->get_description() ?: $item->get_short_description() );
				$brands      = wp_get_post_terms( $product->get_id(), 'product_brand', array( 'fields' => 'names' ) );
				$row         = array(
					'item_id'          => (string) $id,
					'title'            => $item->get_name(),
					'description'      => $description ?: $item->get_name(),
					'brand'            => is_array( $brands ) && $brands ? $brands[0] : $seller,
					'seller_name'      => $seller,
					'url'              => $url,
					'image_url'        => $image,
					'availability'     => $this->availability( $item ),
					'target_countries' => array_keys( $item->needs_shipping() && wc_shipping_enabled() ? $countries->get_shipping_countries() : $countries->get_allowed_countries() ),
					'store_country'    => $countries->get_base_country(),
				) + $prices + $urls;
				if ( $item->is_type( 'variation' ) ) {
					$attributes = array();
					foreach ( $item->get_attributes() as $name => $value ) {
						$term = taxonomy_exists( $name ) ? get_term_by( 'slug', $value, $name ) : false;
						$attributes[ wc_attribute_label( $name, $product ) ] = $term ? $term->name : $value;
					}
					$row['group_id']               = (string) $product->get_id();
					$row['listing_has_variations'] = true;
					$row['variant_dict']           = (object) $attributes;
				}
				yield $row;
			}
		}
	}

	/**
	 * The charged price as `price`, or the regular price as `price` and the charged one as `sale_price`. Null when the charged price is 0.
	 *
	 * @return array{price: string, sale_price?: string}|null
	 */
	private function price_fields( WC_Product $item, string $currency ): ?array {
		// One minor-unit comparison, not is_on_sale(): pricing plugins and the scheduled-sale cron can disagree with the charged price.
		// Round to the currency decimals before minor units, as the order total does: on PHP 8.4+ minor() alone turns 1.005 into 100, not 101.
		$decimals      = AgentCatalog::decimals( $currency );
		$active        = round( (float) wc_get_price_to_display( $item ), $decimals );
		$regular       = round( (float) wc_get_price_to_display( $item, array( 'price' => $item->get_regular_price() ) ), $decimals );
		$active_minor  = AgentCatalog::minor( $active, $currency );
		$regular_minor = AgentCatalog::minor( $regular, $currency );
		if ( $active_minor <= 0 ) {
			return null;
		}
		if ( $regular_minor <= $active_minor ) {
			return array( 'price' => $this->format_price( $active_minor, $currency ) );
		}
		return array(
			'price'      => $this->format_price( $regular_minor, $currency ),
			'sale_price' => $this->format_price( $active_minor, $currency ),
		);
	}

	private function format_price( int $minor, string $currency ): string {
		$decimals = AgentCatalog::decimals( $currency );
		return number_format( $minor / ( 10 ** $decimals ), $decimals, '.', '' ) . ' ' . $currency;
	}

	private function availability( WC_Product $product ): string {
		if ( ! $product->is_in_stock() ) {
			return 'out_of_stock';
		}
		return $product->is_on_backorder( 1 ) ? 'backorder' : 'in_stock';
	}
}
