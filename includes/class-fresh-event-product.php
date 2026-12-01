<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Product {
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'event_details' ), 22 );
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'attendee_fields' ) );
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( __CLASS__, 'button_text' ), 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( __CLASS__, 'button_text' ), 10, 2 );
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'is_purchasable' ), 10, 2 );
		add_shortcode( 'fresh_events', array( __CLASS__, 'events_shortcode' ) );
		add_shortcode( 'adrenaline_events', array( __CLASS__, 'events_shortcode' ) );
	}

	public static function assets(): void {
		// The [fresh_events] shortcode is used by Elementor product-category archives.
		// Those screens are not is_product(), is_page() or is_account_page().
		// Load the small shared stylesheet on all front-end requests so shortcode cards
		// never become unstyled when placed inside a taxonomy/archive template.
		wp_enqueue_style( 'fresh-event', FRESH_EVENT_URL . 'assets/css/frontend.css', array(), FRESH_EVENT_VERSION );
		if ( is_product() || is_account_page() || is_page() ) {
			wp_enqueue_script( 'fresh-event', FRESH_EVENT_URL . 'assets/js/frontend.js', array(), FRESH_EVENT_VERSION, true );
		}
	}

	public static function event_details(): void {
		global $product;
		if ( ! $product || ! Fresh_Event_Helpers::is_event( $product->get_id() ) ) {
			return;
		}
		$id         = $product->get_id();
		$start      = (string) get_post_meta( $id, '_fresh_event_start', true );
		$end        = (string) get_post_meta( $id, '_fresh_event_end', true );
		$reg_end    = (string) get_post_meta( $id, '_fresh_event_registration_end', true );
		$location   = (string) get_post_meta( $id, '_fresh_event_location', true );
		$map_url    = (string) get_post_meta( $id, '_fresh_event_map_url', true );
		$difficulty = (string) get_post_meta( $id, '_fresh_event_difficulty', true );
		$distance   = (string) get_post_meta( $id, '_fresh_event_distance', true );
		$elevation  = (string) get_post_meta( $id, '_fresh_event_elevation', true );
		$capacity   = (int) get_post_meta( $id, '_fresh_event_capacity', true );
		$available  = max( 0, (int) $product->get_stock_quantity() );
        $mode = Fresh_Event_Community::mode( $id );
        $state = Fresh_Event_Community::state( $id );
		?>
		<section class="fresh-event-details" aria-label="<?php esc_attr_e( 'Informace o eventu', 'fresh-event' ); ?>">
			<h3><?php esc_html_e( 'Informace o eventu', 'fresh-event' ); ?></h3>
			<dl>
				<?php if ( $start ) : ?><div><dt><?php esc_html_e( 'Začátek', 'fresh-event' ); ?></dt><dd><?php echo esc_html( self::readable_start( $start ) ); ?></dd></div><?php endif; ?>
				<?php if ( $end && ( ! $start || strcmp( $end, $start ) >= 0 ) ) : ?><div><dt><?php esc_html_e( 'Konec', 'fresh-event' ); ?></dt><dd><?php echo esc_html( self::readable_start( $end ) ); ?></dd></div><?php endif; ?>
				<?php if ( $location ) : ?><div><dt><?php esc_html_e( 'Místo', 'fresh-event' ); ?></dt><dd><?php if ( $map_url ) : ?><a href="<?php echo esc_url( $map_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $location ); ?></a><?php else : echo esc_html( $location ); endif; ?></dd></div><?php endif; ?>
				<?php if ( $difficulty ) : ?><div><dt><?php esc_html_e( 'Obtížnost', 'fresh-event' ); ?></dt><dd><?php echo esc_html( $difficulty ); ?></dd></div><?php endif; ?>
				<?php if ( $distance ) : ?><div><dt><?php esc_html_e( 'Trasa', 'fresh-event' ); ?></dt><dd><?php echo esc_html( $distance ); ?></dd></div><?php endif; ?>
				<?php if ( $elevation ) : ?><div><dt><?php esc_html_e( 'Převýšení', 'fresh-event' ); ?></dt><dd><?php echo esc_html( $elevation ); ?></dd></div><?php endif; ?>
                <?php if ( $mode !== 'public' && $capacity > 0 ) : ?><div><dt>Volná místa</dt><dd><?php echo esc_html( $available . ' / ' . $capacity ); ?></dd></div><?php endif; ?>
                <?php if ( $mode === 'public' ) : ?><div><dt>Účast</dt><dd>Veřejná, bez registrace</dd></div><?php endif; ?>
                <?php if ( $state !== 'confirmed' ) : ?><div><dt>Stav</dt><dd><?php echo esc_html( $state === 'interest' ? 'Zjišťujeme zájem' : 'Zrušeno' ); ?></dd></div><?php endif; ?>
				<?php if ( $reg_end ) : ?><div><dt><?php esc_html_e( 'Registrace do', 'fresh-event' ); ?></dt><dd><?php echo esc_html( Fresh_Event_Helpers::format_datetime( $reg_end ) ); ?></dd></div><?php endif; ?>
			</dl>
		</section>
		<?php
	}

	public static function attendee_fields(): void {
		global $product;
		if ( ! $product || ! Fresh_Event_Helpers::is_event( $product->get_id() ) || ! self::registration_open( $product->get_id() ) || ! Fresh_Event_Community::is_registerable( $product->get_id() ) ) {
			return;
		}
		$user = wp_get_current_user();
		$public_list = 'yes' === get_post_meta( $product->get_id(), '_fresh_event_public_start_list', true );
		?>
		<div class="fresh-event-attendees" data-fresh-event-attendees>
			<h3><?php esc_html_e( 'Údaje účastníků', 'fresh-event' ); ?></h3>
			<p class="fresh-event-note"><?php esc_html_e( 'Pro každé rezervované místo vyplňte samostatného účastníka.', 'fresh-event' ); ?></p>
			<div data-attendee-list>
				<fieldset class="fresh-event-attendee" data-attendee="0"><legend><?php esc_html_e( 'Účastník 1', 'fresh-event' ); ?></legend>
					<div class="fresh-event-grid">
						<p><label><?php esc_html_e( 'Jméno *', 'fresh-event' ); ?></label><input type="text" required data-field="first_name" name="fresh_event_attendees[0][first_name]" value="<?php echo esc_attr( $user->exists() ? $user->first_name : '' ); ?>"></p>
						<p><label><?php esc_html_e( 'Příjmení *', 'fresh-event' ); ?></label><input type="text" required data-field="last_name" name="fresh_event_attendees[0][last_name]" value="<?php echo esc_attr( $user->exists() ? $user->last_name : '' ); ?>"></p>
						<p><label><?php esc_html_e( 'E-mail *', 'fresh-event' ); ?></label><input type="email" required data-field="email" name="fresh_event_attendees[0][email]" value="<?php echo esc_attr( $user->exists() ? $user->user_email : '' ); ?>"></p>
						<p><label><?php esc_html_e( 'Telefon', 'fresh-event' ); ?></label><input type="tel" data-field="phone" name="fresh_event_attendees[0][phone]"></p>
						<p><label><?php esc_html_e( 'Tým / klub', 'fresh-event' ); ?></label><input type="text" data-field="team" name="fresh_event_attendees[0][team]"></p>
						<?php if ( $public_list ) : ?><p><label class="fresh-event-check"><input type="checkbox" value="1" data-field="public_consent" name="fresh_event_attendees[0][public_consent]"> <?php esc_html_e( 'Souhlasím se zobrazením jména a týmu ve veřejné startovní listině.', 'fresh-event' ); ?></label></p><?php endif; ?>
					</div>
				</fieldset>
			</div>
		</div>
		<?php
	}

	public static function button_text( string $text, WC_Product $product ): string {
		if ( Fresh_Event_Helpers::is_event( $product->get_id() ) ) {
			return (string) ( get_post_meta( $product->get_id(), '_fresh_event_button_label', true ) ?: __( 'Registrovat se', 'fresh-event' ) );
		}
		return $text;
	}

	public static function is_purchasable( bool $purchasable, WC_Product $product ): bool {
		if ( Fresh_Event_Helpers::is_event( $product->get_id() ) && ( ! self::registration_open( $product->get_id() ) || ! Fresh_Event_Community::is_registerable( $product->get_id() ) ) ) {
			return false;
		}
		return $purchasable;
	}

	public static function registration_open( int $product_id ): bool {
		$registration_end = (string) get_post_meta( $product_id, '_fresh_event_registration_end', true );
		$start = (string) get_post_meta( $product_id, '_fresh_event_start', true );
		try {
			$now = current_datetime();
			if ( $registration_end && $now > new DateTimeImmutable( $registration_end, wp_timezone() ) ) {
				return false;
			}
			return ! $start || $now < new DateTimeImmutable( $start, wp_timezone() );
		} catch ( Exception $exception ) {
			return true;
		}
	}


    /** Localized weekday, Czech site locale, and human-readable time. */
    public static function readable_start( string $mysql_datetime ): string {
        if ( ! $mysql_datetime ) { return ''; }
        try {
            $date = new DateTimeImmutable( $mysql_datetime, wp_timezone() );
            return wp_date( 'l j. n. Y, H:i', $date->getTimestamp(), wp_timezone() );
        } catch ( Exception $e ) {
            return '';
        }
    }

    /**
     * Return only the configured Eventy children, excluding unrelated shop categories.
     * Each event may be assigned more than one real WooCommerce category.
     */
    public static function category_data( int $event_id ): array {
        $root = Fresh_Event_Helpers::root_category_id();
        if ( ! $root ) { return array(); }
        $terms = get_the_terms( $event_id, 'product_cat' );
        if ( ! $terms || is_wp_error( $terms ) ) { return array(); }
        $result = array();
        foreach ( $terms as $term ) {
            if ( (int) $term->term_id === $root ) { continue; }
            $parents = get_ancestors( (int) $term->term_id, 'product_cat', 'taxonomy' );
            if ( in_array( $root, array_map( 'absint', $parents ), true ) ) {
                $result[ $term->slug ] = array(
                    'name' => $term->name,
                    'depth' => count( $parents ),
                );
            }
        }
        uasort( $result, static function ( $a, $b ) {
            return $b['depth'] <=> $a['depth'];
        } );
        return array_map( static function ( $row ) {
            return $row['name'];
        }, $result );
    }

    public static function events_shortcode( array $atts ): string {
        $atts = shortcode_atts( array( 'limit' => 12, 'category' => '', 'q' => '', 'day' => '' ), $atts, 'fresh_events' );
        $query_args = array(
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => max( 1, min( 100, absint( $atts['limit'] ) ) ),
            'meta_query'     => array(
                'relation' => 'AND',
                array( 'key' => '_fresh_event_enabled', 'value' => 'yes' ),
                'start_clause' => array(
                    'key' => '_fresh_event_start',
                    'compare' => 'EXISTS',
                    'type' => 'DATETIME',
                ),
                array(
                    'relation' => 'OR',
                    array(
                        'key' => '_fresh_event_start',
                        'value' => current_datetime()->format( 'Y-m-d H:i:s' ),
                        'compare' => '>=',
                        'type' => 'DATETIME',
                    ),
                    array(
                        'relation' => 'AND',
                        array(
                            'key' => '_fresh_event_start',
                            'value' => current_datetime()->format( 'Y-m-d H:i:s' ),
                            'compare' => '<',
                            'type' => 'DATETIME',
                        ),
                        array(
                            'key' => '_fresh_event_end',
                            'value' => current_datetime()->format( 'Y-m-d H:i:s' ),
                            'compare' => '>=',
                            'type' => 'DATETIME',
                        ),
                    ),
                ),
            ),
            'orderby' => array( 'start_clause' => 'ASC' ),
        );
        $category = trim( (string) $atts['category'] );
        if ( $category !== '' ) {
            $slugs = array_filter( array_map( 'sanitize_title', array_map( 'trim', explode( ',', $category ) ) ) );
            if ( $slugs ) {
                $query_args['tax_query'] = array(
                    array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => array_values( $slugs ) ),
                );
            }
        }

        $day = sanitize_text_field( (string) $atts['day'] );
        if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
            $from = $day . ' 00:00:00';
            $until = $day . ' 23:59:59';
            $query_args['meta_query'][] = array(
                'relation' => 'OR',
                array(
                    'key' => '_fresh_event_start',
                    'value' => array( $from, $until ),
                    'compare' => 'BETWEEN',
                    'type' => 'DATETIME',
                ),
                array(
                    'relation' => 'AND',
                    array(
                        'key' => '_fresh_event_start',
                        'value' => $from,
                        'compare' => '<',
                        'type' => 'DATETIME',
                    ),
                    array(
                        'key' => '_fresh_event_end',
                        'value' => $from,
                        'compare' => '>=',
                        'type' => 'DATETIME',
                    ),
                ),
            );
        }

        $search = trim( sanitize_text_field( (string) $atts['q'] ) );
        $search_filter = null;
        if ( $search !== '' ) {
            // Search title, description, place and WP organizer name without altering
            // any other WordPress query. The filter is detached after this query.
            $search_filter = static function ( $sql, $wp_query ) use ( $search ) {
                if ( $wp_query->get( 'fe_browser_search' ) !== $search ) {
                    return $sql;
                }
                global $wpdb;
                $like = '%' . $wpdb->esc_like( $search ) . '%';
                return $sql . $wpdb->prepare(
                    " AND (
                        {$wpdb->posts}.post_title LIKE %s OR
                        {$wpdb->posts}.post_excerpt LIKE %s OR
                        {$wpdb->posts}.post_content LIKE %s OR
                        EXISTS (SELECT 1 FROM {$wpdb->postmeta} fe_l
                            WHERE fe_l.post_id={$wpdb->posts}.ID
                            AND fe_l.meta_key='_fresh_event_location'
                            AND fe_l.meta_value LIKE %s) OR
                        EXISTS (SELECT 1 FROM {$wpdb->users} fe_u
                            WHERE fe_u.ID={$wpdb->posts}.post_author
                            AND fe_u.display_name LIKE %s)
                    ) ",
                    $like, $like, $like, $like, $like
                );
            };
            $query_args['fe_browser_search'] = $search;
            add_filter( 'posts_search', $search_filter, 10, 2 );
        }
        $query = new WP_Query( $query_args );
        if ( $search_filter ) {
            remove_filter( 'posts_search', $search_filter, 10 );
        }
        ob_start();
        echo '<div class="fresh-events-grid" data-fe-event-list>';
        if ( ! $query->have_posts() ) {
            echo '<p>' . esc_html__( 'Momentálně nejsou vypsané žádné budoucí eventy.', 'fresh-event' ) . '</p>';
        }
        while ( $query->have_posts() ) {
            $query->the_post();
            $id = get_the_ID();
            $product = wc_get_product( $id );
            if ( ! $product ) { continue; }
            $start = (string) get_post_meta( $id, '_fresh_event_start', true );
            $end = (string) get_post_meta( $id, '_fresh_event_end', true );
            $location = (string) get_post_meta( $id, '_fresh_event_location', true );
            $categories = self::category_data( $id );
            $first_category = reset( $categories ) ?: '';
            $cat_slugs = array_keys( $categories );
            $mode = Fresh_Event_Community::mode( $id );
            $state = Fresh_Event_Community::state( $id );
            $multiday = $start && $end && substr( $end, 0, 10 ) > substr( $start, 0, 10 );
            $date_label = self::readable_start( $start );
            $participation = $state === 'cancelled' ? 'Zrušeno'
                : ( $state === 'interest' ? 'Zjišťujeme zájem'
                : ( $mode === 'paid' ? 'Placená akce'
                : ( $mode === 'public' ? 'Veřejná akce · bez přihlášení' : 'Bezplatná · s přihlášením' ) ) );
            ?>
            <article class="fresh-event-card" data-type="<?php echo esc_attr( (string) get_post_meta( $id, '_fresh_event_type', true ) ); ?>"
                data-cat="<?php echo esc_attr( implode( ' ', $cat_slugs ) ); ?>"
                data-cat-options="<?php echo esc_attr( wp_json_encode( $categories ) ); ?>"
                data-start="<?php echo esc_attr( substr( $start, 0, 10 ) ); ?>"
                data-end="<?php echo esc_attr( $end ? substr( $end, 0, 10 ) : substr( $start, 0, 10 ) ); ?>">
                <a class="fresh-event-card-image" href="<?php the_permalink(); ?>">
                    <?php echo get_the_post_thumbnail( $id, 'medium_large' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span class="fe-event-image-date"><?php echo esc_html( $date_label ); ?></span>
                    <?php if ( $multiday ) : ?><span class="fe-event-multiday">Vícedenní</span><?php endif; ?>
                </a>
                <div class="fresh-event-card-body">
                    <div class="fe-event-card-labels">
                        <?php if ( $first_category ) : ?><span class="fe-event-category"><?php echo esc_html( $first_category ); ?></span><?php endif; ?>
                        <span class="fe-event-state"><?php echo esc_html( $participation ); ?></span>
                    </div>
                    <h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
                    <?php if ( $location ) : ?><p class="fe-event-location"><span aria-hidden="true">⌖</span> <?php echo esc_html( $location ); ?></p><?php endif; ?>
                    <?php echo Fresh_Event_Organizers::community_html( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <div class="fresh-event-card-foot">
                        <strong><?php echo $mode === 'paid' ? wp_kses_post( $product->get_price_html() ) : esc_html__( 'Zdarma', 'fresh-event' ); ?></strong>
                        <a class="button" href="<?php the_permalink(); ?>">Detail akce</a>
                    </div>
                </div>
            </article>
            <?php
        }
        echo '</div>';
        wp_reset_postdata();
        return (string) ob_get_clean();
    }

}
