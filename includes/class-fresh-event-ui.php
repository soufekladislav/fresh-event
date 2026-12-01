<?php
/**
 * Fresh Event display layer for Elementor/WooCommerce event pages.
 *
 * Keep registration logic in WooCommerce, attendee data in Fresh Event and
 * community identity in Fresh Community. No duplicated frontend forms.
 */
defined( 'ABSPATH' ) || exit;

final class Fresh_Event_UI {
    public static function init(): void {
        add_shortcode( 'fresh_event_browser', array( __CLASS__, 'browser_shortcode' ) );
        add_shortcode( 'fresh_event_capacity', array( __CLASS__, 'capacity_shortcode' ) );
        add_shortcode( 'fresh_event_organizer', array( __CLASS__, 'organizer_shortcode' ) );
        add_shortcode( 'fresh_event_facts', array( __CLASS__, 'facts_shortcode' ) );
        add_shortcode( 'fresh_event_registration', array( __CLASS__, 'registration_shortcode' ) );
        add_shortcode( 'fresh_event_gallery', array( __CLASS__, 'gallery_shortcode' ) );
    }

    private static function param( string $name ): string {
        if ( ! isset( $_GET[ $name ] ) || is_array( $_GET[ $name ] ) ) {
            return '';
        }
        return sanitize_text_field( wp_unslash( $_GET[ $name ] ) );
    }

