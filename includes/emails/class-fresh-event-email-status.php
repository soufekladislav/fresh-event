<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Email_Status extends WC_Email {
	private string $event_status = '';

	public function __construct() {
		$this->id             = 'fresh_event_status';
		$this->customer_email = true;
		$this->title          = __( 'Fresh Event – stav eventu', 'fresh-event' );
		$this->description    = __( 'E-mail organizátorovi při schválení nebo vrácení eventu k úpravě.', 'fresh-event' );
		$this->placeholders   = array( '{event_title}' => '', '{event_status}' => '' );
		parent::__construct();
	}

	public function get_default_subject(): string {
		return __( '{event_title}: {event_status}', 'fresh-event' );
	}

	public function get_default_heading(): string {
		return __( 'Stav vašeho eventu se změnil', 'fresh-event' );
	}

	public function get_default_additional_content(): string {
		return __( 'Event můžete spravovat po přihlášení v sekci Moje eventy.', 'fresh-event' );
	}

	public function trigger( int $event_id, string $status ): void {
		$this->setup_locale();
		$this->object = get_post( $event_id );
		$user = get_userdata( (int) get_post_field( 'post_author', $event_id ) );
		$this->recipient = $user ? $user->user_email : '';
		$this->event_status = $status;
		$this->placeholders['{event_title}'] = get_the_title( $event_id );
		$this->placeholders['{event_status}'] = $status;
		if ( $this->object && $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}

	public function get_content_html(): string {
		$event_id = $this->object instanceof WP_Post ? $this->object->ID : 0;
		$body  = '<p>' . esc_html( $this->get_heading() ) . '</p><h2>' . esc_html( get_the_title( $event_id ) ) . '</h2>';
		$body .= '<p><strong>' . esc_html__( 'Aktuální stav:', 'fresh-event' ) . '</strong> ' . esc_html( $this->event_status ) . '</p>';
		if ( 'publish' === get_post_status( $event_id ) ) {
			$body .= '<p><a href="' . esc_url( get_permalink( $event_id ) ) . '">' . esc_html__( 'Zobrazit zveřejněný event', 'fresh-event' ) . '</a></p>';
		}
		$body .= '<p>' . wp_kses_post( wpautop( $this->get_additional_content() ) ) . '</p>';
		return $body;
	}

	public function get_content_plain(): string {
		$event_id = $this->object instanceof WP_Post ? $this->object->ID : 0;
		return $this->get_heading() . "\n\n" . get_the_title( $event_id ) . "\n" . __( 'Aktuální stav:', 'fresh-event' ) . ' ' . $this->event_status . "\n\n" . wp_strip_all_tags( $this->get_additional_content() );
	}
}

