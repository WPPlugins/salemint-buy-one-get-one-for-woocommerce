<?php
/**
 * Scripts and Styles Class.
 *
 * @package SaleMint\BOGO\Assets
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * Scripts and Styles Class
 */
class Assets {

	/**
	 * Assets constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'register' ), 5 );
		} else {
			add_action( 'wp_enqueue_scripts', array( $this, 'register' ), 5 );
		}
	}

	/**
	 * Register our app scripts and styles
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register() {
		$this->register_scripts( $this->get_scripts() );
		$this->register_styles( $this->get_styles() );
	}

	/**
	 * Register scripts
	 *
	 * @param array $scripts Scripts keyed by handle.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function register_scripts( $scripts ) {
		foreach ( $scripts as $handle => $script ) {
			$deps      = isset( $script['deps'] ) ? $script['deps'] : false;
			$in_footer = isset( $script['in_footer'] ) ? $script['in_footer'] : false;
			$version   = isset( $script['version'] ) ? $script['version'] : SALEMINT_BOGO_VERSION;

			wp_register_script( $handle, $script['src'], $deps, $version, $in_footer );
		}
	}

	/**
	 * Register styles
	 *
	 * @param array $styles Styles keyed by handle.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_styles( $styles ) {
		foreach ( $styles as $handle => $style ) {
			$deps = isset( $style['deps'] ) ? $style['deps'] : false;

			wp_register_style( $handle, $style['src'], $deps, SALEMINT_BOGO_VERSION );
		}
	}

	/**
	 * Get all registered scripts
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_scripts() {
		$plugin_js_assets_path = SALEMINT_BOGO_ASSETS . '/js/';

		$scripts = array(
			'salemint-bogo-admin-settings'      => array(
				'src'       => $plugin_js_assets_path . 'admin-settings.js',
				'deps'      => array( 'jquery', 'selectWoo' ),
				'version'   => SALEMINT_BOGO_VERSION,
				'in_footer' => true,
			),
			'salemint-bogo-admin-product'       => array(
				'src'       => $plugin_js_assets_path . 'admin-product.js',
				'deps'      => array(),
				'version'   => SALEMINT_BOGO_VERSION,
				'in_footer' => true,
			),
			Frontend\Cart_Blocks::SCRIPT_HANDLE => array(
				'src'       => $plugin_js_assets_path . 'blocks-cart.js',
				'deps'      => array( 'wc-blocks-checkout', 'wp-data' ),
				'version'   => SALEMINT_BOGO_VERSION,
				'in_footer' => true,
			),
		);

		return $scripts;
	}

	/**
	 * Get registered styles
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_styles() {
		$plugin_css_assets_path = SALEMINT_BOGO_ASSETS . '/css/';

		$styles = array(
			Offer_Message::STYLE_HANDLE       => array(
				'src' => $plugin_css_assets_path . 'frontend.css',
			),
			Admin\Order::STYLE_HANDLE         => array(
				'src' => $plugin_css_assets_path . 'admin-order.css',
			),
			Admin\Products_List::STYLE_HANDLE => array(
				'src' => $plugin_css_assets_path . 'admin-products-list.css',
			),
		);

		return $styles;
	}
}
