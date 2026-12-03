<?php
/**
 * Order items: carries free cart lines into the order (spec 10).
 *
 * @package SaleMint\BOGO
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * Class Order_Items
 *
 * At checkout (classic and Store API), a free cart line becomes an order
 * line item with hidden `_salemint_bogo_*` meta and a visible "Offer" meta
 * line, and the order gets `_salemint_bogo_has_free_items`. Everything is
 * stored through the WC CRUD, so it works with HPOS. Stock, cancellations
 * and refunds are left to WooCommerce: the free line is an ordinary line
 * item priced at $0 or the discounted price.
 */
class Order_Items {

	/**
	 * Order item meta: `yes` on a free line.
	 *
	 * @since 1.0.0
	 */
	const META_FREE = '_salemint_bogo_free';

	/**
	 * Order item meta: ID of the product whose rule earned the free line.
	 *
	 * @since 1.0.0
	 */
	const META_RULE_PRODUCT_ID = '_salemint_bogo_rule_product_id';

	/**
	 * Order item meta: unit price before the discount.
	 *
	 * @since 1.0.0
	 */
	const META_ORIGINAL_PRICE = '_salemint_bogo_original_price';

	/**
	 * Order item meta: discount type.
	 *
	 * @since 1.0.0
	 */
	const META_DISCOUNT_TYPE = '_salemint_bogo_discount_type';

	/**
	 * Order item meta: discount value.
	 *
	 * @since 1.0.0
	 */
	const META_DISCOUNT_VALUE = '_salemint_bogo_discount_value';

	/**
	 * Order meta: `yes` when the order has a free line.
	 *
	 * @since 1.0.0
	 */
	const ORDER_META_HAS_FREE_ITEMS = '_salemint_bogo_has_free_items';

	/**
	 * Order_Items constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'create_order_line_item' ), 10, 4 );

		// Recount before the order is saved: a resumed or draft order keeps its old order meta.
		add_action( 'woocommerce_checkout_create_order', array( $this, 'sync_order_flag' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $this, 'sync_order_flag' ) );

		add_action( 'woocommerce_checkout_order_created', array( $this, 'order_created' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'order_created' ) );

		add_filter( 'woocommerce_order_again_cart_item_data', array( $this, 'order_again_cart_item_data' ), 10, 2 );
	}

	/**
	 * Hidden meta keys of a free order line.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function get_hidden_meta_keys() {
		return array(
			self::META_FREE,
			self::META_RULE_PRODUCT_ID,
			self::META_ORIGINAL_PRICE,
			self::META_DISCOUNT_TYPE,
			self::META_DISCOUNT_VALUE,
		);
	}

	/**
	 * Copy a free cart line's data into its order line item.
	 *
	 * @param \WC_Order_Item_Product $item          Order line item.
	 * @param string                 $cart_item_key Cart item key.
	 * @param array                  $values        Cart item.
	 * @param \WC_Order              $order         Order.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function create_order_line_item( $item, $cart_item_key, $values, $order ) {
		if ( ! $item instanceof \WC_Order_Item_Product || ! is_array( $values ) || ! salemint_bogo_is_free_cart_item( $values ) ) {
			return;
		}

		$data = Cart_Engine::normalize_free_data( $values[ Cart_Engine::CART_ITEM_KEY ] );

		$item->add_meta_data( self::META_FREE, 'yes', true );
		$item->add_meta_data( self::META_RULE_PRODUCT_ID, $data['rule_product_id'], true );
		$item->add_meta_data( self::META_ORIGINAL_PRICE, $data['original_price'], true );
		$item->add_meta_data( self::META_DISCOUNT_TYPE, $data['discount_type'], true );
		$item->add_meta_data( self::META_DISCOUNT_VALUE, $data['discount_value'], true );

		try {
			$offer = self::get_offer_text( $values, $data );
		} catch ( \Throwable $e ) {
			// The free line still goes into the order at its cart price.
			$offer = '';

			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Could not build the offer text of a free order line: ' . $e->getMessage(), array( 'source' => Cart_Engine::LOG_SOURCE ) );
			}
		}

		if ( '' !== $offer ) {
			// Visible meta: the label is stored in the language of the checkout.
			$item->add_meta_data( __( 'Offer', 'salemint-buy-one-get-one-for-woocommerce' ), $offer, true );
		}

		if ( $order instanceof \WC_Order ) {
			$order->update_meta_data( self::ORDER_META_HAS_FREE_ITEMS, 'yes' );
		}
	}

	/**
	 * Build the visible "Offer" text of a free line: "Buy 2, get 1 free!".
	 *
	 * The buy and free quantities come from the rule of the trigger line,
	 * the discount from the free line itself.
	 *
	 * @param array $values Free cart item.
	 * @param array $data   Normalized `salemint_bogo_free` data.
	 *
	 * @since 1.0.0
	 *
	 * @return string Plain text, empty for none.
	 */
	public static function get_offer_text( $values, $data ) {
		$rule = self::get_trigger_rule( $data );

		if ( $rule ) {
			$text = Offer_Message::get_message(
				Offer_Message::TEMPLATE_SIMPLE,
				array(
					'buy_qty'        => isset( $rule['buy_qty'] ) ? $rule['buy_qty'] : 1,
					'free_qty'       => isset( $rule['free_qty'] ) ? $rule['free_qty'] : 1,
					'discount_type'  => $data['discount_type'],
					'discount_value' => $data['discount_value'],
				)
			);

			// get_message() escapes for HTML; order meta is plain text that WC escapes on output.
			$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		} else {
			$text = Frontend\Cart::get_label( $values );
		}

		/**
		 * Filter the visible "Offer" text stored on a free order line.
		 *
		 * Return an empty string to store no "Offer" meta.
		 *
		 * @since 1.0.0
		 *
		 * @param string     $text   Plain text, e.g. "Buy 2, get 1 free!".
		 * @param array      $values Free cart item.
		 * @param array|null $rule   Rule of the trigger line, or null when it has none.
		 */
		return trim( (string) apply_filters( 'salemint_bogo_order_item_offer_text', $text, $values, $rule ) );
	}

