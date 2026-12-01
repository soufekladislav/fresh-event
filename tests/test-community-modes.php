<?php
// Isolated contract checks; not a substitute for WordPress/WooCommerce staging.
declare(strict_types=1);
define( 'ABSPATH', __DIR__ . '/' );
$event_meta = array(
    1 => array( '_fresh_event_participation' => 'public', '_fresh_event_state' => 'confirmed' ),
    2 => array( '_fresh_event_participation' => 'registration', '_fresh_event_state' => 'interest' ),
    3 => array( '_fresh_event_participation' => 'registration', '_fresh_event_state' => 'confirmed' ),
    4 => array( '_fresh_event_participation' => 'paid', '_fresh_event_state' => 'cancelled' ),
);
function get_post_meta( int $id, string $key, bool $single = false ) {
    global $event_meta;
    return $event_meta[$id][$key] ?? '';
}
function wc_get_product( int $id ) {
    return new class($id) {
        private $id;
        public function __construct( $id ) { $this->id = $id; }
        public function get_price(): string { return $this->id === 5 ? '0' : '199'; }
    };
}
require dirname( __DIR__ ) . '/includes/class-fresh-event-community.php';
function expect( bool $condition, string $message ): void {
    if ( ! $condition ) { throw new RuntimeException( $message ); }
}
expect( Fresh_Event_Community::mode( 1 ) === 'public', 'Public mode' );
expect( Fresh_Event_Community::mode( 2 ) === 'registration', 'Free with registration' );
expect( Fresh_Event_Community::mode( 4 ) === 'paid', 'Paid' );
expect( Fresh_Event_Community::mode( 5 ) === 'registration', 'Legacy free backcompat' );
expect( Fresh_Event_Community::mode( 6 ) === 'paid', 'Legacy paid backcompat' );
expect( Fresh_Event_Community::state( 2 ) === 'interest', 'Interest state' );
expect( Fresh_Event_Community::state( 5 ) === 'confirmed', 'Legacy state backcompat' );
expect( ! Fresh_Event_Community::is_registerable( 1 ), 'Public does not checkout' );
expect( ! Fresh_Event_Community::is_registerable( 2 ), 'Pending event does not checkout' );
expect( Fresh_Event_Community::is_registerable( 3 ), 'Registered free can checkout' );
expect( ! Fresh_Event_Community::is_registerable( 4 ), 'Cancelled event does not checkout' );
echo "PASS community mode contracts (11)\n";
