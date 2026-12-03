<?php
/**
 * Frontend handler class
 *
 * @package SaleMint\BOGO\Frontend
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend handler class
 */
class Frontend {

	/**
	 * Frontend constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		new Cart_Engine();
		new Coupon_Guard();
		new Frontend\Cart();
		new Frontend\Cart_Blocks();
		new Store_API();
		new Offer_Message();
		new Order_Items();
	}
}
