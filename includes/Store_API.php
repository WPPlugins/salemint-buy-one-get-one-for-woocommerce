<?php
/**
 * Store API support: free lines in the Cart and Checkout blocks.
 *
 * @package SaleMint\BOGO
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use SaleMint\BOGO\Frontend\Cart;

/**
 * Class Store_API
 *
 * The cart engine already runs on Store API requests, because they
 * calculate the cart like the classic cart does. This class adds what
 * the blocks need to show a free line:
 *
 * - `extensions.salemint-bogo` on each cart item: `is_free`, `label`,
 *   `original_price` and `removable`, read by `assets/js/blocks-cart.js`.
 * - `extensions.salemint-bogo.notices` on the cart: the engine's notices
 *   from this request (see `Notices`).
 * - A free line's quantity locked to the earned quantity, so the blocks
 *   show no quantity selector and a forced `update-item` is rejected.
 */
class Store_API {

	/**
	 * Store API extension namespace.
	 *
	 * @since 1.0.0
	 */
	const NAMESPACE = 'salemint-bogo';

	/**
	 * Store_API constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register_endpoint_data();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'register_endpoint_data' ) );
		}

		add_filter( 'woocommerce_store_api_product_quantity_editable', array( $this, 'quantity_editable' ), 10, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_minimum', array( $this, 'quantity_limit' ), 10, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_maximum', array( $this, 'quantity_limit' ), 10, 3 );
	}

	/**
	 * Add the plugin's data to the Store API cart and cart item responses.
	 *
	 * A registration WooCommerce rejects (for example an endpoint an old
	 * version doesn't have) is logged. The free line still works and is priced right; only the
	 * block labels and notices are missing.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_endpoint_data() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		$endpoints = array(
			array(
				'endpoint'        => CartItemSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'data_callback'   => array( $this, 'get_cart_item_data' ),
				'schema_callback' => array( $this, 'get_cart_item_schema' ),
				'schema_type'     => ARRAY_A,
			),
			array(
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'data_callback'   => array( $this, 'get_cart_data' ),
				'schema_callback' => array( $this, 'get_cart_schema' ),
				'schema_type'     => ARRAY_A,
			),
		);

		foreach ( $endpoints as $args ) {
			try {
				$result = woocommerce_store_api_register_endpoint_data( $args );
				$error  = is_wp_error( $result ) ? $result->get_error_message() : '';
			} catch ( \Throwable $e ) {
				$error = $e->getMessage();
			}

			if ( '' !== $error ) {
				self::log( sprintf( 'Could not add the %s Store API data: %s', $args['endpoint'], $error ) );
			}
		}
	}

	/**
	 * Get the plugin's data for a Store API cart item.
	 *
	 * @param array $cart_item Cart item.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_cart_item_data( $cart_item ) {
		$cart_item = is_array( $cart_item ) ? $cart_item : array();

		if ( ! salemint_bogo_is_free_cart_item( $cart_item ) ) {
			return array(
				'is_free'        => false,
				'label'          => '',
				'original_price' => '',
				'removable'      => true,
			);
		}

		$data     = Cart_Engine::normalize_free_data( $cart_item[ Cart_Engine::CART_ITEM_KEY ] );
		$original = Cart::get_display_price( $cart_item, $data['original_price'], 1 );

		return array(
			'is_free'        => true,
			'label'          => Cart::get_label( $cart_item ),
			'original_price' => self::format_money( $original ),
			'removable'      => Cart_Engine::can_remove_free_item( $cart_item, isset( $cart_item['key'] ) ? (string) $cart_item['key'] : '' ),
		);
	}

	/**
	 * Schema of the cart item data.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_cart_item_schema() {
		return array(
			'is_free'        => array(
				'description' => __( 'Whether the line is a free item from a Buy One Get One offer.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'label'          => array(
				'description' => __( 'Discount label of the free item, e.g. "Free" or "50% off".', 'salemint-buy-one-get-one-for-woocommerce' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'original_price' => array(
				'description' => __( 'Unit price of the free item before the discount, in the currency\'s minor unit.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'removable'      => array(
				'description' => __( 'Whether the customer may remove the free item.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}

	/**
	 * Get the plugin's data for the Store API cart: this request's notices.
	 *
	 * Messages are sent as plain text.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_cart_data() {
		$notices = array();

		foreach ( Notices::take_store_api_notices() as $notice ) {
			$notices[] = array(
				'type'    => 'success' === $notice['type'] ? 'success' : 'info',
				'message' => html_entity_decode( wp_strip_all_tags( $notice['message'] ), ENT_QUOTES, 'UTF-8' ),
			);
		}

		return array( 'notices' => $notices );
	}

	/**
	 * Schema of the cart data.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_cart_schema() {
		return array(
			'notices' => array(
				'description' => __( 'Buy One Get One notices from this request.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'type'        => 'array',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
				'items'       => array(
					'type'       => 'object',
					'properties' => array(
						'type'    => array(
							'description' => __( 'Notice type: success or info.', 'salemint-buy-one-get-one-for-woocommerce' ),
							'type'        => 'string',
						),
						'message' => array(
							'description' => __( 'Notice text.', 'salemint-buy-one-get-one-for-woocommerce' ),
							'type'        => 'string',
						),
					),
				),
			),
		);
	}

	/**
	 * A free line's quantity can't be edited in the blocks.
	 *
	 * @param mixed            $editable  Whether the quantity is editable.
	 * @param \WC_Product|null $product   Product.
	 * @param array|null       $cart_item Cart item, null outside the cart.
	 *
	 * @since 1.0.0
	 *
	 * @return mixed
	 */
	public function quantity_editable( $editable, $product = null, $cart_item = null ) {
		return is_array( $cart_item ) && salemint_bogo_is_free_cart_item( $cart_item ) ? false : $editable;
	}

	/**
	 * Lock a free line's minimum and maximum to its current quantity, which
	 * the engine keeps at the earned quantity.
	 *
	 * @param mixed            $value     Minimum or maximum.
	 * @param \WC_Product|null $product   Product.
	 * @param array|null       $cart_item Cart item, null outside the cart.
	 *
	 * @since 1.0.0
	 *
	 * @return mixed
	 */
	public function quantity_limit( $value, $product = null, $cart_item = null ) {
		if ( ! is_array( $cart_item ) || ! salemint_bogo_is_free_cart_item( $cart_item ) || ! isset( $cart_item['quantity'] ) ) {
			return $value;
		}

		return max( 1, absint( $cart_item['quantity'] ) );
	}

	/**
	 * Format an amount like the Store API's prices: a string in the
	 * currency's minor unit, e.g. 12.5 with 2 decimals is "1250".
	 *
	 * @param float $amount Amount.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function format_money( $amount ) {
		return (string) (int) round( (float) $amount * pow( 10, wc_get_price_decimals() ) );
	}

	/**
	 * Log an error under the `salemint-bogo` source.
	 *
	 * @param string $message Message.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function log( $message ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( $message, array( 'source' => Cart_Engine::LOG_SOURCE ) );
		}
	}
}
