<?php
defined( 'ABSPATH' ) || exit;
do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p><?php echo esc_html( sprintf( __( 'Děkujeme. Platba objednávky #%s byla přijata a vaše vstupenky jsou připravené.', 'fresh-event' ), $order->get_order_number() ) ); ?></p>
<table cellspacing="0" cellpadding="6" style="width:100%;border:1px solid #e5e5e5" border="1">
	<thead><tr><th style="text-align:left"><?php esc_html_e( 'Event', 'fresh-event' ); ?></th><th style="text-align:left"><?php esc_html_e( 'Účastník', 'fresh-event' ); ?></th><th style="text-align:left"><?php esc_html_e( 'Kód', 'fresh-event' ); ?></th><th style="text-align:left"><?php esc_html_e( 'Vstupenka', 'fresh-event' ); ?></th></tr></thead>
	<tbody><?php foreach ( $tickets as $ticket ) : ?><tr><td><?php echo esc_html( get_the_title( $ticket->event_id ) ); ?></td><td><?php echo esc_html( trim( $ticket->first_name . ' ' . $ticket->last_name ) ); ?></td><td><code><?php echo esc_html( $ticket->code ); ?></code></td><td><a href="<?php echo esc_url( Fresh_Event_Helpers::ticket_url( $ticket ) ); ?>"><?php esc_html_e( 'Zobrazit / vytisknout', 'fresh-event' ); ?></a></td></tr><?php endforeach; ?></tbody>
</table>
<?php if ( $additional_content ) : ?><div><?php echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) ); ?></div><?php endif; ?>
<?php do_action( 'woocommerce_email_footer', $email ); ?>

