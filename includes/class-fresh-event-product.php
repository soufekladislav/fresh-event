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
				<?php if ( $start ) : ?><div><dt><?php esc_html_e( 'Začátek', 'fresh-event' ); ?></dt><dd><?php echo esc_html( Fresh_Event_Helpers::format_datetime( $start ) ); ?></dd></div><?php endif; ?>
				<?php if ( $end ) : ?><div><dt><?php esc_html_e( 'Konec', 'fresh-event' ); ?></dt><dd><?php echo esc_html( Fresh_Event_Helpers::format_datetime( $end ) ); ?></dd></div><?php endif; ?>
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

	public static function events_shortcode( array $atts ): string {
		$atts = shortcode_atts( array( 'limit' => 12, 'category' => '' ), $atts, 'fresh_events' );

		$query_args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, min( 100, absint( $atts['limit'] ) ) ),
			'meta_query'     => array(
				'relation'     => 'AND',
				array( 'key' => '_fresh_event_enabled', 'value' => 'yes' ),
				'start_clause' => array( 'key' => '_fresh_event_start', 'value' => current_datetime()->format( 'Y-m-d H:i:s' ), 'compare' => '>=', 'type' => 'DATETIME' ),
			),
			'orderby'        => array( 'start_clause' => 'ASC' ),
		);

		$category = trim( (string) $atts['category'] );
		if ( '' !== $category ) {
			$slugs = array_filter( array_map( 'sanitize_title', array_map( 'trim', explode( ',', $category ) ) ) );
			if ( $slugs ) {
				$query_args['tax_query'] = array(
					array(
						'taxonomy' => 'product_cat',
						'field'    => 'slug',
						'terms'    => array_values( $slugs ),
					),
				);
			}
		}

        $query = new WP_Query( $query_args );
		ob_start();
		echo '<div class="fresh-events-grid">';
		if ( ! $query->have_posts() ) {
			echo '<p>' . esc_html__( 'Momentálně nejsou vypsané žádné budoucí eventy.', 'fresh-event' ) . '</p>';
		}
		while ( $query->have_posts() ) {
			$query->the_post();
			$product = wc_get_product( get_the_ID() );
			if ( ! $product ) {
				continue;
			}
			$start      = (string) get_post_meta( get_the_ID(), '_fresh_event_start', true );
			$location   = (string) get_post_meta( get_the_ID(), '_fresh_event_location', true );
			$profile_id = Fresh_Event_Organizers::get_event_profile_id( get_the_ID() );
			$cat_terms  = get_the_terms( get_the_ID(), 'product_cat' );
			$cat_slugs  = ( $cat_terms && ! is_wp_error( $cat_terms ) ) ? wp_list_pluck( $cat_terms, 'slug' ) : array();
			?>
			<article class="fresh-event-card" data-type="<?php echo esc_attr( (string) get_post_meta( get_the_ID(), '_fresh_event_type', true ) ); ?>" data-cat="<?php echo esc_attr( implode( ' ', $cat_slugs ) ); ?>"><a class="fresh-event-card-image" href="<?php the_permalink(); ?>"><?php echo get_the_post_thumbnail( get_the_ID(), 'medium_large' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a><div class="fresh-event-card-body"><span class="fresh-event-card-date"><?php echo esc_html( Fresh_Event_Helpers::format_datetime( $start ) ); ?></span><h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3><?php if ( $location ) : ?><p><?php echo esc_html( $location ); ?></p><?php endif; ?><?php if ( $profile_id ) : ?><small><?php echo esc_html( sprintf( __( 'Pořádá: %s', 'fresh-event' ), get_the_title( $profile_id ) ) ); ?></small><?php endif; ?>
            <?php $mode = Fresh_Event_Community::mode( get_the_ID() ); $state = Fresh_Event_Community::state( get_the_ID() ); ?>
            <p class="fe-event-state"><?php echo esc_html( $state === 'interest' ? 'Zjišťujeme zájem' : ( $state === 'cancelled' ? 'Zrušeno' : ( $mode === 'public' ? 'Veřejná akce · bez přihlášení' : ( $mode === 'paid' ? 'Placená akce' : 'Bezplatná · s přihlášením' ) ) ) ); ?></p>
            <div class="fresh-event-card-foot"><strong><?php echo $mode === 'paid' ? wp_kses_post( $product->get_price_html() ) : 'Zdarma'; ?></strong><a class="button" href="<?php the_permalink(); ?>"><?php echo esc_html( $state === 'cancelled' ? 'Detail zrušení' : ( $state === 'interest' ? 'Mám zájem' : ( $mode === 'public' ? 'Pojď s námi' : 'Přihlásit se' ) ) ); ?></a></div></div></article>
			<?php
		}
		echo '</div>';
		wp_reset_postdata();
		return (string) ob_get_clean();
	}
}
