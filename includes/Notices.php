<?php
/**
 * Customer notices from the cart engine and the coupon guard.
 *
 * @package SaleMint\BOGO
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * Class Notices
 *
 * The classic cart shows WooCommerce notices from the session. The Store
 * API never shows them: it turns `error` notices into a failed request and
 * leaves the others in the session, where they would pop up later on an
 * unrelated page. So during a Store API request the notices are held here
 * instead, and `Store_API` sends them in the cart response, where the
 * Cart and Checkout blocks script shows them.
 */
class Notices {

	/**
	 * Notices held for the Store API response.
	 *
	 * @since 1.0.0
	 *
	 * @var array[] Each `type`, `message`.
	 */
	private static $queue = array();

	/**
	 * Add a customer notice once.
	 *
	 * Out-of-stock and removal notices use the `notice` type, not `error`:
	 * an error notice would make the Store API reject the request.
	 *
	 * @param string $message Notice text. May hold escaped HTML.
	 * @param string $type    `success` or `notice`.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function add( $message, $type = 'success' ) {
		$message = (string) $message;

		if ( '' === $message ) {
			return;
		}

		if ( self::is_store_api_request() ) {
			$notice = array(
				'type'    => (string) $type,
				'message' => $message,
			);

			if ( ! in_array( $notice, self::$queue, true ) ) {
				self::$queue[] = $notice;
			}

			return;
		}

		if ( ! function_exists( 'wc_add_notice' ) || ! function_exists( 'WC' ) || ! WC() || ! WC()->session || wc_has_notice( $message, $type ) ) {
			return;
		}

		wc_add_notice( $message, $type );
	}

	/**
	 * Get and clear the notices held for the Store API response.
	 *
	 * @since 1.0.0
	 *
	 * @return array[] Each `type`, `message`.
	 */
	public static function take_store_api_notices() {
		$notices     = self::$queue;
		self::$queue = array();

		return $notices;
	}

	/**
	 * Whether this request is a Store API request (Cart or Checkout block).
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_store_api_request() {
		$wc = function_exists( 'WC' ) ? WC() : null;

		return is_object( $wc ) && method_exists( $wc, 'is_store_api_request' ) && $wc->is_store_api_request();
	}
}