	/**
	 * Get the rule that earned a free line: the trigger line's, or the rule
	 * product's when the trigger line is gone.
	 *
	 * @param array $data Normalized `salemint_bogo_free` data.
	 *
	 * @since 1.0.0
	 *
	 * @return array|null
	 */
	private static function get_trigger_rule( $data ) {
		$cart    = function_exists( 'WC' ) && WC() && WC()->cart instanceof \WC_Cart ? WC()->cart : null;
		$trigger = $cart && '' !== $data['trigger_key'] ? $cart->get_cart_item( $data['trigger_key'] ) : array();
		$product = isset( $trigger['data'] ) && $trigger['data'] instanceof \WC_Product ? $trigger['data'] : null;

		if ( ! $product && $data['rule_product_id'] ) {
			$product = wc_get_product( $data['rule_product_id'] );
		}

		return $product instanceof \WC_Product ? Rule::for_product( $product ) : null;
	}

	/**
	 * Set or clear the order's `_salemint_bogo_has_free_items` meta from its
	 * line items, before the checkout saves it.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function sync_order_flag( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		if ( self::order_has_free_items( $order ) ) {
			$order->update_meta_data( self::ORDER_META_HAS_FREE_ITEMS, 'yes' );
		} else {
			$order->delete_meta_data( self::ORDER_META_HAS_FREE_ITEMS );
		}
	}

	/**
	 * Fire `salemint_bogo_order_free_items_recorded` once checkout has
	 * created an order with free lines.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function order_created( $order ) {
		if ( ! $order instanceof \WC_Order || 'yes' !== $order->get_meta( self::ORDER_META_HAS_FREE_ITEMS ) ) {
			return;
		}

		/**
		 * Fires after checkout records an order's free lines.
		 *
		 * Fires once per checkout attempt, so a retried payment of the same
		 * order fires it again: key any counts by order ID.
		 *
		 * @since 1.0.0
		 *
		 * @param \WC_Order $order Order.
		 */
		do_action( 'salemint_bogo_order_free_items_recorded', $order );
	}

	/**
	 * Whether an order has a free line.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function order_has_free_items( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return false;
		}

		foreach ( $order->get_items() as $item ) {
			if ( salemint_bogo_is_free_order_item( $item ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get a free order line's normalized BOGO data.
	 *
	 * @param \WC_Order_Item_Product $item Free order line.
	 *
	 * @since 1.0.0
	 *
	 * @return array Same shape as `Cart_Engine::normalize_free_data()`, with an empty `trigger_key`.
	 */
	public static function get_item_data( $item ) {
		return Cart_Engine::normalize_free_data(
			array(
				'rule_product_id' => $item->get_meta( self::META_RULE_PRODUCT_ID ),
				'discount_type'   => $item->get_meta( self::META_DISCOUNT_TYPE ),
				'discount_value'  => $item->get_meta( self::META_DISCOUNT_VALUE ),
				'original_price'  => $item->get_meta( self::META_ORIGINAL_PRICE ),
			)
		);
	}

	/**
	 * Get the badge text of a free order line: "Free item" or "BOGO item: 50% off".
	 *
	 * @param \WC_Order_Item_Product $item Free order line.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_badge_label( $item ) {
		$data = self::get_item_data( $item );

		if ( Rule::DISCOUNT_FREE === $data['discount_type'] ) {
			$label = __( 'Free item', 'salemint-buy-one-get-one-for-woocommerce' );
		} elseif ( Rule::DISCOUNT_PERCENT === $data['discount_type'] ) {
			$label = sprintf(
				/* translators: %s: percentage, e.g. 50 or 12.5. */
				__( 'BOGO item: %s%% off', 'salemint-buy-one-get-one-for-woocommerce' ),
				Rule::format_percent( $data['discount_value'] )
			);
		} else {
			$label = __( 'BOGO item', 'salemint-buy-one-get-one-for-woocommerce' );
		}

		/**
		 * Filter the admin badge text of a free order line.
		 *
		 * Pro sets the label of its own discount types here.
		 *
		 * @since 1.0.0
		 *
		 * @param string                 $label Badge text.
		 * @param \WC_Order_Item_Product $item  Free order line.
		 */
		return (string) apply_filters( 'salemint_bogo_order_item_badge', $label, $item );
	}

	/**
	 * Mark a free order line as a free cart line when the customer orders
	 * again, so it never comes back as a paid line.
	 *
	 * The cart engine's next sync keeps it if the cart still earns it, at
	 * the current offer's quantity and discount, and removes it otherwise.
	 *
	 * @param array                  $cart_item_data Cart item data.
	 * @param \WC_Order_Item_Product $item           Order line item.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function order_again_cart_item_data( $cart_item_data, $item ) {
		if ( ! salemint_bogo_is_free_order_item( $item ) ) {
			return $cart_item_data;
		}

		$cart_item_data = is_array( $cart_item_data ) ? $cart_item_data : array();

		$cart_item_data[ Cart_Engine::CART_ITEM_KEY ] = self::get_item_data( $item );

		return $cart_item_data;
	}
}
