<?php
defined( 'ABSPATH' ) || exit;

/**
 * Weekly event series: each occurrence is its own WooCommerce product.
 * This intentionally keeps tickets, orders and available places separate.
 */
final class Fresh_Event_Recurrence {
    public static function init(): void {
        add_action( 'init', array( __CLASS__, 'schedule' ) );
        add_action( 'fresh_event_renew_recurrences', array( __CLASS__, 'generate_all' ) );
    }

    public static function schedule(): void {
        if ( ! wp_next_scheduled( 'fresh_event_renew_recurrences' ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'fresh_event_renew_recurrences' );
        }
    }

    public static function generate_all(): void {
        $series = get_posts( array(
            'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 100,
            'meta_query' => array(
                array( 'key' => '_fresh_event_enabled', 'value' => 'yes' ),
                array( 'key' => '_fresh_event_recurrence', 'value' => 'weekly' ),
                array( 'key' => '_fresh_event_series_parent', 'compare' => 'NOT EXISTS' ),
            ),
        ) );
        foreach ( $series as $post ) {
            self::sync( (int) $post->ID );
        }
    }

    public static function sync( int $parent_id ): void {
        if ( ! Fresh_Event_Helpers::is_event( $parent_id )
            || get_post_status( $parent_id ) !== 'publish'
            || get_post_meta( $parent_id, '_fresh_event_series_parent', true )
            || get_post_meta( $parent_id, '_fresh_event_recurrence', true ) !== 'weekly' ) {
            return;
        }
        $origin = (string) get_post_meta( $parent_id, '_fresh_event_start', true );
        $until = (string) get_post_meta( $parent_id, '_fresh_event_repeat_until', true );
        if ( ! $origin || ! $until ) { return; }
        try {
            $start = new DateTimeImmutable( $origin, wp_timezone() );
            $end = new DateTimeImmutable( $until . ' 23:59:59', wp_timezone() );
            $today = new DateTimeImmutable( 'now', wp_timezone() );
        } catch ( Exception $e ) { return; }
        if ( $end < $start ) { return; }

        $horizon = $today->modify( '+8 weeks' );
        $cursor = $start;
        if ( $cursor < $today->modify( '-7 days' ) ) {
            $days = (int) $cursor->diff( $today )->format( '%a' );
            $weeks = max( 0, (int) floor( $days / 7 ) - 1 );
            $cursor = $cursor->modify( '+' . $weeks . ' weeks' );
        }
        $exceptions = array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $parent_id, '_fresh_event_repeat_exceptions', true ) ) ) );
        $original_end = (string) get_post_meta( $parent_id, '_fresh_event_end', true );
        $duration = null;
        if ( $original_end ) {
            try {
                $duration_seconds = ( new DateTimeImmutable( $original_end, wp_timezone() ) )->getTimestamp() - $start->getTimestamp();
                if ( $duration_seconds > 0 ) { $duration = $duration_seconds; }
            } catch ( Exception $e ) {}
        }
        $parent = wc_get_product( $parent_id );
        if ( ! $parent ) { return; }
        // Hard cap on additions per generation; long-running sites use daily WP-Cron.
        $created = 0;
        for ( $i = 0; $i < 70 && $cursor <= $end && $cursor <= $horizon; ++$i, $cursor = $cursor->modify( '+1 week' ) ) {
            if ( $cursor <= $start || $cursor < $today->modify( '-2 hours' ) ) { continue; }
            if ( in_array( $cursor->format( 'Y-m-d' ), $exceptions, true ) ) { continue; }
            $date = $cursor->format( 'Y-m-d H:i:s' );
            $existing = get_posts( array(
                'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
                'fields' => 'ids', 'posts_per_page' => 1,
                'meta_query' => array(
                    array( 'key' => '_fresh_event_series_parent', 'value' => $parent_id, 'type' => 'NUMERIC' ),
                    array( 'key' => '_fresh_event_occurrence_key', 'value' => $date ),
                ),
            ) );
            if ( $existing ) { continue; }

            $post_id = wp_insert_post( array(
                'post_type' => 'product', 'post_status' => 'publish',
                'post_author' => (int) get_post_field( 'post_author', $parent_id ),
                'post_title' => get_the_title( $parent_id ),
                'post_excerpt' => get_post_field( 'post_excerpt', $parent_id ),
                'post_content' => get_post_field( 'post_content', $parent_id ),
            ), true );
            if ( is_wp_error( $post_id ) || ! $post_id ) { continue; }
            $post_id = (int) $post_id;
            // Copy only event-specific metadata; never copy order/stock/system metadata.
            foreach ( get_post_meta( $parent_id ) as $meta_key => $values ) {
                if ( strpos( $meta_key, '_fresh_event_' ) !== 0 || in_array( $meta_key, array(
                    '_fresh_event_recurrence', '_fresh_event_repeat_until',
                    '_fresh_event_repeat_exceptions', '_fresh_event_series_parent',
                ), true ) ) { continue; }
                update_post_meta( $post_id, $meta_key, maybe_unserialize( $values[0] ) );
            }
            update_post_meta( $post_id, '_fresh_event_series_parent', $parent_id );
            update_post_meta( $post_id, '_fresh_event_occurrence_key', $date );
            update_post_meta( $post_id, '_fresh_event_start', $date );
            if ( $duration ) {
                update_post_meta( $post_id, '_fresh_event_end', $cursor->modify( '+' . $duration . ' seconds' )->format( 'Y-m-d H:i:s' ) );
            }
            $deadline = (string) get_post_meta( $parent_id, '_fresh_event_registration_end', true );
            if ( $deadline ) {
                try {
                    $delta = $start->getTimestamp() - ( new DateTimeImmutable( $deadline, wp_timezone() ) )->getTimestamp();
                    update_post_meta( $post_id, '_fresh_event_registration_end', $cursor->modify( '-' . max( 0, $delta ) . ' seconds' )->format( 'Y-m-d H:i:s' ) );
                } catch ( Exception $e ) {}
            }
            wp_set_object_terms( $post_id, wp_get_object_terms( $parent_id, 'product_cat', array( 'fields' => 'ids' ) ), 'product_cat' );
            $image_id = get_post_thumbnail_id( $parent_id );
            if ( $image_id ) { set_post_thumbnail( $post_id, $image_id ); }

            wp_set_object_terms( $post_id, 'simple', 'product_type' );
            $child = new WC_Product_Simple( $post_id );
            $child->set_virtual( true );
            $child->set_regular_price( $parent->get_regular_price() );
            $child->set_price( $parent->get_price() );
            $capacity = (int) get_post_meta( $parent_id, '_fresh_event_capacity', true );
            $controlled = Fresh_Event_Community::mode( $parent_id ) !== 'public' && $capacity > 0;
            $child->set_manage_stock( $controlled );
            if ( $controlled ) { $child->set_stock_quantity( $capacity ); }
            $child->set_stock_status( 'instock' );
            $child->set_catalog_visibility( 'hidden' );
            $child->save();
            ++$created;
            if ( $created >= 12 ) { break; }
        }
    }
}
