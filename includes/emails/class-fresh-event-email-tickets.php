<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Email_Tickets extends WC_Email {
	public array $tickets = array();

	public function __construct() {
		$this->id             = 'fresh_event_tickets';
		$this->customer_email = true;
		$this->title          = __( 'Fresh Event – vstupenky', 'fresh-event' );
		$this->description    = __( 'Samostatný e-mail s eventovými vstupenkami odeslaný po zaplacení objednávky.', 'fresh-event' );
		$this->template_html  = 'emails/fresh-event-tickets.php';
		$this->template_plain = 'emails/plain/fresh-event-tickets.php';
		$this->template_base  = FRESH_EVENT_PATH . 'templates/';
		$this->placeholders   = array(
			'{order_number}' => '',
			'{order_date}'   => '',
		);
		parent::__construct();
	}

	public function get_default_subject(): string {
		return __( 'Vaše vstupenky k objednávce #{order_number}', 'fresh-event' );
	}

	public function get_default_heading(): string {
		return __( 'Vaše vstupenky jsou připravené', 'fresh-event' );
	}

	public function get_default_additional_content(): string {
		return __( 'Vstupenky najdete také po přihlášení v sekci Moje vstupenky.', 'fresh-event' );
	}

	public function trigger( int $order_id, array $ticket_ids ): void {
		$this->setup_locale();
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$this->object                         = $order;
			$this->recipient                      = $order->get_billing_email();
			$this->tickets                        = Fresh_Event_Tickets::get_tickets( $ticket_ids );
			$this->placeholders['{order_number}'] = $order->get_order_number();
			$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		}
		if ( $this->is_enabled() && $this->get_recipient() && $this->tickets ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}

	public function get_content_html(): string {
		return wc_get_template_html(
			$this->template_html,
			array(
				'order'              => $this->object,
				'tickets'            => $this->tickets,
				'email_heading'       => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'       => false,
				'plain_text'          => false,
				'email'               => $this,
			),
			'',
			$this->template_base
		);
	}

	public function get_content_plain(): string {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'order'              => $this->object,
				'tickets'            => $this->tickets,
				'email_heading'       => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'       => false,
				'plain_text'          => true,
				'email'               => $this,
			),
			'',
			$this->template_base
		);
	}
}
