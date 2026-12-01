<?php
/** Isolated regression tests for shortcode filters, confirmed attendee counts and native cart form. */
define( 'ABSPATH', __DIR__ . '/fake-wp/' );
define( 'FRESH_EVENT_URL', '/wp-content/plugins/fresh-event/' );
define( 'FRESH_EVENT_VERSION', '0.3.5' );
class Fresh_Event_Helpers {
    public static function root_category_id(): int { return 44; }
    public static function is_event( int $id ): bool { return $id === 55; }
}
class Fresh_Event_Product {
    public static function events_shortcode( array $args ): string {
        if ( $args['limit'] !== 100 ) { throw new RuntimeException( 'Wrong filter limit' ); }
        return '<div class="fresh-events-grid" data-fe-event-list></div>';
    }
    public static function readable_start( string $date ): string { return $date; }
    public static function registration_open( int $id ): bool { return true; }
}
class Fresh_Event_Community {
    public static $mode = 'paid';
    public static function mode( int $id ): string { return self::$mode; }
    public static function state( int $id ): string { return 'confirmed'; }
}
class Fresh_Event_Organizers {
    public static function community_html( int $id, bool $compact = true ): string {
        return '<a class="fe-community-organizer" href="/profil">Profil</a>';
    }
}
class FakeDb {
    public $prefix = 'wp_';
    public $sql = '';
    public function prepare( string $sql, ...$args ): string {
        $this->sql = $sql;
        return str_replace( '%d', (string) $args[0], $sql );
    }
    public function get_var( string $sql ): int { return 3; }
}
$GLOBALS['wpdb'] = new FakeDb();
$GLOBALS['fake_scripts'] = array();
$GLOBALS['product'] = 'previous';
function add_shortcode( $name, $callable ) { $GLOBALS['fake_shortcodes'][$name] = $callable; }
function wp_enqueue_script( $handle, $src, $deps = array(), $ver = null, $footer = true ) {
    $GLOBALS['fake_scripts'][$handle] = $src;
}
function shortcode_atts( $defaults, $args, $name ) { return array_merge( $defaults, $args ); }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function sanitize_title( $v ) { return (string) $v; }
function wp_unslash( $v ) { return $v; }
function wp_unique_id( $prefix = '' ) { return $prefix . '1'; }
function get_terms( $args ) {
    return array(
        (object) array( 'slug'=>'chuze', 'name'=>'Chůze' ),
        (object) array( 'slug'=>'vylety', 'name'=>'Výlety' ),
    );
}
function is_wp_error( $v ) { return false; }
function wp_list_pluck( $array, $key ) { return array_map( fn($item)=>$item->$key, $array ); }
function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_url( $v ) { return (string) $v; }
function home_url( $v ) { return $v; }
function selected( $selected, $current, $echo = true ) {
    $out = $selected === $current ? 'selected="selected"' : '';
    if ( $echo ) echo $out;
    return $out;
}
function get_queried_object_id() { return 55; }
function get_post_type( $id ) { return 'product'; }
function get_post_meta( $id, $key, $single = true ) { return $key === '_fresh_event_capacity' ? 8 : ''; }
function number_format_i18n( $v ) { return (string) $v; }
function get_privacy_policy_url() { return ''; }
function wc_get_product( $id ) { return (object) array( 'id' => $id ); }
function woocommerce_template_single_add_to_cart() { echo '<form class="cart" method="post"><input name="fresh_event_attendees[0][email]"></form>'; }
function current_user_can( $cap ) { return true; }
require __DIR__ . '/../includes/class-fresh-event-ui.php';

Fresh_Event_UI::init();
foreach ( array( 'fresh_event_browser', 'fresh_event_capacity', 'fresh_event_organizer',
    'fresh_event_facts', 'fresh_event_registration', 'fresh_event_gallery' ) as $shortcode ) {
    if ( empty( $GLOBALS['fake_shortcodes'][$shortcode] ) ) throw new RuntimeException( 'Missing shortcode: ' . $shortcode );
}
$html = Fresh_Event_UI::browser_shortcode( array( 'limit' => 100 ) );
foreach ( array( 'value="chuze"', 'Chůze', 'name="fe_day"', 'name="fe_search"',
    'name="fe_category"', 'Filtrovat', 'Vymazat', 'fresh-events-grid' ) as $needle ) {
    if ( strpos( $html, $needle ) === false ) throw new RuntimeException( 'Filter UI missing: ' . $needle );
}
if ( empty( $GLOBALS['fake_scripts']['fresh-event-browser'] ) ) {
    throw new RuntimeException( 'Event browser script was not enqueued' );
}
$capacity = Fresh_Event_UI::capacity_shortcode();
if ( strpos( $capacity, '3 z 8' ) === false ) throw new RuntimeException( 'Confirmed registrations not shown' );
if ( strpos( $GLOBALS['wpdb']->sql, "status='paid'" ) === false ) {
    throw new RuntimeException( 'Registration count includes pending or cancelled attendees' );
}
Fresh_Event_Community::$mode = 'public';
if ( strpos( Fresh_Event_UI::capacity_shortcode(), 'bez registrace' ) === false ) {
    throw new RuntimeException( 'Public events must not show a registration count' );
}
Fresh_Event_Community::$mode = 'paid';
$registration = Fresh_Event_UI::registration_shortcode();
if ( strpos( $registration, '<form class="cart"' ) === false ) {
    throw new RuntimeException( 'Native WooCommerce registration form missing' );
}
if ( $GLOBALS['product'] !== 'previous' ) {
    throw new RuntimeException( 'Original global WooCommerce product not restored' );
}
echo "Event browser, registration and attendee count: OK\n";
