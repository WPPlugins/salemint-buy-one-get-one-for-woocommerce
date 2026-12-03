<?php
/**
 * Coupon guard: stops coupons stacking with a BOGO free item.
 *
 * @package SaleMint\BOGO
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * Class Coupon_Guard
 *
 * While "Block coupons when a BOGO offer is applied" is on and the cart
 * holds a free line, coupons outside the "Allowed coupons" list are
 * rejected when applied. A blocked coupon that is already applied when a
 * free item is earned, or that another plugin forced past the validity
 * check, is removed by `Cart_Engine::sync()` through
 * `Coupon_Guard::remove_blocked_coupons()`. The free item wins unless the
 * `salemint_bogo_prefer_coupon` filter says the coupon does, in which case
 * the engine withholds the free items instead.
 */
class Coupon_Guard {

	/**
	 * WooCommerce error code for a coupon rejected by a validity filter.
	 *
	 * @since 1.0.0
	 */
	const ERROR_CODE = 100;

	/**
	 * Coupon_Guard constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'woocommerce_coupon_is_valid', array( $this, 'coupon_is_valid' ), 20, 3 );
	}

	/**
	 * Reject a blocked coupon while the cart holds a free line.
	 *
	 * WooCommerce turns the thrown exception into the coupon error, which
	 * the Store API returns as `woocommerce_rest_cart_coupon_error`.
	 *
	 * @param bool          $valid     Whether the coupon is valid so far.
	 * @param \WC_Coupon    $coupon    Coupon.
	 * @param \WC_Discounts $discounts Discounts object, for the cart or an order.
	 *
	 * @since 1.0.0
	 *
	 * @throws \Exception When the coupon can't be combined with the BOGO offer.
	 *
	 * @return bool
	 */
	public function coupon_is_valid( $valid, $coupon, $discounts = null ) {
		if ( ! $valid || ! $coupon instanceof \WC_Coupon || ! is_object( $discounts ) || ! method_exists( $discounts, 'get_object' ) ) {
			return $valid;
		}

		$cart = $discounts->get_object();

		if ( ! $cart instanceof \WC_Cart || self::prefer_coupon( $cart ) || ! self::cart_has_free_items( $cart ) || ! self::is_blocked( $coupon, $cart ) ) {
			return $valid;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WooCommerce escapes coupon errors when it prints them; an HTML entity here would show raw in the Store API response.
		throw new \Exception( __( "Coupons can't be combined with the Buy One Get One offer in your cart.", 'salemint-buy-one-get-one-for-woocommerce' ), (int) self::ERROR_CODE );
	}

	/**
	 * Whether "Block coupons when a BOGO offer is applied" is on.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_blocking() {
		return 'yes' === get_option( Rule::OPTION_BLOCK_COUPONS, 'yes' );
	}

	/**
	 * Get the coupon codes that may still stack with a free item.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Formatted, lowercase codes.
	 */
	public static function get_allowed_coupons() {
		return self::format_codes( get_option( Rule::OPTION_ALLOWED_COUPONS, array() ) );
	}

	/**
	 * Clean a list of coupon codes: formatted like WooCommerce stores them,
	 * lowercase, unique, without empty values.
	 *
	 * @param mixed $codes Codes.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function format_codes( $codes ) {
		$formatted = array();

		foreach ( (array) $codes as $code ) {
			$code = is_scalar( $code ) ? self::format_code( (string) $code ) : '';

			if ( '' !== $code ) {
				$formatted[] = $code;
			}
		}

		return array_values( array_unique( $formatted ) );
	}

	/**
	 * Format one coupon code for comparison.
	 *
	 * @param string $code Code.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function format_code( $code ) {
		return wc_strtolower( wc_format_coupon_code( $code ) );
	}

	/**
	 * Get a coupon code as the admin typed it, for notices and the admin.
	 *
	 * WooCommerce stores applied codes lowercase; the coupon's title keeps
	 * the admin's spelling, such as `SAVE20`.
	 *
	 * @param string $code Coupon code.
	 *
	 * @since 1.0.0
	 *
	 * @return string The coupon's own code, or `$code` when there is no such coupon.
	 */
	public static function get_display_code( $code ) {
		$id      = wc_get_coupon_id_by_code( $code );
		$display = $id ? (string) wc_get_coupon_code_by_id( $id ) : '';

		return '' !== $display ? $display : (string) $code;
	}

	/**
	 * Whether the customer's coupon gives way to the free item.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function prefer_coupon( $cart ) {
		/**
		 * Filter whether a blocked coupon wins over the BOGO free item.
		 *
		 * By default the free item wins and the coupon is removed. Return
		 * true to keep the coupon and withhold the free items instead.
		 *
		 * @since 1.0.0
		 *
		 * @param bool     $prefer Whether the coupon wins. Default false.
		 * @param \WC_Cart $cart   Cart.
		 */
		return (bool) apply_filters( 'salemint_bogo_prefer_coupon', false, $cart );
	}

