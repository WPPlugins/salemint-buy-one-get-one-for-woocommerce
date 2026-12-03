<?php
/**
 * WooCommerce feature compatibility.
 *
 * @package SaleMint\BOGO
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * Class Compatibility
 *
 * Declares the plugin compatible with High-Performance Order Storage and
 * the Cart and Checkout blocks, so WooCommerce > Settings > Advanced >
 * Features doesn't list it as incompatible.
 *
 * The plugin reads and writes orders only through the WooCommerce CRUD
 * (`wc_get_order()`, `WC_Order_Item`), never order post meta or
 * `WP_Query` on `shop_order`, so it works with either order storage.
 */
class Compatibility {

	/**
	 * Features the plugin supports.
	 *
	 * @since 1.0.0
	 */
	const FEATURES = array( 'custom_order_tables', 'cart_checkout_blocks' );

	/**
	 * Declare the supported features. Runs on `before_woocommerce_init`.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function declare_features() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}

		foreach ( self::FEATURES as $feature ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( $feature, SALEMINT_BOGO_FILE, true );
		}
	}
}
