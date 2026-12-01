<?php
/**
 * Plugin Name: Fresh Event
 * Plugin URI:  https://www.freshcrackers.cz/
 * Description: Frontendové vkládání eventů, registrace přes WooCommerce, startovní listiny a unikátní vstupenky.
 * Version:     0.3.5
 * Author:      Fresh Online
 * Author URI:  https://www.freshcrackers.cz/
 * Text Domain: fresh-event
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * WC requires at least: 8.5
 * WC tested up to: 10.1
 * Update URI: https://www.freshcrackers.cz/fresh-event
 * Fresh Console: yes
 * Fresh Admin Slug: fresh-event-events
 * Fresh Tabs: Události|admin.php?page=fresh-event-events;Účastníci|admin.php?page=fresh-event-attendees;Nastavení|admin.php?page=fresh-event-settings
 * Fresh Icon: dashicons-calendar-alt
 * Fresh Description: Události a registrace
 */

defined( 'ABSPATH' ) || exit;

define( 'FRESH_EVENT_VERSION', '0.3.5' );
define( 'FRESH_EVENT_FILE', __FILE__ );
define( 'FRESH_EVENT_PATH', plugin_dir_path( __FILE__ ) );
define( 'FRESH_EVENT_URL', plugin_dir_url( __FILE__ ) );

require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-updates.php';
Fresh_Event_Updates::boot();
require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-activator.php';

register_activation_hook( __FILE__, array( 'Fresh_Event_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Fresh_Event_Activator', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, false );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'Fresh Event vyžaduje aktivní WooCommerce.', 'fresh-event' ) . '</p></div>';
					}
				}
			);
			return;
		}
		if ( class_exists( 'AEV_Plugin' ) ) {
			add_action(
				'admin_notices',
				static function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Fresh Event není spuštěný:', 'fresh-event' ) . '</strong> ' . esc_html__( 'nejprve deaktivujte starý plugin Adrenaline Events, aby se registrace a tickety nevytvářely dvakrát.', 'fresh-event' ) . '</p></div>';
					}
				}
			);
			return;
		}

		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-helpers.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-admin.php';
        require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-admin-overview.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-organizers.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-account.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-product.php';
        require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-ui.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-checkout.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-commissions.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-payouts.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-tickets.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-emails.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-community.php';
		require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-recurrence.php';

		Fresh_Event_Admin::init();
        Fresh_Event_Admin_Overview::init();
        require_once FRESH_EVENT_PATH . 'includes/class-fresh-event-member-panel.php';
        Fresh_Event_Member_Panel::boot();
		Fresh_Event_Organizers::init();
		Fresh_Event_Account::init();
		Fresh_Event_Product::init();
        Fresh_Event_UI::init();
		Fresh_Event_Checkout::init();
		Fresh_Event_Commissions::init();
		Fresh_Event_Payouts::init();
		Fresh_Event_Tickets::init();
		Fresh_Event_Emails::init();
		Fresh_Event_Community::init();
		Fresh_Event_Recurrence::init();
		Fresh_Event_Activator::maybe_upgrade();
	}
);
