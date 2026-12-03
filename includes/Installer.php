<?php
/**
 * The Installer class.
 * Install all dependency from here while activating the plugin.
 *
 * @package SaleMint\BOGO\Installer
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * Class Installer
 *
 * @package SaleMint\BOGO
 */
class Installer {

	/**
	 * Run the installer.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function run() {
		$this->add_version();
		$this->add_default_options();
	}

	/**
	 * Store default settings. `add_option()` leaves existing values alone,
	 * so reactivating never resets the admin's settings.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function add_default_options() {
		add_option( Rule::OPTION_ENABLED, 'no' );
		add_option( Rule::OPTION_BUY_QTY, Rule::DEFAULT_QTY );
		add_option( Rule::OPTION_FREE_QTY, Rule::DEFAULT_QTY );
		add_option( Rule::OPTION_BLOCK_COUPONS, 'yes' );
		add_option( Rule::OPTION_ALLOWED_COUPONS, array() );
		add_option( Rule::OPTION_MESSAGE_ENABLED, 'yes' );
		add_option( Rule::OPTION_MESSAGE_TEMPLATE, Offer_Message::TEMPLATE_SIMPLE );
		add_option( Rule::OPTION_MESSAGE_POSITION, Offer_Message::POSITION_BEFORE_ADD_TO_CART );
	}

	/**
	 * Add time and version on DB.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function add_version() {
		$installed = get_option( 'salemint_buy_one_get_one_for_woocommerce_installed' );

		if ( ! $installed ) {
			update_option( 'salemint_buy_one_get_one_for_woocommerce_installed', time() );
		}

		update_option( 'salemint_buy_one_get_one_for_woocommerce_version', SALEMINT_BOGO_VERSION );
	}
}
