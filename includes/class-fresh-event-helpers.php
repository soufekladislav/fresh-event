<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Helpers {
	public static function is_event( int $product_id ): bool {
		return 'yes' === get_post_meta( $product_id, '_fresh_event_enabled', true );
	}

	public static function can_manage_event( int $event_id, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		return $user_id > 0 && self::is_event($event_id) && get_post_type($event_id)==='product'
            && (user_can($user_id,'manage_woocommerce') || (int)get_post_field('post_author',$event_id)===$user_id);
	}

	public static function may_submit( int $user_id = 0 ): bool {
        $uid=$user_id ?: get_current_user_id();
        if (!$uid || !get_userdata($uid)) return false;
        if (user_can($uid,'manage_woocommerce')) return true;
        if (class_exists('ARC_Access')) return ARC_Access::member($uid);
        return true;
    }

    public static function is_organizer( int $user_id = 0 ): bool {
		$user = get_userdata( $user_id ?: get_current_user_id() );
		return $user && ( in_array( 'fresh_event_organizer', (array) $user->roles, true ) || user_can( $user, 'manage_woocommerce' ) );
	}

	public static function local_datetime_to_mysql( string $value ): string {
		$value = sanitize_text_field( $value );
		if ( '' === $value ) {
			return '';
		}
		try {
			$date = new DateTimeImmutable( $value, wp_timezone() );
			return $date->format( 'Y-m-d H:i:s' );
		} catch ( Exception $exception ) {
			return '';
		}
	}

	public static function mysql_to_input( string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		try {
			$date = new DateTimeImmutable( $value, wp_timezone() );
			return $date->format( 'Y-m-d\\TH:i' );
		} catch ( Exception $exception ) {
			return '';
		}
	}

	public static function format_datetime( string $value ): string {
		if ( '' === $value ) {
			return '—';
		}
		try {
			$date = new DateTimeImmutable( $value, wp_timezone() );
			return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date->getTimestamp(), wp_timezone() );
		} catch ( Exception $exception ) {
			return '—';
		}
	}

	public static function ticket_url( object $ticket, bool $verify = false ): string {
		return add_query_arg(
			array(
				'fresh_event_ticket' => $verify ? 'verify' : 'view',
				'ticket'             => (int) $ticket->id,
				'token'              => rawurlencode( (string) $ticket->access_token ),
			),
			home_url( '/' )
		);
	}

	public static function status_label( string $status ): string {
		$labels = array(
			'valid'     => __( 'Platná', 'fresh-event' ),
			'checked'   => __( 'Odbavená', 'fresh-event' ),
			'revoked'   => __( 'Zneplatněná', 'fresh-event' ),
			'paid'      => __( 'Zaplaceno', 'fresh-event' ),
			'cancelled' => __( 'Zrušeno', 'fresh-event' ),
		);
		return $labels[ $status ] ?? ucfirst( $status );
	}

	public static function root_category_id(): int {
		$category_id = (int) get_option( 'fresh_event_root_category_id', 0 );
		if ( $category_id && term_exists( $category_id, 'product_cat' ) ) {
			return $category_id;
		}
        // Legacy Adrenaline Race stores events under Eventy a zážitky / Přehled událostí.
        // This is a fallback only; the configured root option always wins.
        foreach ( array( 'eventy', 'eventy-a-zazitky', 'prehled-udalosti' ) as $slug ) {
            $term = get_term_by( 'slug', $slug, 'product_cat' );
            if ( $term instanceof WP_Term ) {
                return (int) $term->term_id;
            }
        }
        return 0;
	}

	public static function event_category_options(): array {
		$root_id = self::root_category_id();
		if ( ! $root_id ) {
			return array();
		}
		$root = get_term( $root_id, 'product_cat' );
		if ( ! $root instanceof WP_Term ) {
			return array();
		}
		$options = array( $root_id => $root->name );
		self::append_category_children( $root_id, 1, $options );
		return $options;
	}

	private static function append_category_children( int $parent_id, int $depth, array &$options ): void {
		$children = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'parent'     => $parent_id,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $children ) ) {
			return;
		}
		foreach ( $children as $child ) {
			$options[ (int) $child->term_id ] = str_repeat( '— ', $depth ) . $child->name;
			self::append_category_children( (int) $child->term_id, $depth + 1, $options );
		}
	}

	public static function event_types(): array {
		return array(
			'pochody'           => __( 'Pochody', 'fresh-event' ),
			'vylety-zdarma'     => __( 'Výlety zdarma', 'fresh-event' ),
			'placene-vylety'    => __( 'Placené výlety', 'fresh-event' ),
			'zazitkove-vylety'  => __( 'Zážitkové výlety', 'fresh-event' ),
			'vyzvy-treninky'    => __( 'Výzvy a tréninky', 'fresh-event' ),
			'firemni-skupinove' => __( 'Firemní / skupinové', 'fresh-event' ),
			'pripravovane'      => __( 'Připravované', 'fresh-event' ),
		);
	}

	public static function get_or_create_event_category( string $name ): int {
		$name = trim( sanitize_text_field( $name ) );
		if ( '' === $name || mb_strlen( $name ) > 60 ) {
			return 0;
		}
		$root_id = self::root_category_id();
		if ( ! $root_id ) {
			return 0;
		}

		// Pokud kategorie se stejným názvem už ve stromu eventů existuje, použij ji místo duplikátu.
		foreach ( self::event_category_options() as $existing_id => $existing_label ) {
			if ( 0 === strcasecmp( ltrim( $existing_label, '— ' ), $name ) ) {
				return (int) $existing_id;
			}
		}

		$result = wp_insert_term( $name, 'product_cat', array( 'parent' => $root_id ) );
		if ( is_wp_error( $result ) ) {
			return 0;
		}
		return (int) $result['term_id'];
	}
}
