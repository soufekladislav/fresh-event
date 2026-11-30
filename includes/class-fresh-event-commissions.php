<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Commissions {
	public static function init(): void {
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'snapshot_order_item_commission' ), 20, 4 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'snapshot_order_commission' ), 20 );

		// Integrační body pro Fresh Affiliate. U eventů nahrazují základ celé položky
		// částkou provize platformy uloženou přímo v objednávce.
		add_filter( 'fresh_affiliate_commission_base_amount', array( __CLASS__, 'filter_affiliate_base' ), 10, 5 );
		add_filter( 'fresh_affiliate_order_item_commission_base', array( __CLASS__, 'filter_affiliate_base' ), 10, 5 );
		add_filter( 'fresh_affiliate_commission_base', array( __CLASS__, 'filter_affiliate_base' ), 10, 5 );
	}

	public static function event_product_id( WC_Product $product ): int {
		if ( Fresh_Event_Helpers::is_event( $product->get_id() ) ) {
			return $product->get_id();
		}
		$parent_id = $product->get_parent_id();
		return $parent_id && Fresh_Event_Helpers::is_event( $parent_id ) ? $parent_id : 0;
	}

	public static function calculate_platform_commission( int $event_id, float $line_total, int $quantity ): float {
		$type  = (string) get_post_meta( $event_id, '_fresh_event_commission_type', true );
		$value = max( 0, (float) get_post_meta( $event_id, '_fresh_event_commission_value', true ) );
		if ( 'fixed' === $type ) {
			$commission = $value * max( 1, $quantity );
		} else {
			$commission = $line_total * ( $value / 100 );
		}
		return (float) wc_format_decimal( min( max( 0, $commission ), max( 0, $line_total ) ), wc_get_price_decimals() );
	}

	public static function snapshot_order_item_commission( WC_Order_Item_Product $item, string $cart_item_key, array $values, WC_Order $order ): void {
		$product = $item->get_product();
		if ( ! $product ) {
			return;
		}
		$event_id = self::event_product_id( $product );
		if ( ! $event_id ) {
			return;
		}
		$line_total = (float) $item->get_total();
		$commission = self::calculate_platform_commission( $event_id, $line_total, $item->get_quantity() );
		$organizer  = max( 0, $line_total - $commission );

		$item->add_meta_data( '_fresh_event_id', $event_id, true );
		$item->add_meta_data( '_fresh_event_platform_commission_amount', $commission, true );
		$item->add_meta_data( '_fresh_event_affiliate_base_amount', $commission, true );
		$item->add_meta_data( '_fresh_event_organizer_amount', wc_format_decimal( $organizer, wc_get_price_decimals() ), true );
	}

	public static function snapshot_order_commission( WC_Order $order ): void {
		$total_platform  = 0.0;
		$total_organizer = 0.0;
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$total_platform  += (float) $item->get_meta( '_fresh_event_platform_commission_amount', true );
			$total_organizer += (float) $item->get_meta( '_fresh_event_organizer_amount', true );
		}
		if ( $total_platform > 0 || $total_organizer > 0 ) {
			$order->update_meta_data( '_fresh_event_platform_commission_total', wc_format_decimal( $total_platform, wc_get_price_decimals() ) );
			$order->update_meta_data( '_fresh_event_organizer_total', wc_format_decimal( $total_organizer, wc_get_price_decimals() ) );
			$order->save();
		}
	}

	public static function get_affiliate_base_for_item( WC_Order_Item_Product $item ): ?float {
		$event_id = (int) $item->get_meta( '_fresh_event_id', true );
		if ( ! $event_id ) {
			$product = $item->get_product();
			$event_id = $product ? self::event_product_id( $product ) : 0;
		}
		if ( ! $event_id ) {
			return null;
		}
		$stored = $item->get_meta( '_fresh_event_affiliate_base_amount', true );
		if ( '' !== $stored ) {
			return max( 0, (float) $stored );
		}
		return self::calculate_platform_commission( $event_id, (float) $item->get_total(), $item->get_quantity() );
	}

	public static function filter_affiliate_base( $base, ...$args ) {
		$item = null;
		foreach ( $args as $argument ) {
			if ( $argument instanceof WC_Order_Item_Product ) {
				$item = $argument;
				break;
			}
		}
		if ( ! $item ) {
			return $base;
		}
		$event_base = self::get_affiliate_base_for_item( $item );
		if ( null === $event_base ) {
			return $base;
		}
		return (float) apply_filters( 'fresh_event_affiliate_base_amount', $event_base, $item, $base );
	}

	public static function event_financials( int $event_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fresh_event_attendees';
		$item_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT order_item_id FROM {$table} WHERE event_id=%d AND status='paid'", $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$totals = array( 'gross' => 0.0, 'platform' => 0.0, 'organizer' => 0.0 );
		foreach ( $item_ids as $item_id ) {
			$item = new WC_Order_Item_Product( absint( $item_id ) );
			if ( ! $item->get_id() ) {
				continue;
			}
			$totals['gross']     += (float) $item->get_total();
			$totals['platform']  += (float) $item->get_meta( '_fresh_event_platform_commission_amount', true );
			$totals['organizer'] += (float) $item->get_meta( '_fresh_event_organizer_amount', true );
		}
		return $totals;
	}
}
