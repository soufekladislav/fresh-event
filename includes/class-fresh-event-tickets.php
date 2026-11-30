<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Tickets {
	public static function init(): void {
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'issue_for_order' ), 20 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'issue_for_order' ), 20 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'issue_for_order' ), 20 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'revoke_for_order' ), 20 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'revoke_for_order' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'ticket_route' ), 1 );
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'admin_order_ticket_links' ), 20, 3 );
		add_action( 'woocommerce_order_item_meta_end', array( __CLASS__, 'customer_order_ticket_links' ), 20, 4 );
	}

	public static function issue_for_order( int $order_id ): void {
		global $wpdb;
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->is_paid() ) {
			return;
		}
		$attendee_table = $wpdb->prefix . 'fresh_event_attendees';
		$ticket_table   = $wpdb->prefix . 'fresh_event_tickets';
		$new_ticket_ids = array();
		$now            = current_time( 'mysql' );

		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			if ( ! $product ) {
				continue;
			}
			$event_id = Fresh_Event_Commissions::event_product_id( $product );
			if ( ! $event_id ) {
				continue;
			}

			$attendees = $item->get_meta( '_fresh_event_attendees', true );
			if ( ! is_array( $attendees ) || ! $attendees ) {
				$attendees = array();
				for ( $index = 0; $index < $item->get_quantity(); $index++ ) {
					$attendees[] = array(
						'first_name' => $order->get_billing_first_name(),
						'last_name'  => $order->get_billing_last_name(),
						'email'      => $order->get_billing_email(),
						'phone'      => $order->get_billing_phone(),
						'team'       => '',
						'public_consent' => 0,
					);
				}
			}

			foreach ( $attendees as $index => $attendee ) {
				$existing_attendee_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$attendee_table} WHERE order_item_id=%d AND attendee_index=%d", $item_id, $index ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $existing_attendee_id ) {
					$attendee_id = $existing_attendee_id;
				} else {
					$wpdb->insert(
						$attendee_table,
						array(
							'event_id'      => $event_id,
							'order_id'      => $order_id,
							'order_item_id' => $item_id,
							'attendee_index'=> $index,
							'user_id'       => $order->get_user_id(),
							'first_name'    => sanitize_text_field( $attendee['first_name'] ?? '' ),
							'last_name'     => sanitize_text_field( $attendee['last_name'] ?? '' ),
							'email'         => sanitize_email( $attendee['email'] ?? $order->get_billing_email() ),
							'phone'         => sanitize_text_field( $attendee['phone'] ?? '' ),
							'team'          => sanitize_text_field( $attendee['team'] ?? '' ),
							'public_consent'=> empty( $attendee['public_consent'] ) ? 0 : 1,
							'status'        => 'paid',
							'created_at'    => $now,
							'updated_at'    => $now,
						),
						array( '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
					);
					$attendee_id = (int) $wpdb->insert_id;
				}
				if ( ! $attendee_id ) {
					continue;
				}

				$existing_ticket_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$ticket_table} WHERE attendee_id=%d", $attendee_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $existing_ticket_id ) {
					continue;
				}
				$code  = self::unique_code( $event_id );
				$token = wp_generate_password( 48, false, false );
				$wpdb->insert(
					$ticket_table,
					array(
						'attendee_id' => $attendee_id,
						'event_id'    => $event_id,
						'order_id'    => $order_id,
						'code'        => $code,
						'access_token'=> $token,
						'status'      => 'valid',
						'created_at'  => $now,
						'updated_at'  => $now,
					),
					array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
				);
				if ( $wpdb->insert_id ) {
					$new_ticket_ids[] = (int) $wpdb->insert_id;
				}
			}
		}

		if ( $new_ticket_ids ) {
			$order->add_order_note( sprintf( __( 'Fresh Event vystavil %d vstupenek a odeslal samostatný e-mail.', 'fresh-event' ), count( $new_ticket_ids ) ) );
			do_action( 'fresh_event_tickets_issued', $order_id, $new_ticket_ids );
		}
	}

	private static function unique_code( int $event_id ): string {
		global $wpdb;
		$table  = $wpdb->prefix . 'fresh_event_tickets';
		$prefix = sanitize_key( (string) get_post_meta( $event_id, '_fresh_event_ticket_prefix', true ) );
		$prefix = $prefix ? strtoupper( $prefix ) : 'FE' . $event_id;
		do {
			$random = strtoupper( wp_generate_password( 10, false, false ) );
			$random = preg_replace( '/[^A-Z0-9]/', '', $random );
			$code   = $prefix . '-' . substr( $random, 0, 10 );
			$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE code=%s", $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} while ( $exists );
		return $code;
	}

	public static function revoke_for_order( int $order_id ): void {
		global $wpdb;
		$ticket_table   = $wpdb->prefix . 'fresh_event_tickets';
		$attendee_table = $wpdb->prefix . 'fresh_event_attendees';
		$wpdb->update( $ticket_table, array( 'status' => 'revoked', 'updated_at' => current_time( 'mysql' ) ), array( 'order_id' => $order_id ), array( '%s', '%s' ), array( '%d' ) );
		$wpdb->update( $attendee_table, array( 'status' => 'cancelled', 'updated_at' => current_time( 'mysql' ) ), array( 'order_id' => $order_id ), array( '%s', '%s' ), array( '%d' ) );
	}

	public static function get_ticket( int $ticket_id ): ?object {
		global $wpdb;
		$tickets   = $wpdb->prefix . 'fresh_event_tickets';
		$attendees = $wpdb->prefix . 'fresh_event_attendees';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT t.*,a.first_name,a.last_name,a.email,a.phone,a.team,a.checked_in_at,a.user_id FROM {$tickets} t INNER JOIN {$attendees} a ON a.id=t.attendee_id WHERE t.id=%d", $ticket_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ?: null;
	}

	public static function get_tickets( array $ids ): array {
		$tickets = array();
		foreach ( array_map( 'absint', $ids ) as $id ) {
			$ticket = self::get_ticket( $id );
			if ( $ticket ) {
				$tickets[] = $ticket;
			}
		}
		return $tickets;
	}

	private static function get_tickets_for_order_item( int $order_item_id ): array {
		global $wpdb;
		$tickets   = $wpdb->prefix . 'fresh_event_tickets';
		$attendees = $wpdb->prefix . 'fresh_event_attendees';
		return $wpdb->get_results( $wpdb->prepare( "SELECT t.*,a.first_name,a.last_name FROM {$tickets} t INNER JOIN {$attendees} a ON a.id=t.attendee_id WHERE a.order_item_id=%d ORDER BY a.attendee_index", $order_item_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function admin_order_ticket_links( int $item_id, WC_Order_Item $item, $product ): void {
		if ( ! is_admin() || ! $item instanceof WC_Order_Item_Product ) {
			return;
		}
		$tickets = self::get_tickets_for_order_item( $item_id );
		if ( ! $tickets ) {
			return;
		}
		echo '<div class="fresh-event-order-tickets"><strong>' . esc_html__( 'Fresh Event vstupenky:', 'fresh-event' ) . '</strong><ul>';
		foreach ( $tickets as $ticket ) {
			echo '<li><a href="' . esc_url( Fresh_Event_Helpers::ticket_url( $ticket ) ) . '" target="_blank" rel="noopener">' . esc_html( trim( $ticket->first_name . ' ' . $ticket->last_name ) . ' – ' . $ticket->code ) . '</a></li>';
		}
		echo '</ul></div>';
	}

	public static function customer_order_ticket_links( int $item_id, WC_Order_Item $item, WC_Order $order, bool $plain_text ): void {
		if ( $plain_text || ! is_account_page() || ! $item instanceof WC_Order_Item_Product || (int) $order->get_user_id() !== get_current_user_id() ) {
			return;
		}
		$tickets = self::get_tickets_for_order_item( $item_id );
		foreach ( $tickets as $ticket ) {
			echo '<p><a class="button" href="' . esc_url( Fresh_Event_Helpers::ticket_url( $ticket ) ) . '">' . esc_html( sprintf( __( 'Vstupenka: %s', 'fresh-event' ), trim( $ticket->first_name . ' ' . $ticket->last_name ) ) ) . '</a></p>';
		}
	}

	public static function ticket_route(): void {
		if ( empty( $_GET['fresh_event_ticket'] ) || empty( $_GET['ticket'] ) ) {
			return;
		}
		$ticket = self::get_ticket( absint( $_GET['ticket'] ) );
		$token  = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		if ( ! $ticket || ! $token || ! hash_equals( (string) $ticket->access_token, $token ) ) {
			status_header( 404 );
			wp_die( esc_html__( 'Vstupenka nebyla nalezena nebo odkaz není platný.', 'fresh-event' ) );
		}

		$can_checkin = is_user_logged_in() && Fresh_Event_Helpers::can_manage_event( (int) $ticket->event_id );
		$message = '';
		if ( isset( $_POST['fresh_event_checkin_ticket'] ) && $can_checkin ) {
			$nonce = isset( $_POST['fresh_event_checkin_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['fresh_event_checkin_nonce'] ) ) : '';
			if ( wp_verify_nonce( $nonce, 'fresh_event_checkin_' . $ticket->id ) ) {
				if ( 'valid' === $ticket->status ) {
					self::check_in( $ticket );
					$ticket  = self::get_ticket( (int) $ticket->id );
					$message = __( 'Účastník byl úspěšně odbaven.', 'fresh-event' );
				} elseif ( 'checked' === $ticket->status ) {
					$message = __( 'Tato vstupenka už byla dříve použita.', 'fresh-event' );
				}
			}
		}
		self::render_ticket_page( $ticket, $can_checkin, $message );
		exit;
	}

	private static function check_in( object $ticket ): void {
		global $wpdb;
		$now = current_time( 'mysql' );
		$wpdb->update( $wpdb->prefix . 'fresh_event_tickets', array( 'status' => 'checked', 'updated_at' => $now ), array( 'id' => $ticket->id, 'status' => 'valid' ), array( '%s', '%s' ), array( '%d', '%s' ) );
		$wpdb->update( $wpdb->prefix . 'fresh_event_attendees', array( 'checked_in_at' => $now, 'updated_at' => $now ), array( 'id' => $ticket->attendee_id ), array( '%s', '%s' ), array( '%d' ) );
	}

	private static function render_ticket_page( object $ticket, bool $can_checkin, string $message ): void {
		$event_id   = (int) $ticket->event_id;
		$template_id= (int) get_post_meta( $event_id, '_fresh_event_ticket_template_id', true );
		$background = $template_id ? wp_get_attachment_image_url( $template_id, 'full' ) : get_the_post_thumbnail_url( $event_id, 'full' );
		$verify_url = Fresh_Event_Helpers::ticket_url( $ticket, true );
		$watermark  = (string) apply_filters( 'fresh_event_ticket_watermark', 'ADRENALINE RACE', $event_id, $ticket );
		$status_class = 'revoked' === $ticket->status ? 'bad' : ( 'checked' === $ticket->status ? 'used' : 'good' );
		?><!doctype html>
		<html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html( sprintf( __( 'Vstupenka – %s', 'fresh-event' ), get_the_title( $event_id ) ) ); ?></title>
		<style>body{margin:0;background:#eef1f3;color:#16202a;font:16px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}.wrap{max-width:900px;margin:30px auto;padding:0 18px}.toolbar{display:flex;gap:10px;justify-content:center;margin:18px 0}.btn{appearance:none;border:0;border-radius:8px;background:#92bd16;color:#fff;padding:12px 18px;font-weight:700;cursor:pointer;text-decoration:none}.ticket{position:relative;min-height:500px;border-radius:20px;overflow:hidden;background:#17212b center/cover no-repeat;box-shadow:0 15px 50px rgba(0,0,0,.18);color:#fff}.ticket:before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(8,14,20,.92),rgba(8,14,20,.58))}.content{position:relative;z-index:2;padding:42px;display:grid;grid-template-columns:1fr 220px;gap:32px;align-items:center}.watermark{font-size:14px;font-weight:900;letter-spacing:.24em;color:#a8d51c}.ticket h1{font-size:38px;line-height:1.12;margin:14px 0}.details{display:grid;grid-template-columns:140px 1fr;gap:8px;margin-top:24px}.details b{color:#b7db43}.qr{background:#fff;border-radius:14px;padding:14px;color:#111;text-align:center}.qr svg{display:block;width:100%;height:auto}.code{font:700 14px/1.2 monospace;margin-top:10px;word-break:break-all}.status{display:inline-block;border-radius:30px;padding:8px 14px;font-weight:800}.good{background:#dff5d6;color:#1e6a15}.used{background:#fff0bf;color:#795b00}.bad{background:#ffd8d8;color:#9f1515}.message{padding:12px;border-radius:8px;background:#e5f6d8;color:#285d16;text-align:center}.checkin{text-align:center;background:#fff;padding:20px;border-radius:12px;margin-top:18px}@media(max-width:680px){.content{grid-template-columns:1fr;padding:25px}.ticket h1{font-size:28px}.details{grid-template-columns:110px 1fr}.qr{max-width:220px;margin:auto}}@media print{body{background:#fff}.wrap{margin:0;max-width:none;padding:0}.toolbar,.checkin,.message{display:none}.ticket{box-shadow:none;border-radius:0;min-height:100vh}}</style></head><body>
		<div class="wrap"><?php if ( $message ) : ?><p class="message"><?php echo esc_html( $message ); ?></p><?php endif; ?><div class="ticket"<?php echo $background ? ' style="background-image:url(\'' . esc_url( $background ) . '\')"' : ''; ?>><div class="content"><div><div class="watermark"><?php echo esc_html( $watermark ); ?></div><h1><?php echo esc_html( get_the_title( $event_id ) ); ?></h1><span class="status <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( Fresh_Event_Helpers::status_label( $ticket->status ) ); ?></span><div class="details"><b><?php esc_html_e( 'Účastník', 'fresh-event' ); ?></b><span><?php echo esc_html( trim( $ticket->first_name . ' ' . $ticket->last_name ) ); ?></span><b><?php esc_html_e( 'Termín', 'fresh-event' ); ?></b><span><?php echo esc_html( Fresh_Event_Helpers::format_datetime( (string) get_post_meta( $event_id, '_fresh_event_start', true ) ) ); ?></span><b><?php esc_html_e( 'Místo', 'fresh-event' ); ?></b><span><?php echo esc_html( (string) get_post_meta( $event_id, '_fresh_event_location', true ) ); ?></span><b><?php esc_html_e( 'Objednávka', 'fresh-event' ); ?></b><span>#<?php echo esc_html( $ticket->order_id ); ?></span></div></div><div class="qr"><div id="fresh-event-qr"></div><div class="code"><?php echo esc_html( $ticket->code ); ?></div></div></div></div>
		<div class="toolbar"><button class="btn" onclick="window.print()"><?php esc_html_e( 'Tisk / uložit jako PDF', 'fresh-event' ); ?></button></div>
		<?php if ( $can_checkin ) : ?><form class="checkin" method="post"><h2><?php esc_html_e( 'Odbavení účastníka', 'fresh-event' ); ?></h2><?php wp_nonce_field( 'fresh_event_checkin_' . $ticket->id, 'fresh_event_checkin_nonce' ); ?><button class="btn" type="submit" name="fresh_event_checkin_ticket" value="1" <?php disabled( 'valid' !== $ticket->status ); ?>><?php esc_html_e( 'Označit jako odbavené', 'fresh-event' ); ?></button></form><?php endif; ?></div>
		<script src="<?php echo esc_url( FRESH_EVENT_URL . 'assets/js/qr.js?ver=' . FRESH_EVENT_VERSION ); ?>"></script><script>(function(){var el=document.getElementById('fresh-event-qr');if(!el||!window.FreshEventQR)return;var qr=new window.FreshEventQR.QRCode(-1,window.FreshEventQR.ErrorCorrectLevel.M);qr.addData(<?php echo wp_json_encode( $verify_url ); ?>);qr.make();var n=qr.getModuleCount(),svg=document.createElementNS('http://www.w3.org/2000/svg','svg');svg.setAttribute('viewBox','0 0 '+n+' '+n);svg.setAttribute('shape-rendering','crispEdges');var bg=document.createElementNS(svg.namespaceURI,'rect');bg.setAttribute('width',n);bg.setAttribute('height',n);bg.setAttribute('fill','#fff');svg.appendChild(bg);for(var r=0;r<n;r++){for(var c=0;c<n;c++){if(qr.isDark(r,c)){var x=document.createElementNS(svg.namespaceURI,'rect');x.setAttribute('x',c);x.setAttribute('y',r);x.setAttribute('width',1);x.setAttribute('height',1);x.setAttribute('fill','#000');svg.appendChild(x)}}}el.appendChild(svg)}());</script></body></html><?php
	}
}
