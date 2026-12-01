<?php
/** Archive timing classifier regression test. Run with php tests/test-legacy-event-archive.php. */
define( 'ABSPATH', __DIR__ . '/fake-wp/' );
require __DIR__ . '/../includes/class-fresh-event-admin-overview.php';

$now = '2026-12-01 12:00:00';
$cases = array(
    array( '', false, 'archive' ),
    array( '', true, 'undated' ),
    array( 'invalid-date', false, 'archive' ),
    array( '2023-06-07 14:05:00', false, 'past' ),
    array( '2025-06-27 08:42:00', false, 'past' ),
    array( '2026-12-01 12:00:00', true, 'upcoming' ),
    array( '2026-12-02 09:00:00', true, 'upcoming' ),
    array( '2026-11-30 09:00:00', true, 'past' ),
);
foreach ( $cases as $case ) {
    list( $date, $is_fresh, $expected ) = $case;
    $actual = Fresh_Event_Admin_Overview::timing_bucket( $date, $is_fresh, $now );
    if ( $actual !== $expected ) {
        throw new RuntimeException( "Expected {$expected}; got {$actual} for {$date}" );
    }
}
echo "Legacy event archive classifier: " . count( $cases ) . " checks passed\n";
