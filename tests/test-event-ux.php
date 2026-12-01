<?php
/** v0.3.4 – privacy and category isolation tests, without a WordPress database. */
define( 'ABSPATH', __DIR__ . '/fake-wp/' );
$GLOBALS['fake_public'] = true;
$GLOBALS['fake_member'] = true;
$GLOBALS['fake_owner'] = 77;
class ARC_Access {
    public static function member( int $uid ): bool { return $uid === 77 && $GLOBALS['fake_member']; }
}
class ARC_Profile {
    public static function visibility( int $uid ): string { return $GLOBALS['fake_public'] ? 'public' : 'private'; }
    public static function public_card( int $uid, int $viewer = 0 ): ?array {
        if ( $viewer !== 0 ) { throw new RuntimeException( 'Cannot render user-specific profile on cached public event listing' ); }
        return $GLOBALS['fake_public'] ? array(
            'alias' => 'Organizátor', 'url' => '/profil/?ar_member=77', 'avatar' => '/public-image.webp',
        ) : null;
    }
}
class ARC_Data {}
class Fresh_Event_Helpers {
    public static function root_category_id(): int { return 890; }
}
function absint( $v ) { return abs( (int) $v ); }
function get_post_meta( $id, $key, $single = true ) {
    return $key === '_fresh_event_organizer_id' ? $GLOBALS['fake_owner'] : 0;
}
function get_post_type( $id ) { return ''; }
function get_post_field( $key, $id ) { return $GLOBALS['fake_owner']; }
function get_the_terms( $id, $tax ) {
    return array(
        (object) array( 'term_id' => 890, 'slug' => 'eventy', 'name' => 'Eventy' ),
        (object) array( 'term_id' => 901, 'slug' => 'pochody', 'name' => 'Pochody' ),
        (object) array( 'term_id' => 999, 'slug' => 'obleceni', 'name' => 'Oblečení' ),
    );
}
function is_wp_error( $x ) { return false; }
function get_ancestors( $term_id, $taxonomy, $type ) {
    return $term_id === 901 ? array( 890 ) : array();
}
require __DIR__ . '/../includes/class-fresh-event-organizers.php';
require __DIR__ . '/../includes/class-fresh-event-product.php';

$categories = Fresh_Event_Product::category_data( 55 );
if ( $categories !== array( 'pochody' => 'Pochody' ) ) {
    throw new RuntimeException( 'Filter must exclude root and shop categories: ' . json_encode( $categories ) );
}
$card = Fresh_Event_Organizers::community_card( 55 );
if ( ! $card || $card['avatar'] !== '/public-image.webp' ) {
    throw new RuntimeException( 'Public member organizer not resolved' );
}
$GLOBALS['fake_public'] = false;
if ( Fresh_Event_Organizers::community_card( 55 ) !== null ) {
    throw new RuntimeException( 'Private organizer profile leaked' );
}
$GLOBALS['fake_public'] = true;
$GLOBALS['fake_member'] = false;
if ( Fresh_Event_Organizers::community_card( 55 ) !== null ) {
    throw new RuntimeException( 'Non-member organizer profile leaked' );
}
echo "Event category isolation and organizer privacy: OK\n";
