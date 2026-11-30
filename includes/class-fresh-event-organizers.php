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

	public static function render_on_product(): void {
		global $product;
		if ( ! $product || ! Fresh_Event_Helpers::is_event( $product->get_id() ) ) {
			return;
		}
		$profile_id = self::get_event_profile_id( $product->get_id() );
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

