<?php
/**
 * AJAX coupon search for the "Allowed coupons" setting.
 *
 * @package SaleMint\BOGO\Admin
 */

namespace SaleMint\BOGO\Admin;

defined( 'ABSPATH' ) || exit;

use SaleMint\BOGO\Coupon_Guard;

/**
 * Class Coupon_Search
 *
 * Answers the searches of the "Allowed coupons" field, so the field works
 * however many coupons the store has. WooCommerce has no coupon search of
 * its own.
 */
class Coupon_Search {

	/**
	 * AJAX action.
	 *
	 * @since 1.0.0
	 */
	const ACTION = 'salemint_bogo_search_coupons';

	/**
	 * Nonce action.
	 *
	 * @since 1.0.0
	 */
	const NONCE = 'salemint-bogo-search-coupons';

	/**
	 * Most results one search returns.
	 *
	 * @since 1.0.0
	 */
	const LIMIT = 20;

	/**
	 * Coupon_Search constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'search' ) );
	}

	/**
	 * Send the published coupons whose code matches the search term.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function search() {
		check_ajax_referer( self::NONCE, 'security' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( -1, 403 );
		}

		$term = isset( $_GET['term'] ) && is_string( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';

		wp_send_json( '' === $term ? array() : self::find( $term ) );
	}

	/**
	 * Find published coupons by code.
	 *
	 * @param string $term Search term.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Formatted code => code as the admin typed it.
	 */
	public static function find( $term ) {
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				's'              => $term,
				'search_columns' => array( 'post_title' ),
				'posts_per_page' => self::LIMIT,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$coupons = array();

		foreach ( $ids as $id ) {
			$display = (string) wc_get_coupon_code_by_id( $id );
			$code    = Coupon_Guard::format_code( $display );

			if ( '' !== $code ) {
				$coupons[ $code ] = $display;
			}
		}

		return $coupons;
	}
}
