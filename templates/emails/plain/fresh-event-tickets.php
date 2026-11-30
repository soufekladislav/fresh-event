<?php
defined( 'ABSPATH' ) || exit;
echo "========================================\n";
echo wp_strip_all_tags( $email_heading ) . "\n";
echo "========================================\n\n";
echo sprintf( __( 'Platba objednávky #%s byla přijata a vaše vstupenky jsou připravené.', 'fresh-event' ), $order->get_order_number() ) . "\n\n";
foreach ( $tickets as $ticket ) {
	echo get_the_title( $ticket->event_id ) . "\n";
	echo trim( $ticket->first_name . ' ' . $ticket->last_name ) . "\n";
	echo $ticket->code . "\n";
	echo Fresh_Event_Helpers::ticket_url( $ticket ) . "\n\n";
}
if ( $additional_content ) {
	echo wp_strip_all_tags( wptexturize( $additional_content ) ) . "\n";
}

