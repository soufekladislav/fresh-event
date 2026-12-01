<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Admin {
	public static function init(): void {
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_product', array( __CLASS__, 'save_meta_box' ), 20, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 30 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
        add_action( 'admin_notices', array( __CLASS__, 'invalid_date_notice' ) );
		add_action( 'admin_post_fresh_event_export_attendees', array( __CLASS__, 'export_attendees' ) );
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'product_columns' ) );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'product_column_content' ), 10, 2 );
	}

	public static function add_meta_box(): void {
		add_meta_box(
			'fresh-event-data',
			__( 'Fresh Event', 'fresh-event' ),
			array( __CLASS__, 'render_meta_box' ),
			'product',
			'normal',
			'high'
		);
	}

	public static function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'fresh_event_save_product', 'fresh_event_product_nonce' );
		$enabled      = Fresh_Event_Helpers::is_event( $post->ID );
		$organizer_id = (int) get_post_meta( $post->ID, '_fresh_event_organizer_id', true );
		$organizer_id = $organizer_id ?: (int) $post->post_author;
		$profile_id   = Fresh_Event_Organizers::get_event_profile_id( $post->ID );
		$profiles     = get_posts( array( 'post_type' => Fresh_Event_Organizers::POST_TYPE, 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'title', 'order' => 'ASC' ) );
		$template_id  = (int) get_post_meta( $post->ID, '_fresh_event_ticket_template_id', true );
		?>
		<style>
			.fe-admin-grid{display:grid;grid-template-columns:repeat(2,minmax(220px,1fr));gap:16px}.fe-admin-grid label{display:block;font-weight:600;margin-bottom:5px}.fe-admin-grid input,.fe-admin-grid select{width:100%}.fe-admin-wide{grid-column:1/-1}.fe-note{color:#646970;margin:4px 0 0}@media(max-width:782px){.fe-admin-grid{grid-template-columns:1fr}}
		</style>
		<p><label><input type="checkbox" name="fresh_event_enabled" value="yes" <?php checked( $enabled || ( isset( $_GET['fresh_event_new'] ) && $_GET['fresh_event_new'] === '1' ) ); ?>> <strong><?php esc_html_e( 'Tento produkt je event', 'fresh-event' ); ?></strong></label></p>
		<div class="fe-admin-grid">
            <div class="fe-admin-wide"><label for="fe_participation">Režim události</label><select name="fresh_event_participation" id="fe_participation">
                <option value="public" <?php selected( Fresh_Event_Community::mode( $post->ID ), 'public' ); ?>>Bezplatná veřejná – bez přihlášení</option>
                <option value="registration" <?php selected( Fresh_Event_Community::mode( $post->ID ), 'registration' ); ?>>Bezplatná s přihlášením</option>
                <option value="paid" <?php selected( Fresh_Event_Community::mode( $post->ID ), 'paid' ); ?>>Placená s registrací</option>
            </select></div>
            <div><label>Stav konání</label><select name="fresh_event_state">
                <option value="confirmed" <?php selected( Fresh_Event_Community::state( $post->ID ), 'confirmed' ); ?>>Potvrzeno</option>
                <option value="interest" <?php selected( Fresh_Event_Community::state( $post->ID ), 'interest' ); ?>>Zjišťujeme zájem</option>
                <option value="cancelled" <?php selected( Fresh_Event_Community::state( $post->ID ), 'cancelled' ); ?>>Zrušeno</option>
            </select></div>
            <div><label>Minimální počet zájemců (pro potvrzení)</label><input type="number" min="1" name="fresh_event_min_interested" value="<?php echo esc_attr( max( 1, (int) get_post_meta( $post->ID, '_fresh_event_min_interested', true ) ) ); ?>"></div>
            <div><label>Opakování</label><select name="fresh_event_recurrence"><option value="">Jednorázová akce</option><option value="weekly" <?php selected( get_post_meta( $post->ID, '_fresh_event_recurrence', true ), 'weekly' ); ?>>Každý týden</option></select></div>
            <div><label>Opakovat do (včetně)</label><input type="date" name="fresh_event_repeat_until" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_fresh_event_repeat_until', true ) ); ?>"></div>
            <div class="fe-admin-wide"><label>Vynechané termíny (YYYY-MM-DD, oddělené čárkou)</label><input type="text" name="fresh_event_repeat_exceptions" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_fresh_event_repeat_exceptions', true ) ); ?>"><p class="fe-note">Vynechání brání vytvoření nového výskytu. Již zveřejněný termín je nutné zrušit samostatně.</p></div>
			<div><label for="fe_start"><?php esc_html_e( 'Začátek eventu', 'fresh-event' ); ?></label><input id="fe_start" type="datetime-local" name="fresh_event_start" value="<?php echo esc_attr( Fresh_Event_Helpers::mysql_to_input( (string) get_post_meta( $post->ID, '_fresh_event_start', true ) ) ); ?>"></div>
			<div><label for="fe_end"><?php esc_html_e( 'Konec eventu', 'fresh-event' ); ?></label><input id="fe_end" type="datetime-local" name="fresh_event_end" value="<?php echo esc_attr( Fresh_Event_Helpers::mysql_to_input( (string) get_post_meta( $post->ID, '_fresh_event_end', true ) ) ); ?>"></div>
			<div><label for="fe_registration_end"><?php esc_html_e( 'Konec registrace', 'fresh-event' ); ?></label><input id="fe_registration_end" type="datetime-local" name="fresh_event_registration_end" value="<?php echo esc_attr( Fresh_Event_Helpers::mysql_to_input( (string) get_post_meta( $post->ID, '_fresh_event_registration_end', true ) ) ); ?>"></div>
			<div><label for="fe_location"><?php esc_html_e( 'Místo', 'fresh-event' ); ?></label><input id="fe_location" type="text" name="fresh_event_location" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_fresh_event_location', true ) ); ?>"></div>
			<div><label for="fe_event_type"><?php esc_html_e( 'Typ eventu', 'fresh-event' ); ?></label><select id="fe_event_type" name="fresh_event_type"><option value=""><?php esc_html_e( '— nevybráno —', 'fresh-event' ); ?></option><?php foreach ( Fresh_Event_Helpers::event_types() as $fe_type_slug => $fe_type_label ) : ?><option value="<?php echo esc_attr( $fe_type_slug ); ?>" <?php selected( get_post_meta( $post->ID, '_fresh_event_type', true ), $fe_type_slug ); ?>><?php echo esc_html( $fe_type_label ); ?></option><?php endforeach; ?></select><p class="fe-note"><?php esc_html_e( 'Určuje, pod kterým filtrem se event zobrazí v archivu eventů.', 'fresh-event' ); ?></p></div>
			<div><label for="fe_map_url"><?php esc_html_e( 'Odkaz na mapu', 'fresh-event' ); ?></label><input id="fe_map_url" type="url" name="fresh_event_map_url" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_fresh_event_map_url', true ) ); ?>"></div>
			<div><label for="fe_capacity"><?php esc_html_e( 'Maximální počet účastníků', 'fresh-event' ); ?></label><input id="fe_capacity" type="number" min="0" name="fresh_event_capacity" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_fresh_event_capacity', true ) ); ?>"></div>
			<div><label for="fe_button_label"><?php esc_html_e( 'Text registračního tlačítka', 'fresh-event' ); ?></label><input id="fe_button_label" type="text" name="fresh_event_button_label" value="<?php echo esc_attr( (string) ( get_post_meta( $post->ID, '_fresh_event_button_label', true ) ?: __( 'Registrovat se', 'fresh-event' ) ) ); ?>"></div>
			<div><label for="fe_ticket_prefix"><?php esc_html_e( 'Prefix kódu ticketu', 'fresh-event' ); ?></label><input id="fe_ticket_prefix" type="text" maxlength="16" name="fresh_event_ticket_prefix" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_fresh_event_ticket_prefix', true ) ); ?>" placeholder="AR"><p class="fe-note"><?php esc_html_e( 'Použije se pouze pro nově vystavené tickety.', 'fresh-event' ); ?></p></div>
			<div><label for="fe_difficulty"><?php esc_html_e( 'Obtížnost', 'fresh-event' ); ?></label><input id="fe_difficulty" type="text" name="fresh_event_difficulty" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_fresh_event_difficulty', true ) ); ?>"></div>
			<div><label for="fe_distance"><?php esc_html_e( 'Délka / trasa', 'fresh-event' ); ?></label><input id="fe_distance" type="text" name="fresh_event_distance" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_fresh_event_distance', true ) ); ?>"></div>
			<div><label for="fe_elevation"><?php esc_html_e( 'Převýšení', 'fresh-event' ); ?></label><input id="fe_elevation" type="text" name="fresh_event_elevation" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_fresh_event_elevation', true ) ); ?>"></div>
			<div><label for="fe_organizer"><?php esc_html_e( 'Uživatelský účet organizátora', 'fresh-event' ); ?></label><?php
				wp_dropdown_users(
					array(
						'name'             => 'fresh_event_organizer_id',
						'id'               => 'fe_organizer',
						'selected'         => $organizer_id,
						'show_option_none' => __( '— vyberte —', 'fresh-event' ),
					)
				);
			?></div>
			<div><label for="fe_organizer_profile"><?php esc_html_e( 'Profil organizátora', 'fresh-event' ); ?></label><select id="fe_organizer_profile" name="fresh_event_organizer_profile_id"><option value="0"><?php esc_html_e( '— vyberte —', 'fresh-event' ); ?></option><?php foreach ( $profiles as $profile ) : $owner = get_userdata( (int) $profile->post_author ); ?><option value="<?php echo esc_attr( $profile->ID ); ?>" <?php selected( $profile_id, $profile->ID ); ?>><?php echo esc_html( $profile->post_title . ( $owner ? ' — ' . $owner->display_name : '' ) ); ?></option><?php endforeach; ?></select></div>
			<div><label for="fe_commission_type"><?php esc_html_e( 'Typ provize platformy', 'fresh-event' ); ?></label><select id="fe_commission_type" name="fresh_event_commission_type"><option value="percent" <?php selected( get_post_meta( $post->ID, '_fresh_event_commission_type', true ), 'percent' ); ?>><?php esc_html_e( 'Procento z prodejní ceny', 'fresh-event' ); ?></option><option value="fixed" <?php selected( get_post_meta( $post->ID, '_fresh_event_commission_type', true ), 'fixed' ); ?>><?php esc_html_e( 'Pevná částka za registraci', 'fresh-event' ); ?></option></select></div>
			<div><label for="fe_commission_value"><?php esc_html_e( 'Dohodnutá provize', 'fresh-event' ); ?></label><input id="fe_commission_value" type="number" min="0" step="0.01" name="fresh_event_commission_value" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_fresh_event_commission_value', true ) ); ?>"><p class="fe-note"><?php esc_html_e( 'Affiliate provize se počítá pouze z této provize, nikoli z celého startovného.', 'fresh-event' ); ?></p></div>
			<div class="fe-admin-wide"><label for="fe_ticket_template"><?php esc_html_e( 'Vlastní podklad ticketu (JPG, PNG nebo WEBP)', 'fresh-event' ); ?></label><input id="fe_ticket_template" type="file" accept="image/jpeg,image/png,image/webp" name="fresh_event_ticket_template"><?php if ( $template_id ) : ?><p><a href="<?php echo esc_url( wp_get_attachment_url( $template_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Zobrazit aktuální podklad', 'fresh-event' ); ?></a></p><?php endif; ?></div>
		</div>
		<?php
	}

    public static function invalid_date_notice(): void {
        if ( isset( $_GET['fe_invalid_organizer'] ) && sanitize_key( wp_unslash( $_GET['fe_invalid_organizer'] ) ) === '1' ) {
            echo '<div class="notice notice-error"><p>Organizátorem musí být aktivní člen Fresh Community. Změny Fresh Event nebyly uloženy.</p></div>';
        }
        if ( isset( $_GET['fe_invalid_end'] ) && sanitize_key( wp_unslash( $_GET['fe_invalid_end'] ) ) === '1' ) {
            echo '<div class="notice notice-error"><p>Konec události musí být stejný nebo pozdější než začátek. Údaje Fresh Event nebyly uloženy.</p></div>';
        }
    }

	public static function save_meta_box( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['fresh_event_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fresh_event_product_nonce'] ) ), 'fresh_event_save_product' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

        if ( isset( $_POST['fresh_event_enabled'] ) && class_exists( 'ARC_Access' ) ) {
            $selected_user = absint( $_POST['fresh_event_organizer_id'] ?? 0 );
            $selected_profile = absint( $_POST['fresh_event_organizer_profile_id'] ?? 0 );
            if ( $selected_profile && Fresh_Event_Organizers::POST_TYPE === get_post_type( $selected_profile ) ) {
                $selected_user = (int) get_post_field( 'post_author', $selected_profile );
            }
            if ( ! $selected_user ) { $selected_user = (int) $post->post_author; }
            if ( ! ARC_Access::member( $selected_user ) ) {
                add_filter( 'redirect_post_location', static function ( $url ) {
                    return add_query_arg( 'fe_invalid_organizer', '1', $url );
                }, 99 );
                return;
            }
        }
		$enabled = isset( $_POST['fresh_event_enabled'] ) ? 'yes' : 'no';
        if ( $enabled === 'yes' ) {
            $start = isset( $_POST['fresh_event_start'] ) ? Fresh_Event_Helpers::local_datetime_to_mysql( wp_unslash( $_POST['fresh_event_start'] ) ) : '';
            $end = isset( $_POST['fresh_event_end'] ) ? Fresh_Event_Helpers::local_datetime_to_mysql( wp_unslash( $_POST['fresh_event_end'] ) ) : '';
            if ( $start && $end && strcmp( $end, $start ) < 0 ) {
                add_filter( 'redirect_post_location', static function ( $url ) {
                    return add_query_arg( 'fe_invalid_end', '1', $url );
                }, 99 );
                return;
            }
        }
		update_post_meta( $post_id, '_fresh_event_enabled', $enabled );
		if ( 'yes' !== $enabled ) {
			return;
		}

        $mode = isset( $_POST['fresh_event_participation'] ) ? sanitize_key( wp_unslash( $_POST['fresh_event_participation'] ) ) : Fresh_Event_Community::mode( $post_id );
        if ( ! in_array( $mode, array( 'public', 'registration', 'paid' ), true ) ) { $mode = 'registration'; }
        $old_state = Fresh_Event_Community::state( $post_id );
        $previous_start = (string) get_post_meta( $post_id, '_fresh_event_start', true );
        $previous_location = (string) get_post_meta( $post_id, '_fresh_event_location', true );
        $state = isset( $_POST['fresh_event_state'] ) ? sanitize_key( wp_unslash( $_POST['fresh_event_state'] ) ) : $old_state;
        if ( ! in_array( $state, array( 'interest', 'confirmed', 'cancelled' ), true ) ) { $state = 'confirmed'; }
        update_post_meta( $post_id, '_fresh_event_participation', $mode );
        update_post_meta( $post_id, '_fresh_event_state', $state );
        update_post_meta( $post_id, '_fresh_event_min_interested', max( 1, absint( $_POST['fresh_event_min_interested'] ?? 1 ) ) );
        $recurrence = isset( $_POST['fresh_event_recurrence'] ) && $_POST['fresh_event_recurrence'] === 'weekly' ? 'weekly' : '';
        update_post_meta( $post_id, '_fresh_event_recurrence', $recurrence );
        $until = sanitize_text_field( wp_unslash( $_POST['fresh_event_repeat_until'] ?? '' ) );
        update_post_meta( $post_id, '_fresh_event_repeat_until', preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) ? $until : '' );
        $exceptions = sanitize_text_field( wp_unslash( $_POST['fresh_event_repeat_exceptions'] ?? '' ) );
        update_post_meta( $post_id, '_fresh_event_repeat_exceptions', implode( ',', array_filter( array_map( 'trim', explode( ',', $exceptions ) ), static function ( $d ) { return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ); } ) ) );
        $fields = array(
			'fresh_event_location'     => '_fresh_event_location',
			'fresh_event_button_label' => '_fresh_event_button_label',
			'fresh_event_difficulty'   => '_fresh_event_difficulty',
			'fresh_event_distance'     => '_fresh_event_distance',
			'fresh_event_elevation'    => '_fresh_event_elevation',
			'fresh_event_ticket_prefix'=> '_fresh_event_ticket_prefix',
		);
		foreach ( $fields as $input => $meta ) {
			$value = isset( $_POST[ $input ] ) ? sanitize_text_field( wp_unslash( $_POST[ $input ] ) ) : '';
			update_post_meta( $post_id, $meta, $value );
		}
				$fe_allowed_types = array_keys( Fresh_Event_Helpers::event_types() );
		$fe_event_type    = isset( $_POST['fresh_event_type'] ) ? sanitize_text_field( wp_unslash( $_POST['fresh_event_type'] ) ) : '';
		update_post_meta( $post_id, '_fresh_event_type', in_array( $fe_event_type, $fe_allowed_types, true ) ? $fe_event_type : '' );
		$map_url = isset( $_POST['fresh_event_map_url'] ) ? esc_url_raw( wp_unslash( $_POST['fresh_event_map_url'] ) ) : '';
		update_post_meta( $post_id, '_fresh_event_map_url', $map_url );
		foreach ( array( 'start', 'end', 'registration_end' ) as $date_key ) {
			$input = 'fresh_event_' . $date_key;
			$value = isset( $_POST[ $input ] ) ? Fresh_Event_Helpers::local_datetime_to_mysql( wp_unslash( $_POST[ $input ] ) ) : '';
			update_post_meta( $post_id, '_fresh_event_' . $date_key, $value );
		}

		$organizer_id = isset( $_POST['fresh_event_organizer_id'] ) ? absint( $_POST['fresh_event_organizer_id'] ) : 0;
		update_post_meta( $post_id, '_fresh_event_organizer_id', $organizer_id );
		if ( $organizer_id ) {
			remove_action( 'save_post_product', array( __CLASS__, 'save_meta_box' ), 20 );
			wp_update_post( array( 'ID' => $post_id, 'post_author' => $organizer_id ) );
			add_action( 'save_post_product', array( __CLASS__, 'save_meta_box' ), 20, 2 );
		}
		$profile_id = isset( $_POST['fresh_event_organizer_profile_id'] ) ? absint( $_POST['fresh_event_organizer_profile_id'] ) : 0;
		if ( Fresh_Event_Organizers::POST_TYPE === get_post_type( $profile_id ) ) {
			update_post_meta( $post_id, '_fresh_event_organizer_profile_id', $profile_id );
			$profile_owner_id = (int) get_post_field( 'post_author', $profile_id );
			if ( $profile_owner_id && $profile_owner_id !== $organizer_id ) {
				update_post_meta( $post_id, '_fresh_event_organizer_id', $profile_owner_id );
				remove_action( 'save_post_product', array( __CLASS__, 'save_meta_box' ), 20 );
				wp_update_post( array( 'ID' => $post_id, 'post_author' => $profile_owner_id ) );
				add_action( 'save_post_product', array( __CLASS__, 'save_meta_box' ), 20, 2 );
			}
		} else {
			delete_post_meta( $post_id, '_fresh_event_organizer_profile_id' );
		}

		$type = isset( $_POST['fresh_event_commission_type'] ) && 'fixed' === $_POST['fresh_event_commission_type'] ? 'fixed' : 'percent';
		$value = isset( $_POST['fresh_event_commission_value'] ) ? max( 0, (float) wc_format_decimal( wp_unslash( $_POST['fresh_event_commission_value'] ) ) ) : 0;
		update_post_meta( $post_id, '_fresh_event_commission_type', $type );
		update_post_meta( $post_id, '_fresh_event_commission_value', $value );

		$capacity = isset( $_POST['fresh_event_capacity'] ) ? max( 0, absint( $_POST['fresh_event_capacity'] ) ) : 0;
		self::sync_capacity( $post_id, $capacity );
        if ( $mode !== 'paid' ) {
            $product = wc_get_product( $post_id );
            if ( $product ) { $product->set_regular_price( '0' ); $product->set_price( '0' ); $product->save(); }
        }
        Fresh_Event_Community::notify_state( $post_id, $old_state, $state );
        Fresh_Event_Community::notify_details( $post_id, $previous_start, $previous_location );
        Fresh_Event_Recurrence::sync( $post_id );
		update_post_meta( $post_id, '_virtual', 'yes' );
        update_post_meta( $post_id, '_manage_stock', $mode !== 'public' && $capacity > 0 ? 'yes' : 'no' );

		if ( ! empty( $_FILES['fresh_event_ticket_template']['name'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$attachment_id = media_handle_upload( 'fresh_event_ticket_template', $post_id );
			if ( ! is_wp_error( $attachment_id ) ) {
				update_post_meta( $post_id, '_fresh_event_ticket_template_id', $attachment_id );
			}
		}
	}

	public static function sync_capacity( int $product_id, int $new_capacity ): void {
		$product = wc_get_product( $product_id );
		$old_capacity = (int) get_post_meta( $product_id, '_fresh_event_capacity', true );
		$current_stock = $product ? max( 0, (int) $product->get_stock_quantity() ) : 0;
		$sold          = max( 0, $old_capacity - $current_stock );
		$new_stock     = max( 0, $new_capacity - $sold );

		update_post_meta( $product_id, '_fresh_event_capacity', $new_capacity );
		update_post_meta( $product_id, '_virtual', 'yes' );
        $managed = Fresh_Event_Community::mode( $product_id ) !== 'public' && $new_capacity > 0;
        update_post_meta( $product_id, '_manage_stock', $managed ? 'yes' : 'no' );
		update_post_meta( $product_id, '_stock', wc_stock_amount( $new_stock ) );
		update_post_meta( $product_id, '_stock_status', ! $managed || $new_stock > 0 ? 'instock' : 'outofstock' );
		wc_delete_product_transients( $product_id );
	}


    /**
     * Menu is registered centrally by Fresh_Event_Admin_Overview.
     * Keep this hook method for backward compatibility with extensions.
     */
    public static function admin_menu(): void {
        // Intentionally empty – avoids duplicate WooCommerce menu entries.
    }

	public static function register_settings(): void {
		register_setting(
			'fresh_event_settings',
			'fresh_event_root_category_id',
			array(
				'type'              => 'integer',
				'sanitize_callback' => static function ( $value ): int {
					$value = absint( $value );
					return term_exists( $value, 'product_cat' ) ? $value : 0;
				},
				'default'           => 0,
			)
		);
	}

	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$selected  = Fresh_Event_Helpers::root_category_id();
		$categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'orderby' => 'name' ) );
		?>
		<div class="wrap"><h1><?php esc_html_e( 'Fresh Event – nastavení', 'fresh-event' ); ?></h1><form method="post" action="options.php">
			<?php settings_fields( 'fresh_event_settings' ); ?>
			<table class="form-table"><tr><th scope="row"><label for="fresh_event_root_category_id"><?php esc_html_e( 'Kořenová kategorie eventů', 'fresh-event' ); ?></label></th><td><select id="fresh_event_root_category_id" name="fresh_event_root_category_id"><option value="0"><?php esc_html_e( 'Automaticky podle slugu „eventy“', 'fresh-event' ); ?></option><?php if ( ! is_wp_error( $categories ) ) : foreach ( $categories as $category ) : ?><option value="<?php echo esc_attr( $category->term_id ); ?>" <?php selected( $selected, $category->term_id ); ?>><?php echo esc_html( $category->name ); ?></option><?php endforeach; endif; ?></select><p class="description"><?php esc_html_e( 'Organizátor ve frontendovém formuláři uvidí pouze tuto kategorii a její podkategorie.', 'fresh-event' ); ?></p></td></tr></table>
			<?php submit_button(); ?>
		</form></div>
		<?php
	}

	public static function render_attendees_page(): void {
		global $wpdb;
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		$table    = $wpdb->prefix . 'fresh_event_attendees';
		$where    = $event_id ? $wpdb->prepare( ' WHERE event_id = %d', $event_id ) : '';
		$rows     = $wpdb->get_results( "SELECT * FROM {$table}{$where} ORDER BY created_at DESC LIMIT 1000" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$events   = get_posts(
			array(
				'post_type'      => 'product',
				'posts_per_page' => 200,
				'meta_key'       => '_fresh_event_enabled',
				'meta_value'     => 'yes',
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		?>
		<div class="wrap"><h1><?php esc_html_e( 'Účastníci eventů', 'fresh-event' ); ?></h1>
		<form method="get"><input type="hidden" name="page" value="fresh-event-attendees"><select name="event_id"><option value="0"><?php esc_html_e( 'Všechny eventy', 'fresh-event' ); ?></option><?php foreach ( $events as $event ) : ?><option value="<?php echo esc_attr( $event->ID ); ?>" <?php selected( $event_id, $event->ID ); ?>><?php echo esc_html( $event->post_title ); ?></option><?php endforeach; ?></select> <?php submit_button( __( 'Filtrovat', 'fresh-event' ), 'secondary', '', false ); ?> <?php if ( $event_id ) : ?><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fresh_event_export_attendees&event_id=' . $event_id ), 'fresh_event_export_' . $event_id ) ); ?>"><?php esc_html_e( 'Export CSV', 'fresh-event' ); ?></a><?php endif; ?></form>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Event', 'fresh-event' ); ?></th><th><?php esc_html_e( 'Účastník', 'fresh-event' ); ?></th><th><?php esc_html_e( 'Kontakt', 'fresh-event' ); ?></th><th><?php esc_html_e( 'Tým', 'fresh-event' ); ?></th><th><?php esc_html_e( 'Objednávka', 'fresh-event' ); ?></th><th><?php esc_html_e( 'Stav', 'fresh-event' ); ?></th></tr></thead><tbody><?php if ( $rows ) : foreach ( $rows as $row ) : ?><tr><td><a href="<?php echo esc_url( get_edit_post_link( $row->event_id ) ); ?>"><?php echo esc_html( get_the_title( $row->event_id ) ); ?></a></td><td><?php echo esc_html( trim( $row->first_name . ' ' . $row->last_name ) ); ?></td><td><?php echo esc_html( $row->email ); ?><br><?php echo esc_html( $row->phone ); ?></td><td><?php echo esc_html( $row->team ); ?></td><td><a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $row->order_id ) ); ?>">#<?php echo esc_html( $row->order_id ); ?></a></td><td><?php echo esc_html( Fresh_Event_Helpers::status_label( $row->status ) ); ?></td></tr><?php endforeach; else : ?><tr><td colspan="6"><?php esc_html_e( 'Zatím nejsou evidováni žádní účastníci.', 'fresh-event' ); ?></td></tr><?php endif; ?></tbody></table></div>
		<?php
	}

	public static function export_attendees(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Nemáte oprávnění.', 'fresh-event' ) );
		}
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		check_admin_referer( 'fresh_event_export_' . $event_id );
		Fresh_Event_Account::stream_attendees_csv( $event_id );
	}

	public static function product_columns( array $columns ): array {
		$columns['fresh_event'] = __( 'Event', 'fresh-event' );
		return $columns;
	}

	public static function product_column_content( string $column, int $post_id ): void {
		if ( 'fresh_event' === $column && Fresh_Event_Helpers::is_event( $post_id ) ) {
			echo '<span aria-label="' . esc_attr__( 'Fresh Event', 'fresh-event' ) . '">✓</span>';
		}
	}
}
