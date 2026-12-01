<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Account {
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'endpoints' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'account_menu' ) );
		add_action( 'woocommerce_account_moje-eventy_endpoint', array( __CLASS__, 'render_my_events' ) );
		add_action( 'woocommerce_account_moje-vstupenky_endpoint', array( __CLASS__, 'render_my_tickets' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_requests' ), 5 );
		add_shortcode( 'fresh_event_submit', array( __CLASS__, 'submission_shortcode' ) );
		add_shortcode( 'fresh_event_start_list', array( __CLASS__, 'start_list_shortcode' ) );
		add_shortcode( 'adrenaline_my_tickets', array( __CLASS__, 'my_tickets_shortcode' ) );
	}

	public static function endpoints(): void {
		add_rewrite_endpoint( 'moje-eventy', EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( 'moje-vstupenky', EP_ROOT | EP_PAGES );
	}

	public static function account_menu( array $items ): array {
		$logout = $items['customer-logout'] ?? null;
		unset( $items['customer-logout'] );
		if ( Fresh_Event_Helpers::may_submit() || Fresh_Event_Helpers::is_organizer() ) {
			$items['moje-eventy'] = __( 'Moje eventy', 'fresh-event' );
		}
		$items['moje-vstupenky'] = __( 'Moje vstupenky', 'fresh-event' );
		if ( $logout ) {
			$items['customer-logout'] = $logout;
		}
		return $items;
	}

	public static function handle_requests(): void {
		if ( isset( $_POST['fresh_event_save_organizer'] ) ) {
			self::handle_organizer_submission();
		}
		if ( isset( $_POST['fresh_event_submit_event'] ) ) {
			self::handle_event_submission();
		}
		if ( isset( $_GET['fresh_event_export'], $_GET['event_id'] ) ) {
			$event_id = absint( $_GET['event_id'] );
			if ( ! is_user_logged_in() || ! Fresh_Event_Helpers::can_manage_event( $event_id ) ) {
				wp_die( esc_html__( 'Nemáte oprávnění k tomuto exportu.', 'fresh-event' ) );
			}
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'fresh_event_export_' . $event_id ) ) {
				wp_die( esc_html__( 'Neplatný bezpečnostní token.', 'fresh-event' ) );
			}
			self::stream_attendees_csv( $event_id );
		}
	}

	private static function handle_organizer_submission(): void {
        if(!Fresh_Event_Helpers::may_submit()){wc_add_notice('Vytváření organizátora není pro tento účet povoleno.','error');return;}
		if ( ! is_user_logged_in() ) {
			wc_add_notice( __( 'Pro vytvoření organizátora se nejprve přihlaste.', 'fresh-event' ), 'error' );
			return;
		}
		$nonce = isset( $_POST['fresh_event_organizer_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['fresh_event_organizer_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'fresh_event_save_organizer' ) ) {
			wc_add_notice( __( 'Formulář vypršel. Obnovte stránku a zkuste to znovu.', 'fresh-event' ), 'error' );
			return;
		}
		$user_id    = get_current_user_id();
		$profile_id = isset( $_POST['fresh_event_organizer_profile_id'] ) ? absint( $_POST['fresh_event_organizer_profile_id'] ) : 0;
		if ( $profile_id && ! Fresh_Event_Organizers::can_manage( $profile_id, $user_id ) ) {
			wc_add_notice( __( 'Tento profil organizátora nemůžete upravit.', 'fresh-event' ), 'error' );
			return;
		}
		$name        = isset( $_POST['organizer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['organizer_name'] ) ) : '';
		$description = isset( $_POST['organizer_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['organizer_description'] ) ) : '';
		if ( '' === $name || '' === $description ) {
			wc_add_notice( __( 'Vyplňte název i krátký popis organizátora.', 'fresh-event' ), 'error' );
			return;
		}
        $postarr = array(
			'post_type'    => Fresh_Event_Organizers::POST_TYPE,
			'post_status'  => 'publish',
			'post_title'   => $name,
			'post_excerpt' => $description,
			'post_author'  => $profile_id ? (int)get_post_field('post_author',$profile_id) : $user_id,
		);
		if ( $profile_id ) {
			$postarr['ID'] = $profile_id;
		}
		$saved_id = $profile_id ? wp_update_post(wp_slash($postarr),true) : wp_insert_post(wp_slash($postarr),true);
		if ( is_wp_error( $saved_id ) ) {
			wc_add_notice( $saved_id->get_error_message(), 'error' );
			return;
		}
		$user = wp_get_current_user();
		if ( ! in_array( 'fresh_event_organizer', (array) $user->roles, true ) && ! user_can( $user, 'manage_woocommerce' ) ) {
			$user->add_role( 'fresh_event_organizer' );
		}
		self::handle_profile_logo_upload( (int) $saved_id );
		wc_add_notice( __( 'Profil organizátora byl uložen.', 'fresh-event' ), 'success' );
		wp_safe_redirect( add_query_arg( 'event_action', 'organizers', wc_get_account_endpoint_url( 'moje-eventy' ) ) );
		exit;
	}

	private static function handle_profile_logo_upload( int $profile_id ): void {
		if ( empty( $_FILES['organizer_logo']['name'] ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment_id = media_handle_upload( 'organizer_logo', $profile_id );
		if ( is_wp_error( $attachment_id ) ) {
			wc_add_notice( $attachment_id->get_error_message(), 'error' );
			return;
		}
		set_post_thumbnail( $profile_id, $attachment_id );
	}

	private static function handle_event_submission(): void {
		if ( ! is_user_logged_in() ) {
			wc_add_notice( __( 'Pro vložení eventu se nejprve přihlaste.', 'fresh-event' ), 'error' );
			return;
		}
		$nonce = isset( $_POST['fresh_event_submit_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['fresh_event_submit_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'fresh_event_submit' ) ) {
			wc_add_notice( __( 'Formulář vypršel. Obnovte stránku a zkuste to znovu.', 'fresh-event' ), 'error' );
			return;
		}

		$user_id  = get_current_user_id();
        if (!Fresh_Event_Helpers::may_submit($user_id)) {wc_add_notice('Vkládání událostí není pro tento účet povoleno.','error');return;}
		$event_id = isset( $_POST['fresh_event_id'] ) ? absint( $_POST['fresh_event_id'] ) : 0;
        $is_new_event = ! $event_id;
        $event_create_key = 'fe_create_' . $user_id;
        if ( $is_new_event && ! current_user_can( 'manage_woocommerce' ) && (int) get_transient( $event_create_key ) >= 6 ) {
            wc_add_notice( 'Vytváříte příliš mnoho akcí. Zkuste to za hodinu.', 'error' ); return;
        }
		if ( $event_id && ! Fresh_Event_Helpers::can_manage_event( $event_id, $user_id ) ) {
			wc_add_notice( __( 'Tento event nemůžete upravit.', 'fresh-event' ), 'error' );
			return;
		}
		if ($event_id && !current_user_can('manage_woocommerce') && !in_array(get_post_status($event_id),['draft','pending'],true) && !(get_post_status($event_id)==='publish' && Fresh_Event_Community::mode($event_id)!=='paid')) {wc_add_notice('Publikovaný placený event může upravit pouze administrátor.','error');return;}
		$user = wp_get_current_user();

		$title            = isset( $_POST['event_title'] ) ? sanitize_text_field( wp_unslash( $_POST['event_title'] ) ) : '';
		$short_description= isset( $_POST['event_short_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['event_short_description'] ) ) : '';
		$description      = isset( $_POST['event_description'] ) ? wp_kses_post( wp_unslash( $_POST['event_description'] ) ) : '';
		$location         = isset( $_POST['event_location'] ) ? sanitize_text_field( wp_unslash( $_POST['event_location'] ) ) : '';
		$map_url          = isset( $_POST['event_map_url'] ) ? esc_url_raw( wp_unslash( $_POST['event_map_url'] ) ) : '';
		$start            = isset( $_POST['event_start'] ) ? Fresh_Event_Helpers::local_datetime_to_mysql( wp_unslash( $_POST['event_start'] ) ) : '';
		$end              = isset( $_POST['event_end'] ) ? Fresh_Event_Helpers::local_datetime_to_mysql( wp_unslash( $_POST['event_end'] ) ) : '';
		$registration_end = isset( $_POST['event_registration_end'] ) ? Fresh_Event_Helpers::local_datetime_to_mysql( wp_unslash( $_POST['event_registration_end'] ) ) : '';
		$capacity         = isset( $_POST['event_capacity'] ) ? absint( $_POST['event_capacity'] ) : 0;
        $is_free = isset( $_POST['event_kind'] ) ? $_POST['event_kind'] === 'free' : isset( $_POST['event_free'] );
        $mode = $is_free ? ( isset( $_POST['event_participation'] ) && $_POST['event_participation'] === 'public' ? 'public' : 'registration' ) : 'paid';
        $old_mode = $event_id ? Fresh_Event_Community::mode( $event_id ) : '';
        $old_state = $event_id ? Fresh_Event_Community::state( $event_id ) : 'confirmed';
        $previous_start = $event_id ? (string) get_post_meta( $event_id, '_fresh_event_start', true ) : '';
        $previous_location = $event_id ? (string) get_post_meta( $event_id, '_fresh_event_location', true ) : '';
        if ( $event_id && get_post_status( $event_id ) === 'publish' && !current_user_can( 'manage_woocommerce' ) && $mode !== $old_mode ) {
            wc_add_notice( 'U již zveřejněné akce nelze měnit režim účasti. Kontaktujte administrátora.', 'error' ); return;
        }
        $state = $is_free && isset( $_POST['event_interest'] ) ? 'interest' : ( $old_state === 'cancelled' ? 'cancelled' : 'confirmed' );
        $min_interested = max( 1, absint( $_POST['event_min_interested'] ?? 4 ) );
        $recurrence = isset( $_POST['event_recurrence'] ) && $_POST['event_recurrence'] === 'weekly' ? 'weekly' : '';
        $repeat_until = sanitize_text_field( wp_unslash( $_POST['event_repeat_until'] ?? '' ) );
        $repeat_exceptions = sanitize_text_field( wp_unslash( $_POST['event_repeat_exceptions'] ?? '' ) );
        $price = $is_free ? 0 : max( 0, (float) wc_format_decimal( isset( $_POST['event_price'] ) ? wp_unslash( $_POST['event_price'] ) : 0 ) );
		$profile_id       = isset( $_POST['event_organizer_profile_id'] ) ? absint( $_POST['event_organizer_profile_id'] ) : 0;
		$category_id        = isset( $_POST['event_category'] ) ? absint( $_POST['event_category'] ) : 0;
		$new_category_name  = isset( $_POST['event_new_category'] ) ? sanitize_text_field( wp_unslash( $_POST['event_new_category'] ) ) : '';

		if ( '' !== $new_category_name && !current_user_can('manage_woocommerce')) {wc_add_notice('Nové kategorie vytváří administrátor.','error');return;}
        if ( '' !== $new_category_name ) {
			$created_category_id = Fresh_Event_Helpers::get_or_create_event_category( $new_category_name );
			if ( ! $created_category_id ) {
				wc_add_notice( __( 'Novou kategorii se nepodařilo vytvořit. Zkuste jiný název, nebo vyberte kategorii ze seznamu.', 'fresh-event' ), 'error' );
				return;
			}
			$category_id = $created_category_id;
		}

		$allowed_categories = array_map( 'absint', array_keys( Fresh_Event_Helpers::event_category_options() ) );

		        if ( $start && $end && strcmp( $end, $start ) < 0 ) {
            wc_add_notice( 'Konec akce musí být stejný nebo pozdější než začátek.', 'error' );
            return;
        }
        if ( $start && new DateTimeImmutable( $start, wp_timezone() ) < current_datetime()->modify( '-2 hours' ) ) {
            wc_add_notice( 'Termín akce musí být v budoucnosti.', 'error' ); return;
        }
        if ( '' === $title || '' === $short_description || '' === $description || '' === $location || '' === $start ) {
			wc_add_notice( __( 'Vyplňte název, krátký popis, propozice, místo a začátek eventu.', 'fresh-event' ), 'error' );
			return;
		}
        if ( ! $profile_id ) {
            // First community event: automatically create a personal organizer card.
            $profile_id = wp_insert_post( array(
                'post_type' => Fresh_Event_Organizers::POST_TYPE, 'post_status' => 'publish',
                'post_author' => $user_id,
                'post_title' => $user->display_name ?: $user->user_login,
                'post_excerpt' => 'Člen komunity Adrenaline Race',
            ), true );
            if ( is_wp_error( $profile_id ) ) { wc_add_notice( 'Profil organizátora se nepodařilo vytvořit.', 'error' ); return; }
        }
        if ( ! Fresh_Event_Organizers::can_manage( $profile_id, $user_id ) || (int)get_post_field('post_author',$profile_id)!==($event_id ? (int)get_post_field('post_author',$event_id) : $user_id) ) {
			wc_add_notice( __( 'Vyberte platný profil organizátora.', 'fresh-event' ), 'error' );
			return;
		}
        if ( class_exists( 'ARC_Access' ) && ! ARC_Access::member( (int) get_post_field( 'post_author', $profile_id ) ) ) {
            wc_add_notice( 'Organizátorem může být pouze aktivní člen Fresh Community.', 'error' );
            return;
        }
		if ( ! $category_id || ! in_array( $category_id, $allowed_categories, true ) ) {
			wc_add_notice( __( 'Vyberte kategorii z povolené větve eventů.', 'fresh-event' ), 'error' );
			return;
		}
		if ( ! $is_free && $price <= 0 ) {
			wc_add_notice( __( 'Zadejte cenu startovného, nebo označte event jako bezplatný.', 'fresh-event' ), 'error' );
			return;
		}

        if ( $recurrence === 'weekly' && ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $repeat_until ) || $repeat_until < substr( $start, 0, 10 ) ) ) {
            wc_add_notice( 'Zadejte platné datum konce opakování.', 'error' ); return;
        }
		$postarr = array(
			'post_type'    => 'product',
			'post_title'   => $title,
			'post_excerpt' => $short_description,
			'post_content' => $description,
			'post_status'  => $is_free && ( ! $event_id || $old_mode !== 'paid' || current_user_can('manage_woocommerce') ) ? 'publish' : ( $event_id && current_user_can('manage_woocommerce') && get_post_status($event_id)==='publish' ? 'publish' : (($_POST['fresh_event_submit_event']??'')==='review' ? 'pending' : 'draft') ),
			'post_author'  => $event_id ? (int)get_post_field('post_author',$event_id) : $user_id,
		);
		if ( $event_id ) {
			$postarr['ID'] = $event_id;
		}

		$saved_id = $event_id ? wp_update_post(wp_slash($postarr),true) : wp_insert_post(wp_slash($postarr),true);
		if ( is_wp_error( $saved_id ) ) {
			wc_add_notice( $saved_id->get_error_message(), 'error' );
			return;
		}
		$event_id = (int) $saved_id;
        if ( $is_new_event && ! current_user_can( 'manage_woocommerce' ) ) {
            set_transient( $event_create_key, (int) get_transient( $event_create_key ) + 1, HOUR_IN_SECONDS );
        }

		$product = wc_get_product( $event_id );
		if ( ! $product || ! is_a( $product, 'WC_Product_Simple' ) ) {
			$product = new WC_Product_Simple( $event_id );
		}
		$product->set_regular_price( wc_format_decimal( $price ) );
		$product->set_price( wc_format_decimal( $price ) );
		$product->set_virtual( true );
        $product->set_manage_stock( $mode !== 'public' && $capacity > 0 );
        if ( $mode === 'public' || $capacity === 0 ) { $product->set_stock_status( 'instock' ); }
		$product->set_catalog_visibility( 'visible' );
		$product->save();

        update_post_meta( $event_id, '_fresh_event_enabled', 'yes' );
        update_post_meta( $event_id, '_fresh_event_participation', $mode );
        update_post_meta( $event_id, '_fresh_event_state', $state );
        update_post_meta( $event_id, '_fresh_event_min_interested', $min_interested );
        update_post_meta( $event_id, '_fresh_event_recurrence', $recurrence );
        update_post_meta( $event_id, '_fresh_event_repeat_until', $recurrence === 'weekly' ? $repeat_until : '' );
        update_post_meta( $event_id, '_fresh_event_repeat_exceptions', implode( ',', array_filter( array_map( 'trim', explode( ',', $repeat_exceptions ) ), static function( $d ) { return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ); } ) ) );
		update_post_meta( $event_id, '_fresh_event_organizer_id', (int)get_post_field('post_author',$event_id) );
		update_post_meta( $event_id, '_fresh_event_organizer_profile_id', $profile_id );
		update_post_meta( $event_id, '_fresh_event_start', $start );
		update_post_meta( $event_id, '_fresh_event_end', $end );
		update_post_meta( $event_id, '_fresh_event_registration_end', $registration_end );
		update_post_meta( $event_id, '_fresh_event_location', $location );
		update_post_meta( $event_id, '_fresh_event_map_url', $map_url );
		update_post_meta( $event_id, '_fresh_event_button_label', sanitize_text_field( isset( $_POST['event_button_label'] ) ? wp_unslash( $_POST['event_button_label'] ) : __( 'Registrovat se', 'fresh-event' ) ) );
		update_post_meta( $event_id, '_fresh_event_difficulty', sanitize_text_field( isset( $_POST['event_difficulty'] ) ? wp_unslash( $_POST['event_difficulty'] ) : '' ) );
		update_post_meta( $event_id, '_fresh_event_distance', sanitize_text_field( isset( $_POST['event_distance'] ) ? wp_unslash( $_POST['event_distance'] ) : '' ) );
		update_post_meta( $event_id, '_fresh_event_elevation', sanitize_text_field( isset( $_POST['event_elevation'] ) ? wp_unslash( $_POST['event_elevation'] ) : '' ) );
		update_post_meta( $event_id, '_fresh_event_public_start_list', isset( $_POST['event_public_start_list'] ) ? 'yes' : 'no' );
		Fresh_Event_Admin::sync_capacity( $event_id, $capacity );

		wp_set_object_terms( $event_id, array( $category_id ), 'product_cat' );

		self::handle_upload( 'event_featured_image', $event_id, true );
		self::handle_upload( 'event_ticket_template', $event_id, false );
        self::handle_gallery_uploads( $event_id );
        Fresh_Event_Community::notify_state( $event_id, $old_state, $state );
        Fresh_Event_Community::notify_details( $event_id, $previous_start, $previous_location );
        Fresh_Event_Recurrence::sync( $event_id );

		if (!in_array('fresh_event_organizer',(array)$user->roles,true) && !user_can($user,'manage_woocommerce'))$user->add_role('fresh_event_organizer');
        if(get_post_status($event_id)==='pending')do_action('fresh_event_submitted',$event_id,$user_id);
        wc_add_notice(get_post_status($event_id)==='pending'?'Event čeká na schválení administrátora.':'Event byl uložen.','success');

		$redirect = wc_get_account_endpoint_url( 'moje-eventy' );
		wp_safe_redirect( $redirect );
		exit;
	}

	private static function handle_upload( string $field, int $event_id, bool $featured ): void {
		if ( empty( $_FILES[ $field ]['name'] ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment_id = media_handle_upload( $field, $event_id );
		if ( is_wp_error( $attachment_id ) ) {
			wc_add_notice( $attachment_id->get_error_message(), 'error' );
			return;
		}
		if ( $featured ) {
			set_post_thumbnail( $event_id, $attachment_id );
		} else {
			update_post_meta( $event_id, '_fresh_event_ticket_template_id', $attachment_id );
		}
	}

	private static function handle_gallery_uploads( int $event_id ): void {
		$gallery_ids = array_filter( array_map( 'absint', explode( ',', (string) get_post_meta( $event_id, '_product_image_gallery', true ) ) ) );
		$remove_ids  = isset( $_POST['event_gallery_remove'] ) && is_array( $_POST['event_gallery_remove'] ) ? array_map( 'absint', wp_unslash( $_POST['event_gallery_remove'] ) ) : array();
		if ( $remove_ids ) {
			$gallery_ids = array_values( array_diff( $gallery_ids, $remove_ids ) );
		}

		if ( ! empty( $_FILES['event_gallery']['name'] ) && is_array( $_FILES['event_gallery']['name'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$files = $_FILES['event_gallery'];
			foreach ( $files['name'] as $index => $name ) {
				if ( empty( $name ) ) {
					continue;
				}
				$_FILES['fresh_event_gallery_item'] = array(
					'name'     => $files['name'][ $index ],
					'type'     => $files['type'][ $index ],
					'tmp_name' => $files['tmp_name'][ $index ],
					'error'    => $files['error'][ $index ],
					'size'     => $files['size'][ $index ],
				);
				$attachment_id = media_handle_upload( 'fresh_event_gallery_item', $event_id );
				if ( is_wp_error( $attachment_id ) ) {
					wc_add_notice( $attachment_id->get_error_message(), 'error' );
					continue;
				}
				$gallery_ids[] = (int) $attachment_id;
			}
			unset( $_FILES['fresh_event_gallery_item'] );
		}

		update_post_meta( $event_id, '_product_image_gallery', implode( ',', array_unique( $gallery_ids ) ) );
		wc_delete_product_transients( $event_id );
	}

	public static function render_my_events(): void {
		if ( ! Fresh_Event_Helpers::may_submit() && ! Fresh_Event_Helpers::is_organizer() ) {
			echo '<p>' . esc_html__( 'Pro přístup k eventům potřebujete roli Organizátor.', 'fresh-event' ) . '</p>';
			return;
		}

		$action   = isset( $_GET['event_action'] ) ? sanitize_key( $_GET['event_action'] ) : '';
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		if ( 'organizers' === $action || 'organizer_edit' === $action ) {
			$profile_id = isset( $_GET['profile_id'] ) ? absint( $_GET['profile_id'] ) : 0;
			self::render_organizer_profiles( 'organizer_edit' === $action && Fresh_Event_Organizers::can_manage( $profile_id ) ? $profile_id : 0 );
			return;
		}
		if ( 'new' === $action || ( 'edit' === $action && Fresh_Event_Helpers::can_manage_event( $event_id ) ) ) {
			self::render_event_form( 'edit' === $action ? $event_id : 0 );
			return;
		}
		if ( 'attendees' === $action && Fresh_Event_Helpers::can_manage_event( $event_id ) ) {
			self::render_organizer_attendees( $event_id );
			return;
		}

		$events = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'pending', 'publish', 'draft', 'private' ),
				'posts_per_page' => 100,
				'author'         => get_current_user_id(),
				'meta_key'       => '_fresh_event_enabled',
				'meta_value'     => 'yes',
                'meta_query' => array( array( 'key' => '_fresh_event_series_parent', 'compare' => 'NOT EXISTS' ) ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$base = wc_get_account_endpoint_url( 'moje-eventy' );
		self::render_organizer_summary();
		echo '<p class="fresh-event-actions"><a class="button alt" href="' . esc_url( add_query_arg( 'event_action', 'new', $base ) ) . '">' . esc_html__( 'Přidat nový event', 'fresh-event' ) . '</a> <a class="button" href="' . esc_url( add_query_arg( 'event_action', 'organizers', $base ) ) . '">' . esc_html__( 'Spravovat organizátory', 'fresh-event' ) . '</a></p>';
		echo '<div class="fresh-event-account-table"><table class="woocommerce-orders-table shop_table shop_table_responsive"><thead><tr><th>' . esc_html__( 'Event', 'fresh-event' ) . '</th><th>' . esc_html__( 'Termín', 'fresh-event' ) . '</th><th>' . esc_html__( 'Kapacita', 'fresh-event' ) . '</th><th>' . esc_html__( 'Finance', 'fresh-event' ) . '</th><th>' . esc_html__( 'Stav', 'fresh-event' ) . '</th><th>' . esc_html__( 'Akce', 'fresh-event' ) . '</th></tr></thead><tbody>';
		if ( ! $events ) {
			echo '<tr><td colspan="6">' . esc_html__( 'Zatím jste nevložili žádný event.', 'fresh-event' ) . '</td></tr>';
		}
		foreach ( $events as $event ) {
			$product   = wc_get_product( $event->ID );
			$capacity  = (int) get_post_meta( $event->ID, '_fresh_event_capacity', true );
			$available = $product ? max( 0, (int) $product->get_stock_quantity() ) : 0;
			$status     = 'publish' === $event->post_status ? __( 'Schváleno', 'fresh-event' ) : ( 'pending' === $event->post_status ? __( 'Čeká na schválení', 'fresh-event' ) : get_post_status_object( $event->post_status )->label );
			$finance    = Fresh_Event_Commissions::event_financials( $event->ID );
			$finance_html = sprintf( __( 'Tržba: %1$s<br>Provize: %2$s<br>Pro organizátora: %3$s', 'fresh-event' ), wc_price( $finance['gross'] ), wc_price( $finance['platform'] ), wc_price( $finance['organizer'] ) );
			$profile_id  = Fresh_Event_Organizers::get_event_profile_id( $event->ID );
			$event_title = esc_html( $event->post_title ) . ( $profile_id ? '<small class="fresh-event-row-organizer">' . esc_html( get_the_title( $profile_id ) ) . '</small>' : '' );
			$actions    = '<a href="' . esc_url( add_query_arg( array( 'event_action' => 'edit', 'event_id' => $event->ID ), $base ) ) . '">' . esc_html__( 'Upravit', 'fresh-event' ) . '</a> · <a href="' . esc_url( add_query_arg( array( 'event_action' => 'attendees', 'event_id' => $event->ID ), $base ) ) . '">' . esc_html__( 'Účastníci', 'fresh-event' ) . '</a>';
			echo '<tr><td data-title="Event">' . wp_kses_post( $event_title ) . '</td><td data-title="Termín">' . esc_html( Fresh_Event_Helpers::format_datetime( (string) get_post_meta( $event->ID, '_fresh_event_start', true ) ) ) . '</td><td data-title="Kapacita">' . esc_html( $capacity ? ( $capacity - $available ) . ' / ' . $capacity : 'bez omezení' ) . '</td><td data-title="Finance">' . wp_kses_post( $finance_html ) . '</td><td data-title="Stav">' . esc_html( $status ) . '</td><td data-title="Akce">' . wp_kses_post( $actions ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( class_exists( 'Fresh_Event_Payouts' ) ) { Fresh_Event_Payouts::render_account(); }
	}

	private static function render_organizer_summary(): void {
		$profiles = Fresh_Event_Organizers::get_for_user( get_current_user_id() );
		echo '<section class="fresh-event-organizer-summary"><h3>' . esc_html__( 'Moji organizátoři', 'fresh-event' ) . '</h3><div class="fresh-event-organizer-list">';
		if ( ! $profiles ) {
			echo '<p>' . esc_html__( 'Nejdříve vytvořte profil organizátora. Potom jej přiřadíte ke každému eventu.', 'fresh-event' ) . '</p>';
		}
		foreach ( $profiles as $profile ) {
			echo '<div class="fresh-event-organizer-mini">' . get_the_post_thumbnail( $profile->ID, 'thumbnail' ) . '<div><strong>' . esc_html( $profile->post_title ) . '</strong><p>' . esc_html( $profile->post_excerpt ) . '</p></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div></section>';
	}

	private static function render_organizer_profiles( int $profile_id = 0 ): void {
		$profiles = Fresh_Event_Organizers::get_for_user( get_current_user_id() );
		$profile  = $profile_id ? get_post( $profile_id ) : null;
		$base     = wc_get_account_endpoint_url( 'moje-eventy' );
		echo '<p><a href="' . esc_url( $base ) . '">← ' . esc_html__( 'Zpět na moje eventy', 'fresh-event' ) . '</a></p><div class="fresh-event-organizer-manager"><section><h3>' . esc_html__( 'Profily organizátorů', 'fresh-event' ) . '</h3>';
		if ( ! $profiles ) {
			echo '<p>' . esc_html__( 'Zatím nemáte vytvořeného organizátora.', 'fresh-event' ) . '</p>';
		}
		foreach ( $profiles as $item ) {
			$edit_url = add_query_arg( array( 'event_action' => 'organizer_edit', 'profile_id' => $item->ID ), $base );
			echo '<article class="fresh-event-organizer-edit-card">' . get_the_post_thumbnail( $item->ID, 'thumbnail' ) . '<div><h4>' . esc_html( $item->post_title ) . '</h4><p>' . esc_html( $item->post_excerpt ) . '</p><a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Upravit', 'fresh-event' ) . '</a></div></article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</section>';
		?>
		<form class="fresh-event-form fresh-event-organizer-form" method="post" enctype="multipart/form-data">
			<?php wp_nonce_field( 'fresh_event_save_organizer', 'fresh_event_organizer_nonce' ); ?>
			<input type="hidden" name="fresh_event_organizer_profile_id" value="<?php echo esc_attr( $profile_id ); ?>">
			<h3><?php echo esc_html( $profile ? __( 'Upravit organizátora', 'fresh-event' ) : __( 'Přidat organizátora', 'fresh-event' ) ); ?></h3>
			<p class="form-row"><label><?php esc_html_e( 'Název organizátora *', 'fresh-event' ); ?></label><input type="text" name="organizer_name" required value="<?php echo esc_attr( $profile ? $profile->post_title : '' ); ?>"></p>
			<p class="form-row"><label><?php esc_html_e( 'Krátký popis organizátora *', 'fresh-event' ); ?></label><textarea name="organizer_description" rows="5" maxlength="600" required><?php echo esc_textarea( $profile ? $profile->post_excerpt : '' ); ?></textarea></p>
			<p class="form-row"><label><?php esc_html_e( 'Logo nebo obrázek organizátora', 'fresh-event' ); ?></label><input type="file" name="organizer_logo" accept="image/jpeg,image/png,image/webp"></p>
			<button class="button alt" type="submit" name="fresh_event_save_organizer" value="1"><?php esc_html_e( 'Uložit organizátora', 'fresh-event' ); ?></button>
		</form></div>
		<?php
	}

	public static function submission_shortcode(): string {
		if ( ! is_user_logged_in() ) {
			return '<p>' . sprintf( wp_kses_post( __( 'Pro vložení eventu se <a href="%s">přihlaste</a>.', 'fresh-event' ) ), esc_url( wc_get_page_permalink( 'myaccount' ) ) ) . '</p>';
		}
		ob_start();
		self::render_event_form( 0 );
		return (string) ob_get_clean();
	}

	public static function my_tickets_shortcode(): string {
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Pro zobrazení vstupenek se přihlaste.', 'fresh-event' ) . '</p>';
		}
		ob_start();
		self::render_my_tickets();
		return (string) ob_get_clean();
	}

	private static function render_event_form( int $event_id ): void {
        if (!Fresh_Event_Helpers::may_submit() || ($event_id && !current_user_can('manage_woocommerce') && !in_array(get_post_status($event_id),['draft','pending'],true) && !(get_post_status($event_id)==='publish' && Fresh_Event_Community::mode($event_id)!=='paid'))) {echo '<p>Úpravy této události provádí administrátor.</p>';return;}
		$post       = $event_id ? get_post( $event_id ) : null;
		$product    = $event_id ? wc_get_product( $event_id ) : null;
		$profiles   = Fresh_Event_Organizers::get_for_user( get_current_user_id() );
		$categories = Fresh_Event_Helpers::event_category_options();

		$current_categories = $event_id ? wp_get_object_terms( $event_id, 'product_cat', array( 'fields' => 'ids' ) ) : array();
		$template_id = $event_id ? (int) get_post_meta( $event_id, '_fresh_event_ticket_template_id', true ) : 0;
		$profile_id  = $event_id ? Fresh_Event_Organizers::get_event_profile_id( $event_id ) : 0;
		$profile_id  = $profile_id ?: ( count( $profiles ) === 1 ? (int) $profiles[0]->ID : 0 );
		$gallery_ids = $event_id ? array_filter( array_map( 'absint', explode( ',', (string) get_post_meta( $event_id, '_product_image_gallery', true ) ) ) ) : array();
		?>
		<form class="fresh-event-form" method="post" enctype="multipart/form-data">
			<?php wp_nonce_field( 'fresh_event_submit', 'fresh_event_submit_nonce' ); ?>
			<input type="hidden" name="fresh_event_id" value="<?php echo esc_attr( $event_id ); ?>">
            <h3><?php echo esc_html( $event_id ? __( 'Upravit event', 'fresh-event' ) : __( 'Nový event', 'fresh-event' ) ); ?></h3>
            <p class="form-row"><label>Typ akce</label><select name="event_kind" id="fe-event-kind"><option value="free" <?php selected( ! $product || (float) $product->get_price() === 0.0 ); ?>>Bezplatná</option><option value="paid" <?php selected( $product && (float) $product->get_price() > 0 ); ?>>Placená</option></select></p>
            <p class="form-row fe-free-only"><label>Účast na bezplatné akci</label><select name="event_participation" id="fe-event-participation"><option value="public" <?php selected( $event_id && Fresh_Event_Community::mode($event_id)==='public' ); ?>>Veřejná, bez přihlášení a bez omezení</option><option value="registration" <?php selected( ! $event_id || Fresh_Event_Community::mode($event_id)==='registration' ); ?>>S přihlášením účastníků</option></select></p>
            <p class="fe-free-only"><label><input type="checkbox" name="event_interest" value="1" <?php checked( $event_id && Fresh_Event_Community::state($event_id)==='interest' ); ?>> Zjišťujeme zájem – akce proběhne po potvrzení organizátorem</label></p>
            <p class="form-row fe-free-only"><label>Požadovaný počet zájemců</label><input type="number" min="1" name="event_min_interested" value="<?php echo esc_attr( (int) get_post_meta($event_id,'_fresh_event_min_interested',true) ?: 4 ); ?>"></p>
			<p class="form-row form-row-wide"><label><?php esc_html_e( 'Název eventu *', 'fresh-event' ); ?></label><input type="text" name="event_title" required value="<?php echo esc_attr( $post ? $post->post_title : '' ); ?>"></p>
			<p class="form-row form-row-wide"><label><?php esc_html_e( 'Krátký popis eventu *', 'fresh-event' ); ?></label><textarea name="event_short_description" rows="4" maxlength="1200" required><?php echo esc_textarea( $post ? $post->post_excerpt : '' ); ?></textarea><small><?php esc_html_e( 'Uloží se jako Short description produktu WooCommerce.', 'fresh-event' ); ?></small></p>
			<p class="form-row form-row-wide"><label><?php esc_html_e( 'Propozice eventu *', 'fresh-event' ); ?></label><textarea name="event_description" rows="10" required><?php echo esc_textarea( $post ? $post->post_content : '' ); ?></textarea><small><?php esc_html_e( 'Uloží se jako hlavní Description produktu WooCommerce.', 'fresh-event' ); ?></small></p>
			<div class="fresh-event-grid">
				<p class="form-row"><label><?php esc_html_e( 'Organizátor *', 'fresh-event' ); ?></label><select name="event_organizer_profile_id"><option value="0"><?php esc_html_e( 'Můj osobní profil (vytvoří se automaticky)', 'fresh-event' ); ?></option><?php foreach ( $profiles as $profile ) : ?><option value="<?php echo esc_attr( $profile->ID ); ?>" <?php selected( $profile_id, $profile->ID ); ?>><?php echo esc_html( $profile->post_title ); ?></option><?php endforeach; ?></select><small>Fotografie a odkaz organizátora se návštěvníkům zobrazí z jeho veřejného komunitního profilu. Soukromé profily se nezveřejňují.</small></p>
				<p class="form-row"><label><?php esc_html_e( 'Začátek *', 'fresh-event' ); ?></label><input type="datetime-local" name="event_start" required value="<?php echo esc_attr( Fresh_Event_Helpers::mysql_to_input( (string) get_post_meta( $event_id, '_fresh_event_start', true ) ) ); ?>"></p>
				<p class="form-row"><label><?php esc_html_e( 'Konec', 'fresh-event' ); ?></label><input type="datetime-local" name="event_end" value="<?php echo esc_attr( Fresh_Event_Helpers::mysql_to_input( (string) get_post_meta( $event_id, '_fresh_event_end', true ) ) ); ?>"></p>
				<p class="form-row"><label><?php esc_html_e( 'Konec registrace', 'fresh-event' ); ?></label><input type="datetime-local" name="event_registration_end" value="<?php echo esc_attr( Fresh_Event_Helpers::mysql_to_input( (string) get_post_meta( $event_id, '_fresh_event_registration_end', true ) ) ); ?>"></p>
				<p class="form-row"><label><?php esc_html_e( 'Místo *', 'fresh-event' ); ?></label><input type="text" name="event_location" required value="<?php echo esc_attr( (string) get_post_meta( $event_id, '_fresh_event_location', true ) ); ?>"></p>
				<p class="form-row"><label><?php esc_html_e( 'Odkaz na mapu', 'fresh-event' ); ?></label><input type="url" name="event_map_url" value="<?php echo esc_attr( (string) get_post_meta( $event_id, '_fresh_event_map_url', true ) ); ?>" placeholder="https://maps.google.com/..."></p>
				<p class="form-row fe-registered-only"><label>Limit účastníků (0 = bez limitu)</label><input type="number" name="event_capacity" min="0" value="<?php echo esc_attr( (string) get_post_meta( $event_id, '_fresh_event_capacity', true ) ); ?>"></p>
				<p class="form-row fe-paid-only"><label>Cena startovného *</label><input type="number" name="event_price" min="0" step="0.01" value="<?php echo esc_attr( $product ? $product->get_regular_price() : '' ); ?>"></p>
				<p class="form-row"><label><?php esc_html_e( 'Kategorie eventu *', 'fresh-event' ); ?></label><select name="event_category"><option value="0"><?php esc_html_e( '— vyberte —', 'fresh-event' ); ?></option><?php foreach ( $categories as $category_id => $category_name ) : ?><option value="<?php echo esc_attr( $category_id ); ?>" <?php selected( in_array( (int) $category_id, $current_categories, true ) ); ?>><?php echo esc_html( $category_name ); ?></option><?php endforeach; ?></select><?php if ( ! $categories ) : ?><small class="fresh-event-error"><?php esc_html_e( 'Administrátor nejprve musí v nastavení Fresh Event vybrat kořenovou kategorii.', 'fresh-event' ); ?></small><?php endif; ?></p>
				<p class="form-row">
					<label><?php esc_html_e( 'Nebo zadejte název nové kategorie', 'fresh-event' ); ?></label>
					<input type="text" name="event_new_category" <?php disabled(!current_user_can('manage_woocommerce')); ?> maxlength="60" placeholder="<?php esc_attr_e( 'např. Zimní běhy', 'fresh-event' ); ?>" />
					<small><?php esc_html_e( 'Vyplňte jen pokud v seznamu výše chybí vhodná kategorie — nová se vytvoří automaticky ve stromu eventů.', 'fresh-event' ); ?></small>
				</p>
				<p class="form-row"><label><?php esc_html_e( 'Obtížnost', 'fresh-event' ); ?></label><input type="text" name="event_difficulty" value="<?php echo esc_attr( (string) get_post_meta( $event_id, '_fresh_event_difficulty', true ) ); ?>"></p>
				<p class="form-row"><label><?php esc_html_e( 'Délka / trasa', 'fresh-event' ); ?></label><input type="text" name="event_distance" value="<?php echo esc_attr( (string) get_post_meta( $event_id, '_fresh_event_distance', true ) ); ?>"></p>
				<p class="form-row"><label><?php esc_html_e( 'Převýšení', 'fresh-event' ); ?></label><input type="text" name="event_elevation" value="<?php echo esc_attr( (string) get_post_meta( $event_id, '_fresh_event_elevation', true ) ); ?>"></p>
                <p class="form-row"><label>Opakování</label><select name="event_recurrence"><option value="">Jednorázová akce</option><option value="weekly" <?php selected( get_post_meta($event_id,'_fresh_event_recurrence',true),'weekly' ); ?>>Každý týden</option></select></p>
                <p class="form-row"><label>Opakovat do (včetně)</label><input type="date" name="event_repeat_until" value="<?php echo esc_attr((string)get_post_meta($event_id,'_fresh_event_repeat_until',true)); ?>"></p>
                <p class="form-row"><label>Vynechané termíny (YYYY-MM-DD, oddělené čárkou)</label><input type="text" name="event_repeat_exceptions" value="<?php echo esc_attr((string)get_post_meta($event_id,'_fresh_event_repeat_exceptions',true)); ?>"></p>
                <p class="form-row"><label><?php esc_html_e( 'Text tlačítka', 'fresh-event' ); ?></label><input type="text" name="event_button_label" value="<?php echo esc_attr( (string) ( get_post_meta( $event_id, '_fresh_event_button_label', true ) ?: __( 'Registrovat se', 'fresh-event' ) ) ); ?>"></p>
			</div>
			<p class="form-row"><label><?php esc_html_e( 'Hlavní obrázek eventu / produktu', 'fresh-event' ); ?></label><input type="file" name="event_featured_image" accept="image/jpeg,image/png,image/webp"><?php if ( $event_id && has_post_thumbnail( $event_id ) ) : ?><span class="fresh-event-current-image"><?php echo get_the_post_thumbnail( $event_id, 'thumbnail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php endif; ?></p>
			<p class="form-row"><label><?php esc_html_e( 'Další obrázky eventu / galerie produktu', 'fresh-event' ); ?></label><input type="file" name="event_gallery[]" accept="image/jpeg,image/png,image/webp" multiple><small><?php esc_html_e( 'Můžete označit a nahrát několik obrázků najednou.', 'fresh-event' ); ?></small></p>
			<?php if ( $gallery_ids ) : ?><div class="fresh-event-gallery-manager"><?php foreach ( $gallery_ids as $gallery_id ) : ?><label><?php echo wp_get_attachment_image( $gallery_id, 'thumbnail' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><input type="checkbox" name="event_gallery_remove[]" value="<?php echo esc_attr( $gallery_id ); ?>"> <?php esc_html_e( 'Odebrat', 'fresh-event' ); ?></span></label><?php endforeach; ?></div><?php endif; ?>
			<p class="form-row"><label><?php esc_html_e( 'Podklad ticketu', 'fresh-event' ); ?></label><input type="file" name="event_ticket_template" accept="image/jpeg,image/png,image/webp"><?php if ( $template_id ) : ?> <a href="<?php echo esc_url( wp_get_attachment_url( $template_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Aktuální podklad', 'fresh-event' ); ?></a><?php endif; ?></p>
			<p><label class="fresh-event-check"><input type="checkbox" name="event_public_start_list" value="1" <?php checked( get_post_meta( $event_id, '_fresh_event_public_start_list', true ), 'yes' ); ?>> <?php esc_html_e( 'Povolit veřejnou startovní listinu (jméno a tým)', 'fresh-event' ); ?></label></p>
			<p class="fresh-event-note">Bezplatná akce bude publikována ihned. Placený event se uloží jako koncept nebo odešle ke schválení administrátorovi.</p>
			<button class="button" type="submit" name="fresh_event_submit_event" value="draft" <?php disabled( ! $categories ); ?>>Uložit / zveřejnit bezplatnou akci</button> <button class="button alt" type="submit" name="fresh_event_submit_event" value="review" <?php disabled( ! $categories ); ?>>Odeslat placenou ke schválení</button>
		</form>
		<?php
	}

	private static function render_organizer_attendees( int $event_id ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'fresh_event_attendees';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d ORDER BY last_name, first_name", $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$base  = wc_get_account_endpoint_url( 'moje-eventy' );
		$export_url = wp_nonce_url( add_query_arg( array( 'fresh_event_export' => 1, 'event_id' => $event_id ), home_url( '/' ) ), 'fresh_event_export_' . $event_id );
		echo '<p><a href="' . esc_url( $base ) . '">← ' . esc_html__( 'Zpět na eventy', 'fresh-event' ) . '</a></p><h3>' . esc_html( get_the_title( $event_id ) ) . '</h3><p><a class="button" href="' . esc_url( $export_url ) . '">' . esc_html__( 'Stáhnout CSV', 'fresh-event' ) . '</a></p>';
		echo '<table class="shop_table shop_table_responsive"><thead><tr><th>' . esc_html__( 'Jméno', 'fresh-event' ) . '</th><th>' . esc_html__( 'Kontakt', 'fresh-event' ) . '</th><th>' . esc_html__( 'Tým', 'fresh-event' ) . '</th><th>' . esc_html__( 'Objednávka', 'fresh-event' ) . '</th><th>' . esc_html__( 'Stav', 'fresh-event' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">' . esc_html__( 'Zatím nejsou přihlášeni žádní účastníci.', 'fresh-event' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( trim( $row->first_name . ' ' . $row->last_name ) ) . '</td><td>' . esc_html( $row->email ) . '<br>' . esc_html( $row->phone ) . '</td><td>' . esc_html( $row->team ) . '</td><td>#' . esc_html( $row->order_id ) . '</td><td>' . esc_html( Fresh_Event_Helpers::status_label( $row->status ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function render_my_tickets(): void {
		global $wpdb;
		$user_id = get_current_user_id();
		$attendees = $wpdb->prefix . 'fresh_event_attendees';
		$tickets   = $wpdb->prefix . 'fresh_event_tickets';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.*, a.first_name, a.last_name FROM {$tickets} t INNER JOIN {$attendees} a ON a.id=t.attendee_id WHERE a.user_id=%d ORDER BY t.created_at DESC", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		echo '<h3>' . esc_html__( 'Moje vstupenky', 'fresh-event' ) . '</h3><table class="shop_table shop_table_responsive"><thead><tr><th>' . esc_html__( 'Event', 'fresh-event' ) . '</th><th>' . esc_html__( 'Účastník', 'fresh-event' ) . '</th><th>' . esc_html__( 'Kód', 'fresh-event' ) . '</th><th>' . esc_html__( 'Stav', 'fresh-event' ) . '</th><th>' . esc_html__( 'Vstupenka', 'fresh-event' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">' . esc_html__( 'Zatím nemáte žádnou vstupenku.', 'fresh-event' ) . '</td></tr>';
		}
		foreach ( $rows as $ticket ) {
			echo '<tr><td>' . esc_html( get_the_title( $ticket->event_id ) ) . '</td><td>' . esc_html( trim( $ticket->first_name . ' ' . $ticket->last_name ) ) . '</td><td><code>' . esc_html( $ticket->code ) . '</code></td><td>' . esc_html( Fresh_Event_Helpers::status_label( $ticket->status ) ) . '</td><td><a class="button" href="' . esc_url( Fresh_Event_Helpers::ticket_url( $ticket ) ) . '">' . esc_html__( 'Zobrazit / vytisknout', 'fresh-event' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function start_list_shortcode( array $atts ): string {
		global $wpdb;
		$atts = shortcode_atts( array( 'event_id' => 0 ), $atts, 'fresh_event_start_list' );
		$event_id = absint( $atts['event_id'] );
		if ( ! $event_id || 'yes' !== get_post_meta( $event_id, '_fresh_event_public_start_list', true ) ) {
			return '<p>' . esc_html__( 'Veřejná startovní listina není dostupná.', 'fresh-event' ) . '</p>';
		}
		$table = $wpdb->prefix . 'fresh_event_attendees';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT first_name,last_name,team FROM {$table} WHERE event_id=%d AND status='paid' AND public_consent=1 ORDER BY last_name,first_name", $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		ob_start();
		echo '<table class="fresh-event-start-list"><thead><tr><th>' . esc_html__( 'Účastník', 'fresh-event' ) . '</th><th>' . esc_html__( 'Tým', 'fresh-event' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( trim( $row->first_name . ' ' . $row->last_name ) ) . '</td><td>' . esc_html( $row->team ) . '</td></tr>';
		}
		echo '</tbody></table>';
		return (string) ob_get_clean();
	}

	public static function stream_attendees_csv( int $event_id ): void {
		global $wpdb;
		if ( ! $event_id ) {
			wp_die( esc_html__( 'Chybí event.', 'fresh-event' ) );
		}
		$table = $wpdb->prefix . 'fresh_event_attendees';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id=%d ORDER BY last_name,first_name", $event_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="startovni-listina-' . sanitize_file_name( get_the_title( $event_id ) ) . '.csv"' );
		$output = fopen( 'php://output', 'w' );
		fwrite( $output, "\xEF\xBB\xBF" );
		fputcsv( $output, array( 'Jméno', 'Příjmení', 'E-mail', 'Telefon', 'Tým', 'Veřejná listina', 'Objednávka', 'Stav', 'Odbaveno' ), ';' );
		foreach ( $rows as $row ) {
			fputcsv( $output, array( $row['first_name'], $row['last_name'], $row['email'], $row['phone'], $row['team'], $row['public_consent'] ? 'ano' : 'ne', $row['order_id'], $row['status'], $row['checked_in_at'] ), ';' );
		}
		fclose( $output );
		exit;
	}
}
