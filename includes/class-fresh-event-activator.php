<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Activator {
	public static function activate(): void {
		self::install_schema();
		self::migrate_adrenaline_events();
		self::migrate_adrenaline_tickets();
		self::install_role();

		add_rewrite_endpoint( 'moje-eventy', EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( 'moje-vstupenky', EP_ROOT | EP_PAGES );
		flush_rewrite_rules();
		update_option( 'fresh_event_db_version', FRESH_EVENT_VERSION );
	}

	public static function maybe_upgrade(): void {
		$installed = (string) get_option( 'fresh_event_db_version', '0.0.0' );
		if ( version_compare( $installed, FRESH_EVENT_VERSION, '>=' ) ) {
			return;
		}
		self::install_schema();
		self::migrate_adrenaline_events();
		self::migrate_adrenaline_tickets();
		self::install_role();
		update_option( 'fresh_event_db_version', FRESH_EVENT_VERSION );
	}

	private static function install_schema(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$attendees = $wpdb->prefix . 'fresh_event_attendees';
		$tickets   = $wpdb->prefix . 'fresh_event_tickets';
		$payouts   = $wpdb->prefix . 'fresh_event_payouts';
		$interests = $wpdb->prefix . 'fresh_event_interests';

		dbDelta(
			"CREATE TABLE {$attendees} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint(20) unsigned NOT NULL,
				order_id bigint(20) unsigned NOT NULL,
				order_item_id bigint(20) unsigned NOT NULL,
				attendee_index smallint(5) unsigned NOT NULL DEFAULT 0,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				first_name varchar(120) NOT NULL DEFAULT '',
				last_name varchar(120) NOT NULL DEFAULT '',
				email varchar(190) NOT NULL DEFAULT '',
				phone varchar(60) NOT NULL DEFAULT '',
				team varchar(190) NOT NULL DEFAULT '',
				public_consent tinyint(1) unsigned NOT NULL DEFAULT 0,
				status varchar(30) NOT NULL DEFAULT 'paid',
				checked_in_at datetime NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY order_attendee (order_item_id,attendee_index),
				KEY event_id (event_id),
				KEY order_id (order_id),
				KEY email (email)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$tickets} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				attendee_id bigint(20) unsigned NOT NULL,
				event_id bigint(20) unsigned NOT NULL,
				order_id bigint(20) unsigned NOT NULL,
				code varchar(80) NOT NULL,
				access_token varchar(64) NOT NULL,
				status varchar(30) NOT NULL DEFAULT 'valid',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY attendee_id (attendee_id),
				UNIQUE KEY code (code),
				KEY event_id (event_id),
				KEY order_id (order_id),
				KEY access_token (access_token)
			) {$charset};"
		);


		dbDelta(
			"CREATE TABLE {$payouts} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				organizer_user_id bigint(20) unsigned NOT NULL,
				event_id bigint(20) unsigned NOT NULL,
				amount decimal(18,4) NOT NULL DEFAULT 0,
				currency char(3) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'pending',
				user_note text NOT NULL,
				admin_note text NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				paid_at datetime NULL,
				PRIMARY KEY (id),
				KEY organizer_status (organizer_user_id,status),
				KEY event_id (event_id),
				KEY created_at (created_at)
			) {$charset};"
		);

        dbDelta(
            "CREATE TABLE {$interests} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                event_id bigint(20) unsigned NOT NULL,
                email varchar(190) NOT NULL,
                purpose varchar(24) NOT NULL,
                status varchar(24) NOT NULL DEFAULT 'pending',
                token_hash char(64) NOT NULL,
                created_at datetime NOT NULL,
                verified_at datetime NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY event_email_purpose (event_id,email,purpose),
                KEY event_status (event_id,status)
            ) {$charset};"
        );
	}

	private static function install_role(): void {
		add_role(
			'fresh_event_organizer',
			__( 'Organizátor', 'fresh-event' ),
			array(
				'read'         => true,
			)
		);
		$role = get_role( 'fresh_event_organizer' );
		if ( $role ) {
			$role->add_cap( 'read' );
			$role->remove_cap( 'upload_files' );
		}
	}

	private static function migrate_adrenaline_events(): void {
		global $wpdb;
		$event_ids = $wpdb->get_col(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_aev_is_event' AND meta_value='yes'" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		$map = array(
			'_aev_start'         => '_fresh_event_start',
			'_aev_end'           => '_fresh_event_end',
			'_aev_deadline'      => '_fresh_event_registration_end',
			'_aev_location'      => '_fresh_event_location',
			'_aev_map_url'       => '_fresh_event_map_url',
			'_aev_capacity'      => '_fresh_event_capacity',
			'_aev_button_text'   => '_fresh_event_button_label',
			'_aev_ticket_prefix' => '_fresh_event_ticket_prefix',
			'_aev_difficulty'    => '_fresh_event_difficulty',
			'_aev_distance'      => '_fresh_event_distance',
			'_aev_elevation'     => '_fresh_event_elevation',
		);
		$difficulty = array( 'easy' => 'Lehká', 'medium' => 'Střední', 'hard' => 'Náročná' );
		foreach ( array_map( 'absint', $event_ids ) as $event_id ) {
			if ( 'yes' === get_post_meta( $event_id, '_fresh_event_enabled', true ) ) {
				continue;
			}
			update_post_meta( $event_id, '_fresh_event_enabled', 'yes' );
			update_post_meta( $event_id, '_fresh_event_organizer_id', (int) get_post_field( 'post_author', $event_id ) );
			foreach ( $map as $old_key => $new_key ) {
				$value = get_post_meta( $event_id, $old_key, true );
				if ( '' === $value ) {
					continue;
				}
				if ( in_array( $old_key, array( '_aev_start', '_aev_end', '_aev_deadline' ), true ) ) {
					$value = str_replace( 'T', ' ', (string) $value );
					if ( 16 === strlen( $value ) ) {
						$value .= ':00';
					}
				}
				if ( '_aev_difficulty' === $old_key && isset( $difficulty[ $value ] ) ) {
					$value = $difficulty[ $value ];
				}
				update_post_meta( $event_id, $new_key, $value );
			}
			update_post_meta( $event_id, '_virtual', 'yes' );
			update_post_meta( $event_id, '_manage_stock', 'yes' );
		}
		if ( $event_ids ) {
			update_option( 'fresh_event_aev_migrated', current_time( 'mysql' ) );
		}
	}

	private static function migrate_adrenaline_tickets(): void {
		if ( ! function_exists( 'wc_get_order_item_meta' ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		global $wpdb;
		$order_itemmeta_table = $wpdb->prefix . 'woocommerce_order_itemmeta';
		$order_items_table    = $wpdb->prefix . 'woocommerce_order_items';
		$old_rows = $wpdb->get_results(
			"SELECT order_item_id, meta_value FROM {$order_itemmeta_table} WHERE meta_key='_aev_tickets'" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( ! $old_rows ) {
			return;
		}
		$attendee_table = $wpdb->prefix . 'fresh_event_attendees';
		$ticket_table   = $wpdb->prefix . 'fresh_event_tickets';
		$now            = current_time( 'mysql' );
		$imported       = 0;
		foreach ( $old_rows as $old_row ) {
			$item_id  = (int) $old_row->order_item_id;
			$event_id = (int) wc_get_order_item_meta( $item_id, '_product_id', true );
			if ( ! $event_id || 'yes' !== get_post_meta( $event_id, '_fresh_event_enabled', true ) ) {
				continue;
			}
			$order_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM {$order_items_table} WHERE order_item_id=%d", $item_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$order    = wc_get_order( $order_id );
			$tickets  = json_decode( (string) $old_row->meta_value, true );
			if ( ! $order || ! is_array( $tickets ) ) {
				continue;
			}
			foreach ( $tickets as $index => $old_ticket ) {
				if ( ! is_array( $old_ticket ) || empty( $old_ticket['code'] ) ) {
					continue;
				}
				$attendee_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$attendee_table} WHERE order_item_id=%d AND attendee_index=%d", $item_id, $index ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( ! $attendee_id ) {
					$wpdb->insert(
						$attendee_table,
						array(
							'event_id'       => $event_id,
							'order_id'       => $order_id,
							'order_item_id'  => $item_id,
							'attendee_index' => $index,
							'user_id'        => $order->get_user_id(),
							'first_name'     => sanitize_text_field( $old_ticket['holder'] ?? $order->get_formatted_billing_full_name() ),
							'last_name'      => '',
							'email'          => $order->get_billing_email(),
							'phone'          => $order->get_billing_phone(),
							'team'           => '',
							'public_consent' => 0,
							'status'         => 'paid',
							'checked_in_at'  => ! empty( $old_ticket['checked_in'] ) ? $now : null,
							'created_at'     => $now,
							'updated_at'     => $now,
						),
						array( '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
					);
					$attendee_id = (int) $wpdb->insert_id;
				}
				if ( ! $attendee_id ) {
					continue;
				}
				$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$ticket_table} WHERE attendee_id=%d OR code=%s LIMIT 1", $attendee_id, sanitize_text_field( $old_ticket['code'] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $existing ) {
					continue;
				}
				$wpdb->insert(
					$ticket_table,
					array(
						'attendee_id'  => $attendee_id,
						'event_id'     => $event_id,
						'order_id'     => $order_id,
						'code'         => sanitize_text_field( $old_ticket['code'] ),
						'access_token' => wp_generate_password( 48, false, false ),
						'status'       => ! empty( $old_ticket['checked_in'] ) ? 'checked' : 'valid',
						'created_at'   => $now,
						'updated_at'   => $now,
					),
					array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
				);
				if ( $wpdb->insert_id ) {
					++$imported;
				}
			}
		}
		if ( $imported ) {
			update_option( 'fresh_event_aev_tickets_migrated', $imported );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'fresh_event_renew_recurrences' );
		flush_rewrite_rules();
	}
}
