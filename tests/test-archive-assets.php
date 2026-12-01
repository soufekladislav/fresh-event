<?php
/** Regression test: Elementor WooCommerce product-category archive must receive event CSS. */
define( 'ABSPATH', __DIR__ . '/fake-wp/' );
define( 'FRESH_EVENT_URL', '/wp-content/plugins/fresh-event/' );
define( 'FRESH_EVENT_VERSION', '0.3.3' );
$enqueued_styles = array();
$enqueued_scripts = array();
$GLOBALS['fake_is_page'] = false;
function wp_enqueue_style( $handle, $src, $deps = array(), $version = null ) {
    $GLOBALS['enqueued_styles'][ $handle ] = array( $src, $version );
}
function wp_enqueue_script( $handle, $src, $deps = array(), $version = null, $footer = false ) {
    $GLOBALS['enqueued_scripts'][ $handle ] = array( $src, $version, $footer );
}
function is_product() { return false; }
function is_account_page() { return false; }
function is_page() { return $GLOBALS['fake_is_page']; }
require __DIR__ . '/../includes/class-fresh-event-product.php';

// A product-category archive is none of is_product, is_account_page or is_page.
Fresh_Event_Product::assets();
if ( empty( $enqueued_styles['fresh-event'] )
    || strpos( $enqueued_styles['fresh-event'][0], 'assets/css/frontend.css' ) === false
    || ! empty( $enqueued_scripts ) ) {
    throw new RuntimeException( 'Fresh Event archive should enqueue CSS, not checkout JavaScript.' );
}

// Existing attendee form behavior on WordPress pages must remain intact.
$GLOBALS['fake_is_page'] = true;
Fresh_Event_Product::assets();
if ( empty( $enqueued_scripts['fresh-event'] ) ) {
    throw new RuntimeException( 'Frontend JavaScript missing from regular WP pages.' );
}
$css = file_get_contents( __DIR__ . '/../assets/css/frontend.css' );
foreach ( array(
    '.fresh-events-grid .fresh-event-card',
    '.fresh-events-grid .fresh-event-card-image img',
    '.fresh-events-grid .fresh-event-card-body',
    '@media (max-width:767px)',
) as $selector ) {
    if ( strpos( $css, $selector ) === false ) {
        throw new RuntimeException( 'Missing archive card layout selector: ' . $selector );
    }
}
echo "Event archive CSS enqueue and responsive selectors: OK\n";
