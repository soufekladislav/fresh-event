<?php
defined( 'ABSPATH' ) || exit;

/**
 * Free community events: public attendance, verified interest and explicit event decisions.
 * Paid tickets and WooCommerce registrations continue through the existing pipeline.
 */
final class Fresh_Event_Community {
    public static function init(): void {
        add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_on_product' ), 29 );
        add_action( 'admin_post_fe_interest', array( __CLASS__, 'handle_interest' ) );
        add_action( 'admin_post_nopriv_fe_interest', array( __CLASS__, 'handle_interest' ) );
        add_action( 'admin_post_fe_event_state', array( __CLASS__, 'handle_state' ) );
        add_action( 'template_redirect', array( __CLASS__, 'handle_link' ), 2 );
    }

    public static function mode( int $event_id ): string {
        $mode = (string) get_post_meta( $event_id, '_fresh_event_participation', true );
        if ( in_array( $mode, array( 'public', 'registration', 'paid' ), true ) ) {
            return $mode;
        }
        // Backward compatibility: old zero-price event products remain registered events.
        $product = wc_get_product( $event_id );
        return $product && (float) $product->get_price() > 0 ? 'paid' : 'registration';
    }

    public static function state( int $event_id ): string {
        $state = (string) get_post_meta( $event_id, '_fresh_event_state', true );
        return in_array( $state, array( 'interest', 'confirmed', 'cancelled' ), true ) ? $state : 'confirmed';
    }

    public static function is_public( int $event_id ): bool {
        return self::mode( $event_id ) === 'public';
    }

    public static function is_registerable( int $event_id ): bool {
        return ! self::is_public( $event_id ) && self::state( $event_id ) === 'confirmed';
    }

