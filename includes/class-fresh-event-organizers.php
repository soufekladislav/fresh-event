<?php

defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Organizers {
	public const POST_TYPE = 'fresh_event_org';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ), 5 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_on_product' ), 23 );
	}

	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels' => array(
					'name'          => __( 'Organizátoři', 'fresh-event' ),
					'singular_name' => __( 'Organizátor', 'fresh-event' ),
					'add_new_item'  => __( 'Přidat organizátora', 'fresh-event' ),
					'edit_item'     => __( 'Upravit organizátora', 'fresh-event' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => true,
				'show_in_menu'        => 'woocommerce',
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'supports'            => array( 'title', 'excerpt', 'thumbnail', 'author' ),
				'map_meta_cap'        => true,
			)
		);
	}

	public static function get_for_user( int $user_id, bool $all_for_admin = false ): array {
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		if ( ! $all_for_admin || ! user_can( $user_id, 'manage_woocommerce' ) ) {
			$args['author'] = $user_id;
		}
		return get_posts( $args );
	}

	public static function can_manage( int $profile_id, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		return self::POST_TYPE === get_post_type( $profile_id ) && ( user_can( $user_id, 'manage_woocommerce' ) || (int) get_post_field( 'post_author', $profile_id ) === $user_id );
	}

	public static function get_event_profile_id( int $event_id ): int {
		$profile_id = (int) get_post_meta( $event_id, '_fresh_event_organizer_profile_id', true );
		return self::POST_TYPE === get_post_type( $profile_id ) ? $profile_id : 0;
	}

    /** Existing organizer profile links to a real WP account; never publish a separate identity. */
    public static function event_user_id( int $event_id ): int {
        $profile_id = self::get_event_profile_id( $event_id );
        $user_id = $profile_id ? (int) get_post_field( 'post_author', $profile_id ) : 0;
        if ( ! $user_id ) {
            $user_id = (int) get_post_meta( $event_id, '_fresh_event_organizer_id', true );
        }
        if ( ! $user_id ) {
            $user_id = (int) get_post_field( 'post_author', $event_id );
        }
        return $user_id;
    }

    /**
     * Only members with a PUBLIC community profile appear on public event pages.
     * Do not expose private/network-only avatar or name through WooCommerce page cache.
     */
    public static function community_card( int $event_id ): ?array {
        if ( ! class_exists( 'ARC_Access' ) || ! class_exists( 'ARC_Profile' ) || ! class_exists( 'ARC_Data' ) ) {
            return null;
        }
        $user_id = self::event_user_id( $event_id );
        if ( ! $user_id || ! ARC_Access::member( $user_id ) || ARC_Profile::visibility( $user_id ) !== 'public' ) {
            return null;
        }
        $card = ARC_Profile::public_card( $user_id, 0 );
        if ( ! is_array( $card ) || empty( $card['url'] ) || empty( $card['alias'] ) ) {
            return null;
        }
        return array(
            'name'   => (string) $card['alias'],
            'url'    => (string) $card['url'],
            'avatar' => (string) ( $card['avatar'] ?? '' ),
        );
    }

    public static function community_html( int $event_id, bool $compact = true ): string {
        $card = self::community_card( $event_id );
        if ( ! $card ) {
            return '';
        }
        ob_start();
        ?>
        <a class="fe-community-organizer <?php echo $compact ? 'fe-community-organizer--compact' : 'fe-community-organizer--detail'; ?>" href="<?php echo esc_url( $card['url'] ); ?>" aria-label="<?php echo esc_attr( 'Komunitní profil organizátora: ' . $card['name'] ); ?>">
            <?php if ( $card['avatar'] ) : ?>
                <img src="<?php echo esc_url( $card['avatar'] ); ?>" width="<?php echo $compact ? '38' : '64'; ?>" height="<?php echo $compact ? '38' : '64'; ?>" alt="" loading="lazy" decoding="async">
            <?php else : ?>
                <span class="fe-community-organizer-avatar" aria-hidden="true"><?php echo esc_html( mb_substr( $card['name'], 0, 1 ) ); ?></span>
            <?php endif; ?>
            <span class="fe-community-organizer-copy"><small>Organizuje</small><strong><?php echo esc_html( $card['name'] ); ?></strong></span>
        </a>
        <?php
        return (string) ob_get_clean();
    }

    public static function render_on_product(): void {
        global $product;
        if ( ! $product || ! Fresh_Event_Helpers::is_event( $product->get_id() ) ) {
            return;
        }
        $event_id = $product->get_id();
        if ( class_exists( 'ARC_Profile' ) && class_exists( 'ARC_Access' ) ) {
            // Profile visibility and membership rules belong to Fresh Community.
            $html = self::community_html( $event_id, false );
            if ( $html ) {
                echo '<section class="fresh-event-organizer-card fe-community-organizer-detail"><h3>Organizátor</h3>' . $html . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            return;
        }
        // Backward compatible if Fresh Community is not installed on another site.
        $profile_id = self::get_event_profile_id( $event_id );
        if ( ! $profile_id ) {
            return;
        }
        $description = (string) get_post_field( 'post_excerpt', $profile_id );
        ?>
        <section class="fresh-event-organizer-card">
            <?php echo get_the_post_thumbnail( $profile_id, 'thumbnail', array( 'class' => 'fresh-event-organizer-logo', 'loading' => 'lazy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <div><span><?php esc_html_e( 'Organizátor', 'fresh-event' ); ?></span><h3><?php echo esc_html( get_the_title( $profile_id ) ); ?></h3><?php if ( $description ) : ?><p><?php echo esc_html( $description ); ?></p><?php endif; ?></div>
        </section>
        <?php
    }
}
