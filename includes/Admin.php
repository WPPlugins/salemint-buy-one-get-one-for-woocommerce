<?php
/**
 * The admin class
 *
 * @package SaleMint\BOGO\Admin
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * The admin class
 */
class Admin {

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		$this->dispatch_actions();
		new Admin\Products_List();
		new Admin\Product();
		new Admin\Coupon_Search();
		new Admin\Order();
	}

	/**
	 * Dispatch and bind actions.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function dispatch_actions() {
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'register_settings_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SALEMINT_BOGO_FILE ), array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Register the "BOGO" tab under WooCommerce > Settings.
	 *
	 * @param array $settings WooCommerce settings pages.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function register_settings_page( $settings ) {
		$settings[] = new Admin\Settings();

		return $settings;
	}

	/**
	 * Add a "Settings" link to the plugin's row on the Plugins screen.
	 *
	 * @param array $links Plugin action links.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=wc-settings&tab=salemint_bogo' ) ),
			esc_html__( 'Settings', 'salemint-buy-one-get-one-for-woocommerce' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}
}
