<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Emails {
	public static function init(): void {
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register_email_classes' ) );
		add_action( 'fresh_event_tickets_issued', array( __CLASS__, 'send_ticket_email' ), 10, 2 );
		add_action( 'fresh_event_submitted', array( __CLASS__, 'send_submission_email' ), 10, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'send_status_email' ), 20, 3 );
	}

	public static function register_email_classes( array $emails ): array {
		require_once FRESH_EVENT_PATH . 'includes/emails/class-fresh-event-email-tickets.php';
		require_once FRESH_EVENT_PATH . 'includes/emails/class-fresh-event-email-submitted.php';
		require_once FRESH_EVENT_PATH . 'includes/emails/class-fresh-event-email-status.php';
		$emails['Fresh_Event_Email_Tickets']   = new Fresh_Event_Email_Tickets();
		$emails['Fresh_Event_Email_Submitted'] = new Fresh_Event_Email_Submitted();
		$emails['Fresh_Event_Email_Status']    = new Fresh_Event_Email_Status();
		return $emails;
	}

	private static function email_by_id( string $id ): ?WC_Email {
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $email instanceof WC_Email && $email->id === $id ) {
				return $email;
			}
		}
		return null;
	}

	public static function send_ticket_email( int $order_id, array $ticket_ids ): void {
		$email = self::email_by_id( 'fresh_event_tickets' );
		if ( $email instanceof Fresh_Event_Email_Tickets ) {
			$email->trigger( $order_id, $ticket_ids );
		}
	}

	public static function send_submission_email( int $event_id, int $user_id ): void {
		$email = self::email_by_id( 'fresh_event_submitted' );
		if ( $email instanceof Fresh_Event_Email_Submitted ) {
			$email->trigger( $event_id, $user_id );
		}
	}

	public static function send_status_email( string $new_status, string $old_status, WP_Post $post ): void {
		if ( 'product' !== $post->post_type || $new_status === $old_status || ! Fresh_Event_Helpers::is_event( $post->ID ) ) {
			return;
		}
		$status_label = '';
		if ( 'publish' === $new_status ) {
			$status_label = __( 'Schváleno a zveřejněno', 'fresh-event' );
		} elseif ( 'pending' === $old_status && 'draft' === $new_status ) {
			$status_label = __( 'Vráceno k úpravě', 'fresh-event' );
		}
		if ( ! $status_label ) {
			return;
		}
		$email = self::email_by_id( 'fresh_event_status' );
		if ( $email instanceof Fresh_Event_Email_Status ) {
			$email->trigger( $post->ID, $status_label );
		}
	}
}

