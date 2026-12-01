<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Checkout {
	public static function init(): void {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add_to_cart' ), 10, 5 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_cart_item_data' ), 10, 3 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'display_cart_item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'create_order_line_item' ), 10, 4 );
		add_filter( 'woocommerce_cart_item_quantity', array( __CLASS__, 'lock_event_quantity' ), 10, 3 );
	}

	public static function validate_add_to_cart( $passed, $product_id, $quantity, $variation_id = 0, $variations = array() ): bool {
		$passed = (bool) $passed;
		$product_id = absint( $product_id );
		$variation_id = absint( $variation_id );
		$quantity = (float) $quantity;
		$event_id = $variation_id ?: $product_id;
		if ( ! Fresh_Event_Helpers::is_event( $event_id ) && ! Fresh_Event_Helpers::is_event( $product_id ) ) {
			return $passed;
		}
		if ( ! Fresh_Event_Product::registration_open( $product_id ) || ! Fresh_Event_Community::is_registerable( $product_id ) ) {
			wc_add_notice( __( 'Registrace na tento event již byla ukončena.', 'fresh-event' ), 'error' );
			return false;
		}
		$attendees = self::posted_attendees();
		if ( (float) count( $attendees ) !== $quantity ) {
			wc_add_notice( __( 'Vyplňte údaje všech účastníků podle zvoleného počtu míst.', 'fresh-event' ), 'error' );
			return false;
		}
		foreach ( $attendees as $index => $attendee ) {
			if ( empty( $attendee['first_name'] ) || empty( $attendee['last_name'] ) || empty( $attendee['email'] ) || ! is_email( $attendee['email'] ) ) {
				wc_add_notice( sprintf( __( 'Zkontrolujte jméno, příjmení a e-mail účastníka č. %d.', 'fresh-event' ), $index + 1 ), 'error' );
				return false;
			}
		}
		return $passed;
	}

	public static function add_cart_item_data( array $cart_item_data, $product_id, $variation_id ): array {
		$product_id = absint( $product_id );
		$variation_id = absint( $variation_id );
		if ( Fresh_Event_Helpers::is_event( $variation_id ?: $product_id ) || Fresh_Event_Helpers::is_event( $product_id ) ) {
			$cart_item_data['fresh_event_attendees'] = self::posted_attendees();
			$cart_item_data['fresh_event_key']       = wp_generate_uuid4();
		}
		return $cart_item_data;
	}

	private static function posted_attendees(): array {
		$raw = isset( $_POST['fresh_event_attendees'] ) && is_array( $_POST['fresh_event_attendees'] ) ? wp_unslash( $_POST['fresh_event_attendees'] ) : array();
		$attendees = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$attendees[] = array(
				'first_name' => sanitize_text_field( $row['first_name'] ?? '' ),
				'last_name'  => sanitize_text_field( $row['last_name'] ?? '' ),
				'email'      => sanitize_email( $row['email'] ?? '' ),
				'phone'      => sanitize_text_field( $row['phone'] ?? '' ),
				'team'       => sanitize_text_field( $row['team'] ?? '' ),
				'public_consent' => empty( $row['public_consent'] ) ? 0 : 1,
			);
		}
		return $attendees;
	}

	public static function display_cart_item_data( array $item_data, array $cart_item ): array {
		if ( empty( $cart_item['fresh_event_attendees'] ) ) {
			return $item_data;
		}
		foreach ( $cart_item['fresh_event_attendees'] as $index => $attendee ) {
			$item_data[] = array(
				'key'   => sprintf( __( 'Účastník %d', 'fresh-event' ), $index + 1 ),
				'value' => trim( $attendee['first_name'] . ' ' . $attendee['last_name'] ) . ' (' . $attendee['email'] . ')',
			);
		}
		return $item_data;
	}

	public static function create_order_line_item( WC_Order_Item_Product $item, string $cart_item_key, array $values, WC_Order $order ): void {
		if ( empty( $values['fresh_event_attendees'] ) ) {
			return;
		}
		$item->add_meta_data( '_fresh_event_attendees', $values['fresh_event_attendees'], true );
		foreach ( $values['fresh_event_attendees'] as $index => $attendee ) {
			$item->add_meta_data( sprintf( __( 'Účastník %d', 'fresh-event' ), $index + 1 ), trim( $attendee['first_name'] . ' ' . $attendee['last_name'] ) . ' (' . $attendee['email'] . ')', false );
		}
	}

	public static function lock_event_quantity( string $quantity_html, string $cart_item_key, array $cart_item ): string {
		$product = $cart_item['data'] ?? null;
		if ( $product instanceof WC_Product && ( Fresh_Event_Helpers::is_event( $product->get_id() ) || Fresh_Event_Helpers::is_event( $product->get_parent_id() ) ) ) {
			return '<span class="fresh-event-locked-quantity">' . esc_html( (string) $cart_item['quantity'] ) . '</span><input type="hidden" name="cart[' . esc_attr( $cart_item_key ) . '][qty]" value="' . esc_attr( (string) $cart_item['quantity'] ) . '">';
		}
		return $quantity_html;
	}
}
