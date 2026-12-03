<?php
/**
 * How free lines look in the classic cart and the mini-cart.
 *
 * @package SaleMint\BOGO\Frontend
 */

namespace SaleMint\BOGO\Frontend;

defined( 'ABSPATH' ) || exit;

use SaleMint\BOGO\Cart_Engine;
use SaleMint\BOGO\Rule;

/**
 * Class Cart
 *
 * A free line shows its original price struck through, then its
 * discounted price unless it is fully free, and a "Free" or "50% off"
 * badge. Its quantity shows as plain text, with no remove link.
 */
class Cart {

	/**
	 * Cart constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'woocommerce_cart_item_quantity', array( $this, 'cart_item_quantity' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_remove_link', array( $this, 'cart_item_remove_link' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_price', array( $this, 'cart_item_price' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'cart_item_subtotal' ), 10, 2 );
	}

	/**
	 * Show a free line's quantity as plain text instead of an input.
	 *
	 * @param string $product_quantity Quantity input HTML.
	 * @param string $cart_item_key    Cart item key.
	 * @param array  $cart_item        Cart item.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function cart_item_quantity( $product_quantity, $cart_item_key, $cart_item = array() ) {
		if ( ! is_array( $cart_item ) || ! salemint_bogo_is_free_cart_item( $cart_item ) ) {
			return $product_quantity;
		}

		return sprintf( '<span class="salemint-bogo-free-qty">%s</span>', esc_html( (string) absint( $cart_item['quantity'] ) ) );
	}

	/**
	 * Hide the remove link on free lines.
	 *
	 * @param string $link          Remove link HTML.
	 * @param string $cart_item_key Cart item key.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function cart_item_remove_link( $link, $cart_item_key ) {
		$cart      = function_exists( 'WC' ) && WC() ? WC()->cart : null;
		$cart_item = $cart ? $cart->get_cart_item( $cart_item_key ) : array();

		if ( ! is_array( $cart_item ) || ! salemint_bogo_is_free_cart_item( $cart_item ) || Cart_Engine::can_remove_free_item( $cart_item, $cart_item_key ) ) {
			return $link;
		}

		return '';
	}

	/**
	 * Show a free line's unit price as the struck-through original price,
	 * the discounted price and the discount badge.
	 *
	 * @param string $price     Price HTML.
	 * @param array  $cart_item Cart item.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function cart_item_price( $price, $cart_item ) {
		if ( ! is_array( $cart_item ) || ! salemint_bogo_is_free_cart_item( $cart_item ) ) {
			return $price;
		}

		return $this->get_price_html( $cart_item, 1 );
	}

	/**
	 * Show a free line's subtotal as the struck-through original subtotal,
	 * the discounted subtotal and the discount badge.
	 *
	 * @param string $subtotal  Subtotal HTML.
	 * @param array  $cart_item Cart item.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function cart_item_subtotal( $subtotal, $cart_item ) {
		if ( ! is_array( $cart_item ) || ! salemint_bogo_is_free_cart_item( $cart_item ) ) {
			return $subtotal;
		}

		return $this->get_price_html( $cart_item, max( 1, absint( $cart_item['quantity'] ) ) );
	}

	/**
	 * Render the free line price template.
	 *
	 * @param array $cart_item Free cart item.
	 * @param int   $qty       Quantity the original price is shown for.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function get_price_html( $cart_item, $qty ) {
		$data       = Cart_Engine::normalize_free_data( $cart_item[ Cart_Engine::CART_ITEM_KEY ] );
		$original   = self::get_display_price( $cart_item, $data['original_price'], $qty );
		$price_html = '';

		if ( Rule::DISCOUNT_FREE !== $data['discount_type'] && isset( $cart_item['data'] ) && $cart_item['data'] instanceof \WC_Product ) {
			$price_html = wc_price( self::get_display_price( $cart_item, (float) $cart_item['data']->get_price(), $qty ) );
		}

		ob_start();

		salemint_bogo_get_template(
			'cart/free-item-price.php',
			array(
				'cart_item'           => $cart_item,
				'original_price_html' => $original > 0 ? wc_price( $original ) : '',
				'price_html'          => $price_html,
				'label'               => self::get_label( $cart_item ),
			)
		);

		return (string) ob_get_clean();
	}

	/**
	 * Get a price for display, following the cart's tax display setting.
	 *
	 * @param array $cart_item Free cart item.
	 * @param float $price     Unit price.
	 * @param int   $qty       Quantity.
	 *
	 * @since 1.0.0
	 *
	 * @return float
	 */
	public static function get_display_price( $cart_item, $price, $qty ) {
		if ( ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof \WC_Product ) {
			return $price * $qty;
		}

		$args = array(
			'price' => $price,
			'qty'   => $qty,
		);
		$cart = function_exists( 'WC' ) && WC() ? WC()->cart : null;

		return $cart && $cart->display_prices_including_tax()
			? wc_get_price_including_tax( $cart_item['data'], $args )
			: wc_get_price_excluding_tax( $cart_item['data'], $args );
	}

	/**
	 * Get a free line's badge text: "Free" or "50% off".
	 *
	 * Also used for the Cart and Checkout blocks (`Store_API`).
	 *
	 * @param array $cart_item Free cart item.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_label( $cart_item ) {
		$data  = Cart_Engine::normalize_free_data( isset( $cart_item[ Cart_Engine::CART_ITEM_KEY ] ) ? $cart_item[ Cart_Engine::CART_ITEM_KEY ] : array() );
		$label = __( 'Free', 'salemint-buy-one-get-one-for-woocommerce' );

		if ( Rule::DISCOUNT_PERCENT === $data['discount_type'] ) {
			$label = sprintf(
				/* translators: %s: percentage, e.g. 50 or 12.5. */
				__( '%s%% off', 'salemint-buy-one-get-one-for-woocommerce' ),
				Rule::format_percent( $data['discount_value'] )
			);
		}

		/**
		 * Filter the discount badge text of a free cart line.
		 *
		 * Pro sets the label of its own discount types here.
		 *
		 * @since 1.0.0
		 *
		 * @param string $label     Badge text.
		 * @param array  $cart_item Free cart item.
		 */
		return (string) apply_filters( 'salemint_bogo_free_item_label', $label, $cart_item );
	}
}