    private static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'fresh_event_interests';
    }

    public static function count_interested( int $event_id ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::table() . " WHERE event_id=%d AND purpose='interest' AND status='verified'",
            $event_id
        ) );
    }

    public static function render_on_product(): void {
        global $product;
        if ( ! $product instanceof WC_Product || ! Fresh_Event_Helpers::is_event( $product->get_id() ) ) {
            return;
        }
        $id    = $product->get_id();
        $mode  = self::mode( $id );
        $state = self::state( $id );
        if ( $mode === 'paid' || ( $mode !== 'public' && $state === 'confirmed' && ! Fresh_Event_Helpers::can_manage_event( $id ) ) ) {
            return;
        }

        echo '<section class="fe-community-participation">';
        if ( $state === 'cancelled' ) {
            echo '<h3>Akce byla zrušena</h3><p>Účast na tomto termínu již není možná.</p>';
        } elseif ( $state === 'interest' ) {
            $min = max( 1, (int) get_post_meta( $id, '_fresh_event_min_interested', true ) );
            echo '<h3>Zjišťujeme zájem</h3><p>Akce se uskuteční až po potvrzení organizátorem. Projevení zájmu ještě není rezervace místa.</p>';
            echo '<p><strong>' . esc_html( self::count_interested( $id ) ) . ' zájemců / cílový počet ' . esc_html( $min ) . '</strong></p>';
        } else {
            echo '<h3>Stačí přijít – bez registrace</h3><p>Účast je dobrovolná, bez přihlášení a bez omezení počtu účastníků.</p>';
        }

        $message = isset( $_GET['fe_notice'] ) ? sanitize_key( wp_unslash( $_GET['fe_notice'] ) ) : '';
        $messages = array(
            'sent' => 'Zkontrolujte e-mail a potvrďte svou adresu.',
            'verified' => 'E-mail byl potvrzen. Děkujeme.',
            'unsubscribed' => 'Odběr byl odhlášen.',
            'invalid' => 'Odkaz už neplatí. Zkuste se přihlásit znovu.',
            'limited' => 'Příliš mnoho pokusů. Zkuste to později.',
        );
        if ( isset( $messages[ $message ] ) ) {
            echo '<p role="status">' . esc_html( $messages[ $message ] ) . '</p>';
        }

        if ( $state !== 'cancelled' && Fresh_Event_Product::registration_open( $id ) ) {
            $interest = $state === 'interest';
            echo '<form method="post" class="fe-interest-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            echo '<input type="hidden" name="action" value="fe_interest"><input type="hidden" name="event_id" value="' . esc_attr( $id ) . '">';
            echo '<input type="hidden" name="purpose" value="' . ( $interest ? 'interest' : 'event_info' ) . '">';
            wp_nonce_field( 'fe_interest_' . $id );
            echo '<label>' . ( $interest ? 'Chci dát vědět, že mám zájem' : 'Chci upozornění na změny této akce' ) . '</label>';
            echo '<input type="email" name="email" required maxlength="190" placeholder="Váš e-mail" autocomplete="email">';
            echo '<input type="text" name="contact_me_by_fax" value="" tabindex="-1" autocomplete="off" class="fe-honeypot" aria-hidden="true">';
            echo '<label class="fe-interest-consent"><input type="checkbox" name="marketing" value="yes"> Chci také dostávat pozvánky na další akce Adrenaline Race (nepovinné).</label>';
            $policy = get_privacy_policy_url();
            if ( $policy ) {
                echo '<small>Údaje slouží k zaslání informací o akci. <a href="' . esc_url( $policy ) . '">Ochrana osobních údajů</a>.</small>';
            }
            echo '<button type="submit" class="button alt">' . ( $interest ? 'Mám zájem' : 'Odebírat informace' ) . '</button></form>';
        }

        if ( is_user_logged_in() && Fresh_Event_Helpers::can_manage_event( $id ) && $mode !== 'paid' ) {
            echo '<div class="fe-organizer-decision"><h4>Správa termínu</h4>';
            foreach ( array( 'confirmed' => 'Potvrdit konání', 'cancelled' => 'Zrušit akci' ) as $new_state => $label ) {
                if ( $new_state === $state ) { continue; }
                echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fe_event_state"><input type="hidden" name="event_id" value="' . esc_attr( $id ) . '"><input type="hidden" name="state" value="' . esc_attr( $new_state ) . '">';
                wp_nonce_field( 'fe_event_state_' . $id );
                echo '<button type="submit" class="button">' . esc_html( $label ) . '</button></form>';
            }
            echo '</div>';
        }
        echo '</section>';
    }

    public static function handle_interest(): void {
        if ( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) { wp_die( 'Neplatný požadavek.', '', 405 ); }
        $id = absint( $_POST['event_id'] ?? 0 );
        if ( ! $id || ! Fresh_Event_Helpers::is_event( $id ) || get_post_status( $id ) !== 'publish' ) { wp_die( 'Akce není dostupná.', '', 404 ); }
        check_admin_referer( 'fe_interest_' . $id );
        if ( ! empty( $_POST['contact_me_by_fax'] ) ) { self::redirect_notice( $id, 'sent' ); }
        if ( ! Fresh_Event_Product::registration_open( $id ) || self::state( $id ) === 'cancelled' ) { wp_die( 'Přihlašování je uzavřeno.', '', 400 ); }
        $purpose = isset( $_POST['purpose'] ) ? sanitize_key( wp_unslash( $_POST['purpose'] ) ) : '';
        if ( $purpose !== 'interest' && $purpose !== 'event_info' ) { wp_die( 'Neplatný účel.', '', 400 ); }
        if ( $purpose === 'interest' && self::state( $id ) !== 'interest' ) { wp_die( 'Akce již přijímá registrace.', '', 400 ); }
        if ( $purpose === 'event_info' && ! self::is_public( $id ) ) { wp_die( 'Tato akce vyžaduje registraci.', '', 400 ); }
        $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        if ( ! is_email( $email ) ) { wp_die( 'Neplatná e-mailová adresa.', '', 400 ); }

        $ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
        $key = 'fe_rate_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 25 );
        $attempts = (int) get_transient( $key );
        if ( $attempts >= 8 ) { self::redirect_notice( $id, 'limited' ); }
        set_transient( $key, $attempts + 1, HOUR_IN_SECONDS );

        global $wpdb;
        $token = wp_generate_password( 40, false, false );
        $hash = hash( 'sha256', $token );
        $now = current_time( 'mysql' );
        $purposes = array( $purpose );
        if ( isset( $_POST['marketing'] ) && $_POST['marketing'] === 'yes' ) { $purposes[] = 'future_events'; }

        $needs_verification = false;
        foreach ( $purposes as $p ) {
            $existing = $wpdb->get_row( $wpdb->prepare(
                'SELECT id,status FROM ' . self::table() . ' WHERE event_id=%d AND email=%s AND purpose=%s',
                $id, $email, $p
            ) );
            if ( $existing && $existing->status === 'verified' ) { continue; }
            $data = array( 'event_id' => $id, 'email' => $email, 'purpose' => $p, 'status' => 'pending', 'token_hash' => $hash, 'created_at' => $now );
            if ( $existing ) {
                $wpdb->update( self::table(), $data, array( 'id' => (int) $existing->id ) );
            } else {
                $wpdb->insert( self::table(), $data );
            }
            $needs_verification = true;
        }

        if ( $needs_verification ) {
            $url = add_query_arg( array( 'fe_verify' => $id, 'email' => $email, 'token' => $token ), home_url( '/' ) );
            $subject = 'Potvrzení e-mailu – ' . get_the_title( $id );
            $body = "Pro potvrzení zájmu či odběru informací klikněte na odkaz (platí 72 hodin):\n\n" . $url . "\n\nPokud jste o nic nežádali, zprávu ignorujte.";
            wp_mail( $email, $subject, $body );
        }
        self::redirect_notice( $id, $needs_verification ? 'sent' : 'verified' );
    }

    public static function handle_link(): void {
        global $wpdb;
        if ( isset( $_GET['fe_verify'], $_GET['email'], $_GET['token'] ) ) {
            $id = absint( $_GET['fe_verify'] );
            $email = sanitize_email( wp_unslash( $_GET['email'] ) );
            $token = sanitize_text_field( wp_unslash( $_GET['token'] ) );
            $cutoff = current_datetime()->modify( '-72 hours' )->format( 'Y-m-d H:i:s' );
            $updated = $wpdb->query( $wpdb->prepare(
                'UPDATE ' . self::table() . " SET status='verified',verified_at=%s WHERE event_id=%d AND email=%s AND token_hash=%s AND status='pending' AND created_at >= %s",
                current_time( 'mysql' ), $id, $email, hash( 'sha256', $token ), $cutoff
            ) );
            self::redirect_notice( $id, $updated ? 'verified' : 'invalid' );
        }
        if ( isset( $_GET['fe_unsubscribe'], $_GET['signature'] ) ) {
            $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id=%d', absint( $_GET['fe_unsubscribe'] ) ) );
            $sig = sanitize_text_field( wp_unslash( $_GET['signature'] ) );
            if ( ! $row || ! hash_equals( self::signature( $row ), $sig ) ) { wp_die( 'Neplatný odkaz.', '', 403 ); }
            $wpdb->update( self::table(), array( 'status' => 'unsubscribed' ), array( 'id' => (int) $row->id ) );
            self::redirect_notice( (int) $row->event_id, 'unsubscribed' );
        }
    }

    private static function signature( object $row ): string {
        return hash_hmac( 'sha256', $row->id . '|' . $row->email . '|' . $row->purpose, wp_salt( 'auth' ) );
    }

    private static function redirect_notice( int $id, string $notice ): void {
        $url = get_permalink( $id ) ?: home_url( '/' );
        wp_safe_redirect( add_query_arg( 'fe_notice', $notice, $url ) );
        exit;
    }

    public static function handle_state(): void {
        if ( ! is_user_logged_in() ) { wp_die( 'Přihlaste se.', '', 403 ); }
        $id = absint( $_POST['event_id'] ?? 0 );
        check_admin_referer( 'fe_event_state_' . $id );
        if ( ! Fresh_Event_Helpers::can_manage_event( $id ) || self::mode( $id ) === 'paid' ) { wp_die( 'Nemáte oprávnění.', '', 403 ); }
        $state = sanitize_key( wp_unslash( $_POST['state'] ?? '' ) );
        if ( ! in_array( $state, array( 'confirmed', 'cancelled' ), true ) ) { wp_die( 'Neplatný stav.', '', 400 ); }
        $old = self::state( $id );
        if ( $state === $old ) { self::redirect_notice( $id, 'verified' ); }
        if ( $old === 'interest' && $state === 'confirmed' && ! current_user_can( 'manage_woocommerce' ) ) {
            $min = max( 1, (int) get_post_meta( $id, '_fresh_event_min_interested', true ) );
            if ( self::count_interested( $id ) < $min ) { wp_die( 'Zatím není dosažen minimální počet potvrzených zájemců.', '', 400 ); }
        }
        update_post_meta( $id, '_fresh_event_state', $state );
        self::notify_state( $id, $old, $state );
        self::redirect_notice( $id, 'verified' );
    }


    public static function notify_details( int $id, string $previous_start, string $previous_location ): void {
        if ( ! $previous_start || self::state( $id ) === 'cancelled' ) { return; }
        $start = (string) get_post_meta( $id, '_fresh_event_start', true );
        $location = (string) get_post_meta( $id, '_fresh_event_location', true );
        if ( $start === $previous_start && $location === $previous_location ) { return; }
        global $wpdb;
        $emails = $wpdb->get_col( $wpdb->prepare(
            'SELECT DISTINCT email FROM ' . self::table() . " WHERE event_id=%d AND status='verified' AND purpose IN ('interest','event_info')",
            $id
        ) );
        $registered = $wpdb->get_col( $wpdb->prepare(
            'SELECT DISTINCT email FROM ' . $wpdb->prefix . "fresh_event_attendees WHERE event_id=%d AND status='paid'",
            $id
        ) );
        $body = "Organizátor změnil podrobnosti akce:\n" . get_the_title( $id )
            . "\nNový termín: " . Fresh_Event_Helpers::format_datetime( $start )
            . "\nMísto: " . $location . "\n\n" . get_permalink( $id );
        foreach ( array_unique( array_merge( (array) $emails, (array) $registered ) ) as $email ) {
            if ( is_email( $email ) ) { wp_mail( $email, 'Změna termínu nebo místa akce: ' . get_the_title( $id ), $body ); }
        }
    }

    public static function notify_state( int $id, string $old, string $state ): void {
        if ( $old === $state || ! in_array( $state, array( 'confirmed', 'cancelled' ), true ) ) { return; }
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT * FROM ' . self::table() . " WHERE event_id=%d AND status='verified' AND purpose IN ('interest','event_info')",
            $id
        ) );
        $sent = array();
        foreach ( $rows as $row ) {
            if ( isset( $sent[ $row->email ] ) ) { continue; }
            $sent[ $row->email ] = true;
            $subject = ( $state === 'confirmed' ? 'Akce je potvrzena: ' : 'Akce byla zrušena: ' ) . get_the_title( $id );
            $message = $state === 'confirmed'
                ? "Organizátor potvrdil akci. " . ( self::mode( $id ) === 'registration' ? "Pro účast je ještě potřeba dokončit bezplatnou registraci.\n\n" : "Stačí přijít, registrace není potřeba.\n\n" )
                : "Organizátor akci zrušil. Na místo setkání prosím nechoďte.\n\n";
            $unsub = add_query_arg( array( 'fe_unsubscribe' => $row->id, 'signature' => self::signature( $row ) ), home_url( '/' ) );
            wp_mail( $row->email, $subject, $message . get_permalink( $id ) . "\n\nOdhlášení oznámení: " . $unsub );
        }
        // WooCommerce-registered attendees receive operational cancellation notices.
        if ( $state === 'cancelled' ) {
            $attendees = $wpdb->get_col( $wpdb->prepare(
                'SELECT DISTINCT email FROM ' . $wpdb->prefix . "fresh_event_attendees WHERE event_id=%d AND status='paid'",
                $id
            ) );
            foreach ( $attendees as $email ) {
                if ( ! is_email( $email ) || isset( $sent[ $email ] ) ) { continue; }
                wp_mail( $email, 'Akce byla zrušena: ' . get_the_title( $id ), "Organizátor akci zrušil. Případné vrácení platby se řeší samostatně podle podmínek organizátora.\n\n" . get_permalink( $id ) );
            }
        }
    }
}
