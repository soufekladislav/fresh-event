<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Email_Submitted extends WC_Email {
	private ?WP_User $organizer = null;

	public function __construct() {
		$this->id          = 'fresh_event_submitted';
		$this->title       = __( 'Fresh Event – event ke schválení', 'fresh-event' );
		$this->description = __( 'Upozornění administrátorovi po vložení nebo úpravě eventu organizátorem.', 'fresh-event' );
		$this->placeholders = array( '{event_title}' => '', '{organizer}' => '' );
		parent::__construct();
		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	public function get_default_subject(): string {
		return __( 'Event čeká na schválení: {event_title}', 'fresh-event' );
	}

	public function get_default_heading(): string {
		return __( 'Nový nebo upravený event čeká na kontrolu', 'fresh-event' );
	}

	public function trigger( int $event_id, int $user_id ): void {
		$this->setup_locale();
		$this->object = get_post( $event_id );
		$this->organizer = get_userdata( $user_id ) ?: null;
		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
		$this->placeholders['{event_title}'] = get_the_title( $event_id );
		$this->placeholders['{organizer}'] = $this->organizer ? $this->organizer->display_name : '';
		if ( $this->object && $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}

	public function get_content_html(): string {
		$event_id = $this->object instanceof WP_Post ? $this->object->ID : 0;
		$body  = '<p>' . esc_html( $this->get_heading() ) . '</p>';
		$body .= '<p><strong>' . esc_html( get_the_title( $event_id ) ) . '</strong><br>';
		$body .= esc_html__( 'Organizátor:', 'fresh-event' ) . ' ' . esc_html( $this->organizer ? $this->organizer->display_name : '—' ) . '</p>';
		$body .= '<p><a href="' . esc_url( get_edit_post_link( $event_id ) ) . '">' . esc_html__( 'Otevřít event v administraci', 'fresh-event' ) . '</a></p>';
		return $body;
	}

	public function get_content_plain(): string {
		$event_id = $this->object instanceof WP_Post ? $this->object->ID : 0;
		return $this->get_heading() . "\n\n" . get_the_title( $event_id ) . "\n" . __( 'Organizátor:', 'fresh-event' ) . ' ' . ( $this->organizer ? $this->organizer->display_name : '—' ) . "\n" . get_edit_post_link( $event_id );
	}

	public function init_form_fields(): void {
		parent::init_form_fields();
		$this->form_fields['recipient'] = array(
			'title'       => __( 'Příjemci', 'woocommerce' ),
			'type'        => 'text',
			'description' => __( 'E-mailové adresy oddělte čárkou.', 'fresh-event' ),
			'placeholder' => get_option( 'admin_email' ),
			'default'     => get_option( 'admin_email' ),
			'desc_tip'    => true,
		);
	}
}
