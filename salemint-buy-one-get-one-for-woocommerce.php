<?php
/**
 * Plugin Name: SaleMint — Buy One Get One for WooCommerce
 * Plugin URI: https://wordpress.org/plugins/salemint-buy-one-get-one-for-woocommerce
 * Description: Buy X, get Y offers for WooCommerce. The free item goes into the cart on its own, at no cost or at a percentage off, and is recorded in the order.
 * Version: 1.0.0
 * Author: Istiaq Nirab
 * Author URI: https://nirab.me
 * License: GPLv2
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: salemint-buy-one-get-one-for-woocommerce
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 *
 * @package SaleMint — Buy One Get One for WooCommerce
 */

/**
 * Copyright (c) 2026 Istiaq Nirab (email: hello@salemint.io). All rights reserved.
 *
 * Released under the GPL license
 * http://www.opensource.org/licenses/gpl-license.php
 *
 * This is an add-on for WordPress
 * http://wordpress.org/
 *
 * **********************************************************************
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
 * **********************************************************************
 */

// Don't call the file directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/includes/functions.php';

/**
 * SaleMint_BOGO class
 *
 * @class SaleMint_BOGO The class that holds the entire SaleMint_BOGO plugin
 */
final class SaleMint_BOGO {
	/**
	 * Plugin version
	 *
	 * @var string
	 *
	 * @since 1.0.0
	 */
	const VERSION = '1.0.0';

	/**
	 * Holds various class instances.
	 *
	 * @var array
	 *
	 * @since 1.0.0
	 */
	private $container = array();

	/**
	 * Constructor for the SaleMint_BOGO class.
	 *
	 * Sets up all the appropriate hooks and actions
	 * within our plugin.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		$this->define_constants();

		register_activation_hook( __FILE__, array( $this, 'activate' ) );

		// Declare HPOS and Cart/Checkout blocks compatibility.
		add_action( 'before_woocommerce_init', array( 'SaleMint\\BOGO\\Compatibility', 'declare_features' ) );

		add_action( 'plugins_loaded', array( $this, 'init_plugin' ) );
	}

	/**
	 * Initializes the SaleMint_BOGO() class.
	 *
	 * Checks for an existing SaleMint_BOGO() instance
	 * and if it doesn't find one, creates it.
	 *
	 * @since 1.0.0
	 *
	 * @return SaleMint_BOGO|bool
	 */
	public static function init() {
		static $instance = false;

		if ( ! $instance ) {
			$instance = new SaleMint_BOGO();
		}

		return $instance;
	}

	/**
	 * Magic getter to bypass referencing plugin.
	 *
	 * @param string $prop Property name.
	 *
	 * @since 1.0.0
	 *
	 * @return mixed
	 */
	public function __get( $prop ) {
		if ( array_key_exists( $prop, $this->container ) ) {
			return $this->container[ $prop ];
		}

		return $this->{$prop};
	}

	/**
	 * Magic isset to bypass referencing plugin.
	 *
	 * @param string $prop Property name.
	 *
	 * @since 1.0.0
	 *
	 * @return mixed
	 */
	public function __isset( $prop ) {
		return isset( $this->{$prop} ) || isset( $this->container[ $prop ] );
	}

	/**
	 * Define the constants.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function define_constants() {
		define( 'SALEMINT_BOGO_VERSION', self::VERSION );
		define( 'SALEMINT_BOGO_FILE', __FILE__ );
		define( 'SALEMINT_BOGO_PATH', dirname( SALEMINT_BOGO_FILE ) );
		define( 'SALEMINT_BOGO_INCLUDES', SALEMINT_BOGO_PATH . '/includes' );
		define( 'SALEMINT_BOGO_URL', plugins_url( '', SALEMINT_BOGO_FILE ) );
		define( 'SALEMINT_BOGO_ASSETS', SALEMINT_BOGO_URL . '/assets' );
		define( 'SALEMINT_BOGO_TEMPLATE_PATH', SALEMINT_BOGO_PATH . '/templates/' );
	}

	/**
	 * Load the plugin after all plugis are loaded.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init_plugin() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		$this->includes();
		$this->init_hooks();
	}

	/**
	 * Show an admin notice explaining that WooCommerce is required.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function woocommerce_missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'SaleMint — Buy One Get One for WooCommerce requires WooCommerce to be installed and active.', 'salemint-buy-one-get-one-for-woocommerce' )
		);
	}

	/**
	 * Run the installer on activation.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function activate() {
		$installer = new SaleMint\BOGO\Installer();
		$installer->run();
	}

	/**
	 * Include the required files.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function includes() {
		if ( $this->is_request( 'admin' ) ) {
			$this->container['admin'] = new SaleMint\BOGO\Admin();
		}

		if ( $this->is_request( 'frontend' ) ) {
			$this->container['frontend'] = new SaleMint\BOGO\Frontend();
		}
	}

	/**
	 * Initialize the hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init_hooks() {
		add_action( 'init', array( $this, 'init_classes' ) );
	}

	/**
	 * Instantiate the required classes.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function init_classes() {
		$this->container['assets'] = new SaleMint\BOGO\Assets();
	}

	/**
	 * What type of request is this?
	 *
	 * @param string $type admin or frontend.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private function is_request( $type ) {
		switch ( $type ) {
			case 'admin':
				return is_admin();

			case 'frontend':
				return ( ! is_admin() || defined( 'DOING_AJAX' ) ) && ! defined( 'DOING_CRON' );
		}
	}
} // SaleMint_BOGO

/**
 * Initialize the main plugin.
 *
 * @since 1.0.0
 *
 * @return \SaleMint_BOGO|bool
 */
function salemint_bogo() {
	return SaleMint_BOGO::init();
}

/**
 * Kick-off the plugin.
 *
 * @since 1.0.0
 */
salemint_bogo();
