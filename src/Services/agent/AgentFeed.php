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
		$urls      = array( 'seller_url' => home_url( '/' ) );
		$privacy   = get_privacy_policy_url();
		if ( $privacy ) {
			$urls['seller_privacy_policy'] = $privacy;
		}
		// Not wc_get_page_permalink(): it gives the home URL when no terms page is set, and does not check that the page is published.
		$terms_id = wc_get_page_id( 'terms' );
		$terms    = $terms_id > 0 && 'publish' === get_post_status( $terms_id ) ? get_permalink( $terms_id ) : '';
		if ( $terms ) {
			$urls['seller_tos'] = $terms;
		}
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
				// One minor-unit comparison, not is_on_sale(): pricing plugins and the scheduled-sale cron can disagree with the charged price.
				$active        = (float) wc_get_price_to_display( $item );
				$regular       = (float) wc_get_price_to_display( $item, array( 'price' => $item->get_regular_price() ) );
				$active_minor  = AgentCatalog::minor( $active, $currency );
				$regular_minor = AgentCatalog::minor( $regular, $currency );
				if ( $active_minor <= 0 ) {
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
					'price'            => $this->format_price( $regular_minor > $active_minor ? $regular : $active, $currency ),
					'target_countries' => array_keys( $item->needs_shipping() && wc_shipping_enabled() ? $countries->get_shipping_countries() : $countries->get_allowed_countries() ),
					'store_country'    => $countries->get_base_country(),
				) + $urls;
				if ( $regular_minor > $active_minor ) {
					$row['sale_price'] = $this->format_price( $active, $currency );
				}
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

	private function format_price( float $amount, string $currency ): string {
		return number_format( $amount, AgentCatalog::decimals( $currency ), '.', '' ) . ' ' . $currency;
	}

	private function availability( WC_Product $product ): string {
		if ( ! $product->is_in_stock() ) {
			return 'out_of_stock';
		}
		return $product->is_on_backorder( 1 ) ? 'backorder' : 'in_stock';
	}
}