	/**
	 * Whether a coupon can't be combined with a free item.
	 *
	 * @param \WC_Coupon $coupon Coupon.
	 * @param \WC_Cart   $cart   Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_blocked( $coupon, $cart ) {
		$block = self::is_blocking() && ! in_array( self::format_code( (string) $coupon->get_code() ), self::get_allowed_coupons(), true );

		/**
		 * Filter whether a coupon is blocked while the cart holds a free item.
		 *
		 * @since 1.0.0
		 *
		 * @param bool       $block  Whether the coupon is blocked.
		 * @param \WC_Coupon $coupon Coupon.
		 * @param \WC_Cart   $cart   Cart.
		 */
		return (bool) apply_filters( 'salemint_bogo_block_coupon', $block, $coupon, $cart );
	}

	/**
	 * Get the applied coupon codes that can't be combined with a free item.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function get_blocked_coupons( $cart ) {
		$blocked = array();

		foreach ( $cart->get_applied_coupons() as $code ) {
			if ( self::is_blocked( new \WC_Coupon( $code ), $cart ) ) {
				$blocked[] = $code;
			}
		}

		return $blocked;
	}

	/**
	 * Whether the cart holds a free line.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function cart_has_free_items( $cart ) {
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( is_array( $cart_item ) && salemint_bogo_is_free_cart_item( $cart_item ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Remove the blocked coupons from a cart that holds a free line, with a
	 * notice naming each one.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether any coupon was removed.
	 */
	public static function remove_blocked_coupons( $cart ) {
		if ( ! self::cart_has_free_items( $cart ) || self::prefer_coupon( $cart ) ) {
			return false;
		}

		$removed = false;

		foreach ( self::get_blocked_coupons( $cart ) as $code ) {
			if ( ! $cart->remove_coupon( $code ) ) {
				continue;
			}

			$removed = true;

			self::add_notice(
				sprintf(
					/* translators: %s: coupon code. */
					__( "Coupon %s was removed because it can't be combined with your Buy One Get One offer.", 'salemint-buy-one-get-one-for-woocommerce' ),
					esc_html( self::get_display_code( $code ) )
				)
			);
		}

		return $removed;
	}

	/**
	 * Whether the free items must be withheld because a blocked coupon wins.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function withholds_free_items( $cart ) {
		return self::prefer_coupon( $cart ) && array() !== self::get_blocked_coupons( $cart );
	}

	/**
	 * Tell the customer their free items were withheld for a coupon.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function withheld_notice( $cart ) {
		$codes = self::get_blocked_coupons( $cart );

		if ( ! $codes ) {
			return;
		}

		self::add_notice(
			sprintf(
				/* translators: %s: coupon code, or a comma-separated list of codes. */
				__( "Your Buy One Get One offer can't be combined with coupon %s, so the free item was removed.", 'salemint-buy-one-get-one-for-woocommerce' ),
				esc_html( implode( ', ', array_map( array( __CLASS__, 'get_display_code' ), $codes ) ) )
			)
		);
	}

	/**
	 * Add a `notice` type customer notice once.
	 *
	 * @param string $message Notice text.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function add_notice( $message ) {
		Notices::add( $message, 'notice' );
	}
}
