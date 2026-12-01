<?php
/**
 * Dedicated admin overview of Fresh Event WooCommerce products.
 * No duplication of catalog content, ticket or booking records.
 */
defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Admin_Overview {
    public static function init(): void {
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 20 );
    }

    public static function register_menu(): void {
        add_menu_page(
            'Fresh Event – události', 'Fresh Event', 'manage_woocommerce',
            'fresh-event-events', array( __CLASS__, 'render' ), 'dashicons-calendar-alt', 26
        );
        add_submenu_page(
            'fresh-event-events', 'Přehled událostí', 'Přehled událostí',
            'manage_woocommerce', 'fresh-event-events', array( __CLASS__, 'render' )
        );
        add_submenu_page(
            'fresh-event-events', 'Účastníci', 'Účastníci',
            'manage_woocommerce', 'fresh-event-attendees', array( 'Fresh_Event_Admin', 'render_attendees_page' )
        );
        add_submenu_page(
            'fresh-event-events', 'Nastavení', 'Nastavení',
            'manage_woocommerce', 'fresh-event-settings', array( 'Fresh_Event_Admin', 'render_settings_page' )
        );
    }

    private static function param( string $name, string $fallback = '' ): string {
        if ( ! isset( $_GET[ $name ] ) || is_array( $_GET[ $name ] ) ) {
            return $fallback;
        }
        return sanitize_text_field( wp_unslash( $_GET[ $name ] ) );
    }

    private static function event_label( int $id ): string {
        $mode = Fresh_Event_Community::mode( $id );
        if ( $mode === 'paid' ) { return 'Placená'; }
        if ( $mode === 'public' ) { return 'Veřejná bez přihlášení'; }
        return 'Bezplatná s přihlášením';
    }

    /**
     * Classify event timing without guessing historical event dates from product publish dates.
     * Legacy products without the Fresh Event start field are archive candidates, not upcoming events.
     */
    public static function timing_bucket( string $start, bool $is_fresh, string $now ): string {
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} [0-2]\d:[0-5]\d:[0-5]\d$/', $start ) ) {
            return $is_fresh ? 'undated' : 'archive';
        }
        return strcmp( $start, $now ) >= 0 ? 'upcoming' : 'past';
    }

    private static function url( array $args = array() ): string {
        return add_query_arg( array_merge( array( 'page' => 'fresh-event-events' ), $args ), admin_url( 'admin.php' ) );
    }

    public static function render(): void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Nemáte oprávnění.', 'fresh-event' ), '', array( 'response' => 403 ) );
        }
        $search = self::param( 's' );
        $mode = self::param( 'event_mode' );
        $range = self::param( 'event_range', 'all' );
        $status = self::param( 'event_status', 'all' );
        $order = self::param( 'event_order', 'asc' ) === 'desc' ? 'DESC' : 'ASC';
        $page = max( 1, absint( self::param( 'paged', '1' ) ) );
        $today = current_datetime()->format( 'Y-m-d H:i:s' );
        $valid_modes = array( '', 'public', 'registration', 'paid' );
        $valid_ranges = array( 'all', 'upcoming', 'past', 'archive', 'inactive' );
        $valid_status = array( 'all', 'publish', 'pending', 'draft', 'interest', 'confirmed', 'cancelled' );

        if ( ! in_array( $mode, $valid_modes, true ) ) { $mode = ''; }
        if ( ! in_array( $range, $valid_ranges, true ) ) { $range = 'all'; }
        if ( ! in_array( $status, $valid_status, true ) ) { $status = 'all'; }

        // Include both Fresh Event records and legacy WooCommerce products in the configured
        // Eventy (and descendant) product categories. Do not mix in other shop products.
        $statuses = array( 'publish', 'pending', 'draft', 'private', 'future' );
        $flagged = get_posts( array(
            'post_type' => 'product', 'post_status' => $statuses, 'posts_per_page' => -1,
            'fields' => 'ids', 'suppress_filters' => false,
            'meta_key' => '_fresh_event_enabled', 'meta_value' => 'yes',
        ) );
        $root = Fresh_Event_Helpers::root_category_id();
        $categorized = $root ? get_posts( array(
            'post_type' => 'product', 'post_status' => $statuses, 'posts_per_page' => -1,
            'fields' => 'ids', 'suppress_filters' => false,
            'tax_query' => array( array(
                'taxonomy' => 'product_cat', 'field' => 'term_id',
                'terms' => array( $root ), 'include_children' => true,
            ) ),
        ) ) : array();
        $event_ids = array_values( array_unique( array_map( 'absint', array_merge( $flagged, $categorized ) ) ) );
        if ( in_array( $range, array( 'archive', 'inactive' ), true ) ) {
            $event_ids = array_values( array_filter( $event_ids, static function ( int $id ) use ( $range, $today ): bool {
                $bucket = self::timing_bucket(
                    (string) get_post_meta( $id, '_fresh_event_start', true ),
                    Fresh_Event_Helpers::is_event( $id ),
                    $today
                );
                return $bucket === 'archive' || ( $range === 'inactive' && $bucket === 'past' );
            } ) );
        }
        $meta = array( 'relation' => 'AND' );
        // Keep legacy products compatible: their mode is inferred from price.
        if ( $mode !== '' ) {
            $meta[] = array( 'key' => '_fresh_event_participation', 'value' => $mode );
        }
        if ( $range === 'upcoming' ) {
            $meta[] = array( 'key' => '_fresh_event_start', 'value' => $today, 'compare' => '>=', 'type' => 'DATETIME' );
        } elseif ( $range === 'past' ) {
            $meta[] = array( 'key' => '_fresh_event_start', 'value' => $today, 'compare' => '<', 'type' => 'DATETIME' );
        }
        if ( in_array( $range, array( 'all', 'archive', 'inactive' ), true ) ) {
            // Include archive products without a date and unfinished drafts.
            $meta[] = array(
                'relation' => 'OR',
                'start_clause' => array( 'key' => '_fresh_event_start', 'compare' => 'EXISTS' ),
                array( 'key' => '_fresh_event_start', 'compare' => 'NOT EXISTS' ),
            );
        }
        if ( in_array( $status, array( 'interest', 'confirmed', 'cancelled' ), true ) ) {
            if ( $status !== 'confirmed' ) {
                $meta[] = array( 'key' => '_fresh_event_state', 'value' => $status );
            } else {
                $meta[] = array( 'relation' => 'OR',
                    array( 'key' => '_fresh_event_state', 'value' => 'confirmed' ),
                    array( 'key' => '_fresh_event_state', 'compare' => 'NOT EXISTS' )
                );
            }
        }

        $selected_category = absint( self::param( 'event_category', '0' ) );
        $terms = $root ? get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'child_of' => $root, 'orderby' => 'name' ) ) : array();
        $allowed_categories = $root ? array_merge( array( $root ), is_array( $terms ) ? wp_list_pluck( $terms, 'term_id' ) : array() ) : array();
        if ( ! in_array( $selected_category, $allowed_categories, true ) ) { $selected_category = 0; }
        $args = array(
            'post_type' => 'product',
            'post__in' => $event_ids ?: array( 0 ),
            'post_status' => in_array( $status, array( 'publish', 'pending', 'draft' ), true )
                ? array( $status ) : array( 'publish', 'pending', 'draft', 'private', 'future' ),
            'posts_per_page' => 30, 'paged' => $page, 's' => $search,
            'meta_key' => '_fresh_event_start', 'orderby' => 'meta_value', 'order' => $order,
            'meta_query' => $meta,
        );
        if ( $selected_category ) {
            $args['tax_query'] = array( array(
                'taxonomy' => 'product_cat', 'field' => 'term_id',
                'terms' => array( $selected_category ), 'include_children' => true,
            ) );
        }
        if ( in_array( $range, array( 'all', 'archive', 'inactive' ), true ) ) {
            unset( $args['meta_key'] );
            $args['orderby'] = $range === 'archive' ? 'date' : array( 'start_clause' => $order, 'date' => 'DESC' );
        }
        $query = new WP_Query( $args );
        $new_url = admin_url( 'post-new.php?post_type=product&fresh_event_new=1' );
        $current_args = array( 's' => $search, 'event_mode' => $mode, 'event_range' => $range, 'event_status' => $status, 'event_order' => strtolower( $order ), 'event_category' => $selected_category );
        ?>
        <div class="wrap fresh-event-admin-overview">
            <style>
                .fresh-event-admin-overview .fe-admin-header{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin:12px 0 18px}
                .fresh-event-admin-overview .fe-admin-filters{display:flex;flex-wrap:wrap;align-items:center;gap:9px;margin:18px 0;padding:16px;background:#fff;border:1px solid #dcdcde;border-radius:8px}
                .fresh-event-admin-overview .fe-admin-filters input[type=search]{min-width:190px}
                .fresh-event-admin-overview .fe-admin-filters select{max-width:210px}
                .fresh-event-admin-overview .fe-admin-table{table-layout:auto;width:100%}
                .fresh-event-admin-overview .fe-admin-table th{white-space:nowrap}
                .fresh-event-admin-overview .fe-admin-table td{vertical-align:middle}
                .fresh-event-admin-overview .fe-admin-table .fe-event-title{min-width:220px;overflow-wrap:break-word}
                .fresh-event-admin-overview .fe-admin-table .fe-secondary{color:#646970;display:block;margin-top:3px;font-size:12px}
                .fresh-event-admin-overview .fe-event-pill{display:inline-block;border-radius:16px;background:#eef5e5;padding:4px 9px;color:#496909;font-size:12px;font-weight:600;white-space:nowrap}
                .fresh-event-admin-overview .fe-event-pill.fe-warning{color:#784600;background:#fff4d5}
                .fresh-event-admin-overview .fe-event-pill.fe-cancelled{color:#9d2828;background:#ffe8e8}
                .fresh-event-admin-overview .fe-actions a{display:inline-block;margin:2px 6px 2px 0}
                .fresh-event-admin-overview .fe-admin-pagination{margin:18px 0;display:flex;gap:8px;align-items:center}
                @media(max-width:900px){.fresh-event-admin-overview .fe-table-scroll{overflow-x:auto}.fresh-event-admin-overview .fe-admin-table{min-width:960px}}
            </style>
            <div class="fe-admin-header"><div>
                <h1>Fresh Event – přehled událostí</h1>
                <p>Správa akcí odděleně od katalogu WooCommerce. Každá událost zůstává standardním produktem.</p>
            </div><a class="page-title-action" href="<?php echo esc_url( $new_url ); ?>">+ Nová událost</a></div>
            <?php if ( ! $root ) : ?>
                <div class="notice notice-warning inline"><p>Není nastavena nadřazená produktová kategorie eventů. Historické produkty nemusí být v přehledu úplné.
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=fresh-event-settings' ) ); ?>">Nastavit kategorii Eventy</a>.</p></div>
            <?php endif; ?>
            <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="fe-admin-filters">
                <input type="hidden" name="page" value="fresh-event-events">
                <label for="fe-search" class="screen-reader-text">Hledat událost</label>
                <input id="fe-search" type="search" name="s" placeholder="Název události" value="<?php echo esc_attr( $search ); ?>">
                <label for="fe-range">Termín</label>
                <select id="fe-range" name="event_range">
                    <option value="all" <?php selected( $range, 'all' ); ?>>Všechny události</option>
                    <option value="upcoming" <?php selected( $range, 'upcoming' ); ?>>Nadcházející</option>
                    <option value="past" <?php selected( $range, 'past' ); ?>>Proběhlé (známé datum)</option>
                    <option value="archive" <?php selected( $range, 'archive' ); ?>>Archiv – bez termínu</option>
                    <option value="inactive" <?php selected( $range, 'inactive' ); ?>>Neaktuální – proběhlé a archiv</option>
                </select>
                <label for="fe-category">Kategorie</label>
                <select id="fe-category" name="event_category"><option value="0">Všechny kategorie</option>
                    <?php if ( $root ) : ?><option value="<?php echo esc_attr( $root ); ?>" <?php selected( $selected_category, $root ); ?>>Všechny eventy (včetně podkategorií)</option><?php endif; ?>
                    <?php if ( is_array( $terms ) ) : foreach ( $terms as $term ) : ?>
                        <option value="<?php echo esc_attr( $term->term_id ); ?>" <?php selected( $selected_category, $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
                    <?php endforeach; endif; ?>
                </select>
                <label for="fe-mode">Účast</label>
                <select id="fe-mode" name="event_mode">
                    <option value="">Všechny režimy</option>
                    <option value="public" <?php selected( $mode, 'public' ); ?>>Veřejné bez registrace</option>
                    <option value="registration" <?php selected( $mode, 'registration' ); ?>>Bezplatné s registrací</option>
                    <option value="paid" <?php selected( $mode, 'paid' ); ?>>Placené</option>
                </select>
                <label for="fe-status">Stav</label>
                <select id="fe-status" name="event_status">
                    <option value="all">Všechny stavy</option>
                    <option value="publish" <?php selected( $status, 'publish' ); ?>>Publikované</option>
                    <option value="pending" <?php selected( $status, 'pending' ); ?>>Čeká na schválení</option>
                    <option value="draft" <?php selected( $status, 'draft' ); ?>>Koncepty</option>
                    <option value="interest" <?php selected( $status, 'interest' ); ?>>Zjišťujeme zájem</option>
                    <option value="confirmed" <?php selected( $status, 'confirmed' ); ?>>Potvrzené</option>
                    <option value="cancelled" <?php selected( $status, 'cancelled' ); ?>>Zrušené</option>
                </select>
                <label for="fe-order">Řazení</label>
                <select id="fe-order" name="event_order">
                    <option value="asc" <?php selected( $order, 'ASC' ); ?>>Od nejbližšího</option>
                    <option value="desc" <?php selected( $order, 'DESC' ); ?>>Od nejvzdálenějšího</option>
                </select>
                <button class="button button-primary">Filtrovat</button>
                <a class="button" href="<?php echo esc_url( self::url() ); ?>">Vymazat filtry</a>
            </form>
            <p><strong><?php echo esc_html( number_format_i18n( $query->found_posts ) ); ?> událostí</strong> podle zvoleného filtru. U archivních produktů bez uloženého termínu neodvozujeme datum konání z data publikování.</p>
            <div class="fe-table-scroll"><table class="widefat striped fe-admin-table">
                <thead><tr><th>Událost</th><th>Termín</th><th>Místo</th><th>Organizátor</th><th>Účast</th><th>Stav</th><th>Cena</th><th>Správa</th></tr></thead><tbody>
            <?php if ( ! $query->have_posts() ) : ?>
                <tr><td colspan="8">Žádné události pro zvolené filtry.</td></tr>
            <?php else : while ( $query->have_posts() ) : $query->the_post();
                $id = get_the_ID();
                $product = wc_get_product( $id );
                $start = (string) get_post_meta( $id, '_fresh_event_start', true );
                $location = (string) get_post_meta( $id, '_fresh_event_location', true );
                $organizer = Fresh_Event_Organizers::get_event_profile_id( $id );
                $state = Fresh_Event_Community::state( $id );
                $parent = absint( get_post_meta( $id, '_fresh_event_series_parent', true ) );
                $price = $product && Fresh_Event_Community::mode( $id ) === 'paid'
                    ? wp_strip_all_tags( wc_price( (float) $product->get_price() ) ) : 'Zdarma';
                $edit = get_edit_post_link( $id, 'raw' );
                $view = get_permalink( $id );
                $attendees = add_query_arg( array( 'page'=>'fresh-event-attendees', 'event_id'=>$id ), admin_url( 'admin.php' ) );
                $bucket = self::timing_bucket( $start, Fresh_Event_Helpers::is_event( $id ), $today );
                $pill_class = $state === 'cancelled' ? 'fe-cancelled' : ( $state === 'interest' ? 'fe-warning' : '' );
                $status_label = array( 'publish' => 'Publikováno', 'pending' => 'Ke schválení', 'draft' => 'Koncept', 'private' => 'Soukromé', 'future' => 'Naplánováno' );
                $editorial_status = $status_label[ get_post_status( $id ) ] ?? get_post_status( $id );
                if ( $bucket === 'archive' ) {
                    $display_status = 'Neaktuální – archiv';
                    $pill_class = 'fe-warning';
                } elseif ( $bucket === 'past' ) {
                    $display_status = 'Proběhlá';
                } elseif ( $bucket === 'undated' ) {
                    $display_status = 'Bez termínu';
                    $pill_class = 'fe-warning';
                } else {
                    $display_status = $state === 'interest' ? 'Zjišťujeme zájem' : ( $state === 'cancelled' ? 'Zrušeno' : 'Nadcházející' );
                }
                ?>
                <tr>
                    <td class="fe-event-title"><strong><a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( get_the_title() ); ?></a></strong>
                        <?php if ( $parent ) : ?><span class="fe-secondary">Opakovaný termín – série #<?php echo esc_html( $parent ); ?></span><?php endif; ?>
                    </td>
                    <td><?php echo $bucket === 'archive' ? 'Neznámý (archiv)' : ( $bucket === 'undated' ? 'Nevyplněno' : esc_html( Fresh_Event_Helpers::format_datetime( $start ) ) ); ?></td>
                    <td><?php echo $location ? esc_html( $location ) : '—'; ?></td>
                    <td><?php echo $organizer ? esc_html( get_the_title( $organizer ) ) : esc_html( get_the_author() ); ?></td>
                    <td><?php echo esc_html( self::event_label( $id ) ); ?></td>
                    <td><span class="fe-event-pill <?php echo esc_attr( $pill_class ); ?>"><?php echo esc_html( $display_status ); ?></span><span class="fe-secondary"><?php echo esc_html( $editorial_status ); ?></span></td>
                    <td><?php echo esc_html( $price ); ?></td>
                    <td class="fe-actions">
                        <?php if ( $edit ) : ?><a href="<?php echo esc_url( $edit ); ?>">Upravit</a><?php endif; ?>
                        <?php if ( get_post_status( $id ) === 'publish' ) : ?><a href="<?php echo esc_url( $view ); ?>" target="_blank" rel="noopener">Zobrazit</a><?php endif; ?>
                        <a href="<?php echo esc_url( $attendees ); ?>">Účastníci</a>
                    </td>
                </tr>
            <?php endwhile; endif; wp_reset_postdata(); ?>
                </tbody></table></div>
            <?php if ( $query->max_num_pages > 1 ) : ?>
                <nav aria-label="Stránkování událostí" class="fe-admin-pagination">
                    <?php for ( $i = max( 1, $page - 2 ); $i <= min( (int) $query->max_num_pages, $page + 2 ); $i++ ) :
                        $url = self::url( array_merge( $current_args, array( 'paged'=>$i ) ) ); ?>
                        <a class="<?php echo $page === $i ? 'button button-primary' : 'button'; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $i ); ?></a>
                    <?php endfor; ?>
                    <span><?php echo esc_html( $page . ' / ' . (int) $query->max_num_pages ); ?></span>
                </nav>
            <?php endif; ?>
        </div>
        <?php
    }
}