    private static function valid_day( string $value ): string {
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
            return '';
        }
        $date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
        return $date instanceof DateTimeImmutable && $date->format( 'Y-m-d' ) === $value ? $value : '';
    }

    /**
     * The filter UI and event result markup are owned by ONE shortcode.
     * Categories are server-generated from the configured Eventy taxonomy tree,
     * never populated from fragile Elementor HTML-widget JavaScript.
     * GET submit remains functional without JavaScript; JS instant-filters current page.
     */
    public static function browser_shortcode( array $atts ): string {
        wp_enqueue_script( 'fresh-event-browser', FRESH_EVENT_URL . 'assets/js/event-browser.js', array(), FRESH_EVENT_VERSION, true );
        $atts = shortcode_atts( array( 'limit' => 100 ), $atts, 'fresh_event_browser' );
        $limit = max( 1, min( 100, absint( $atts['limit'] ) ) );
        $search = self::param( 'fe_search' );
        $category = sanitize_title( self::param( 'fe_category' ) );
        $day = self::valid_day( self::param( 'fe_day' ) );
        $root = Fresh_Event_Helpers::root_category_id();
        $terms = $root ? get_terms( array(
            'taxonomy'   => 'product_cat',
            'child_of'   => $root,
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'ASC',
        ) ) : array();
        if ( is_wp_error( $terms ) || ! is_array( $terms ) ) { $terms = array(); }
        $allowed = wp_list_pluck( $terms, 'slug' );
        if ( $category && ! in_array( $category, $allowed, true ) ) { $category = ''; }

        $id = wp_unique_id( 'fe-browser-' );
        ob_start();
        ?>
        <section class="fe-browser" data-fe-browser aria-label="Přehled nadcházejících událostí">
            <form class="fe-browser-toolbar" method="get" role="search">
                <div class="fe-browser-search">
                    <label for="<?php echo esc_attr( $id . '-search' ); ?>">Hledat událost</label>
                    <input type="search" id="<?php echo esc_attr( $id . '-search' ); ?>" name="fe_search" value="<?php echo esc_attr( $search ); ?>" placeholder="Název, místo nebo organizátor…" autocomplete="off">
                </div>
                <div class="fe-browser-category">
                    <label for="<?php echo esc_attr( $id . '-category' ); ?>">Kategorie</label>
                    <select id="<?php echo esc_attr( $id . '-category' ); ?>" name="fe_category">
                        <option value="">Všechny kategorie</option>
                        <?php foreach ( $terms as $term ) : ?>
                            <option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $category, $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="fe-browser-date">
                    <label for="<?php echo esc_attr( $id . '-date' ); ?>">Datum konání</label>
                    <input type="date" id="<?php echo esc_attr( $id . '-date' ); ?>" name="fe_day" value="<?php echo esc_attr( $day ); ?>">
                </div>
                <div class="fe-browser-actions">
                    <button class="fe-browser-submit" type="submit">Filtrovat</button>
                    <button class="fe-browser-reset" type="button" hidden>Vymazat</button>
                </div>
            </form>
            <div class="fe-browser-heading">
                <span class="fe-browser-count" role="status" aria-live="polite">Události podle termínu</span>
                <small>Řazeno podle skutečného termínu</small>
            </div>
            <?php
            // Server-side filters work also if browser script is disabled.
            echo Fresh_Event_Product::events_shortcode( array(
                'limit' => $limit,
                'category' => $category,
                'q' => $search,
                'day' => $day,
            ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            ?>
            <div class="fe-browser-empty" hidden role="status">
                <strong>Pro tento výběr zatím žádná akce není.</strong>
                <p>Vyber jiný termín nebo pozvi ostatní na vlastní akci.</p>
                <a href="<?php echo esc_url( home_url( '/pridat-udalost/' ) ); ?>">+ Přidat event</a>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }

    private static function product_id(): int {
        $id = get_queried_object_id();
        return $id > 0 && get_post_type( $id ) === 'product' && Fresh_Event_Helpers::is_event( $id ) ? $id : 0;
    }

    /**
     * Confirmed registrations, not WooCommerce stock and not unverified interest.
     * Cancelled/refunded rows have status=cancelled and are excluded.
     */
    public static function registered_count( int $event_id ): int {
        if ( ! $event_id ) { return 0; }
        global $wpdb;
        $table = $wpdb->prefix . 'fresh_event_attendees';
        return max( 0, (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE event_id=%d AND status='paid'",
            $event_id
        ) ) );
    }

    public static function capacity_shortcode(): string {
        $id = self::product_id();
        if ( ! $id ) { return ''; }
        $state = Fresh_Event_Community::state( $id );
        $mode = Fresh_Event_Community::mode( $id );
        if ( $state === 'cancelled' ) {
            return '<p class="fe-capacity fe-capacity--closed">Akce byla zrušena.</p>';
        }
        if ( $state === 'interest' ) {
            $count = Fresh_Event_Community::count_interested( $id );
            return '<p class="fe-capacity">Zájem o akci: <strong>' . esc_html( number_format_i18n( $count ) ) . '</strong></p>';
        }
        if ( $mode === 'public' ) {
            return '<p class="fe-capacity">Veřejná akce · bez registrace</p>';
        }
        $count = self::registered_count( $id );
        $limit = max( 0, (int) get_post_meta( $id, '_fresh_event_capacity', true ) );
        $label = $limit > 0
            ? sprintf( 'Potvrzené registrace: %s z %s účastníků', number_format_i18n( $count ), number_format_i18n( $limit ) )
            : sprintf( 'Potvrzené registrace: %s účastníků · bez limitu', number_format_i18n( $count ) );
        return '<p class="fe-capacity">' . esc_html( $label ) . '</p>';
    }

    public static function organizer_shortcode(): string {
        $id = self::product_id();
        if ( ! $id ) { return ''; }
        $profile = Fresh_Event_Organizers::community_html( $id, false );
        if ( ! $profile ) { return ''; }
        return '<section class="fe-detail-organizer"><h3>Organizátor</h3>' . $profile . '</section>';
    }

    public static function facts_shortcode(): string {
        $id = self::product_id();
        if ( ! $id ) { return ''; }
        $start = (string) get_post_meta( $id, '_fresh_event_start', true );
        $end = (string) get_post_meta( $id, '_fresh_event_end', true );
        $place = (string) get_post_meta( $id, '_fresh_event_location', true );
        $map_url = (string) get_post_meta( $id, '_fresh_event_map_url', true );
        $invalid_end = $start && $end && strcmp( $end, $start ) < 0;
        ob_start();
        ?>
        <dl class="fe-detail-facts">
            <?php if ( $start ) : ?><div><dt>Začátek</dt><dd><?php echo esc_html( Fresh_Event_Product::readable_start( $start ) ); ?></dd></div><?php endif; ?>
            <?php if ( $end && ! $invalid_end ) : ?><div><dt>Konec</dt><dd><?php echo esc_html( Fresh_Event_Product::readable_start( $end ) ); ?></dd></div><?php endif; ?>
            <?php if ( $place ) : ?><div><dt>Místo</dt><dd>
                <?php if ( $map_url ) : ?><a href="<?php echo esc_url( $map_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $place ); ?></a><?php else : echo esc_html( $place ); endif; ?>
            </dd></div><?php endif; ?>
        </dl>
        <?php
        if ( $invalid_end && current_user_can( 'manage_woocommerce' ) ) {
            echo '<p class="fe-detail-date-warning">Upozornění pro správce: konec události je před začátkem. Opravte termín v administraci Fresh Event.</p>';
        }
        return (string) ob_get_clean();
    }

    /** Existing WooCommerce media only: featured photograph followed by all gallery images. */
    public static function gallery_shortcode(): string {
        $id = self::product_id();
        if ( ! $id ) { return ''; }
        $product = wc_get_product( $id );
        if ( ! $product ) { return ''; }
        $images = array_unique( array_filter( array_merge(
            array( get_post_thumbnail_id( $id ) ),
            $product->get_gallery_image_ids()
        ) ) );
        if ( ! $images ) { return ''; }
        ob_start();
        ?>
        <div class="fe-detail-gallery" aria-label="Fotogalerie události">
            <?php foreach ( $images as $image_id ) :
                $full_url = wp_get_attachment_image_url( $image_id, 'full' );
                if ( ! $full_url ) { continue; }
                ?>
                <a class="fe-detail-gallery-item" href="<?php echo esc_url( $full_url ); ?>" target="_blank" rel="noopener noreferrer" data-elementor-open-lightbox="yes" data-elementor-lightbox-slideshow="<?php echo esc_attr( 'fresh-event-' . $id ); ?>">
                    <?php echo wp_get_attachment_image( $image_id, 'medium_large', false, array( 'loading' => 'lazy', 'decoding' => 'async' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Native WooCommerce add-to-cart triggers Fresh_Event_Product::attendee_fields
     * and Fresh_Event_Checkout::validate_add_to_cart. No custom hidden POST bridge.
     */
    public static function registration_shortcode(): string {
        $id = self::product_id();
        if ( ! $id ) { return ''; }
        $mode = Fresh_Event_Community::mode( $id );
        $state = Fresh_Event_Community::state( $id );
        global $product;
        $previous = $product;
        $product = wc_get_product( $id );
        ob_start();
        echo '<div class="fe-registration">';
        if ( $state === 'cancelled' ) {
            echo '<p class="fe-event-closed">Událost byla zrušena. Registrace nejsou dostupné.</p>';
        } elseif ( $mode === 'public' || $state === 'interest' ) {
            Fresh_Event_Community::render_on_product();
        } elseif ( ! Fresh_Event_Product::registration_open( $id ) ) {
            echo '<p class="fe-event-closed">Registrace na tuto událost už byla ukončena.</p>';
        } elseif ( function_exists( 'woocommerce_template_single_add_to_cart' ) ) {
            woocommerce_template_single_add_to_cart();
        }
        echo '</div>';
        $product = $previous;
        return (string) ob_get_clean();
    }
}
