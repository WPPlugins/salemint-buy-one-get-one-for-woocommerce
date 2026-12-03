<?php
/**
 * Admin order screen: free line badge and refund warning (spec 10).
 *
 * @package SaleMint\BOGO\Admin
 */

namespace SaleMint\BOGO\Admin;

use SaleMint\BOGO\Order_Items;

defined( 'ABSPATH' ) || exit;

/**
 * Class Order
 *
 * Works on both the HPOS and the legacy order edit screen, which share
 * WooCommerce's order items meta box. The plugin never re-runs BOGO on an
 * order edited in admin: free lines keep their saved price.
 */
class Order {

	/**
	 * Style handle of the order screen stylesheet.
	 *
	 * @since 1.0.0
	 */
	const STYLE_HANDLE = 'salemint-bogo-admin-order';

	/**
	 * Order constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hidden_order_itemmeta' ) );
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'after_order_itemmeta' ), 10, 2 );

		// Inside the line items table, so it shows with the refund quantity inputs (see refund_warning()).
		add_action( 'woocommerce_admin_order_items_after_line_items', array( $this, 'refund_warning' ) );
	}

	/**
	 * Hide the plugin's underscore meta on the admin order screen, which
	 * lists underscore meta that isn't in this list.
	 *
	 * @param string[] $keys Hidden meta keys.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function hidden_order_itemmeta( $keys ) {
		return array_merge( (array) $keys, Order_Items::get_hidden_meta_keys() );
	}

	/**
	 * Show the "Free item" badge and the original price under a free line's meta.
	 *
	 * @param int            $item_id Order item ID.
	 * @param \WC_Order_Item $item    Order item.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function after_order_itemmeta( $item_id, $item ) {
		if ( ! salemint_bogo_is_free_order_item( $item ) ) {
			return;
		}

		$data  = Order_Items::get_item_data( $item );
		$order = $item->get_order();

		wp_enqueue_style( self::STYLE_HANDLE );

		salemint_bogo_get_template(
			'admin/order-item-badge.php',
			array(
				'item'                => $item,
				'label'               => Order_Items::get_badge_label( $item ),
				'original_price_html' => $data['original_price'] > 0
					? wc_price( $data['original_price'], array( 'currency' => $order instanceof \WC_Order ? $order->get_currency() : '' ) )
					: '',
			)
		);
	}

	/**
	 * Print the refund warning row when an order has free lines whose
	 * trigger product is in the order too.
	 *
	 * The row's content sits in a `div.refund`, which WooCommerce shows and
	 * hides with the refund quantity inputs, so it appears only in the
	 * refund UI. The plugin never changes a refund itself.
	 *
	 * @param int $order_id Order ID.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function refund_warning( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order || ! self::needs_refund_warning( $order ) ) {
			return;
		}

		salemint_bogo_get_template( 'admin/order-refund-warning.php', array( 'order' => $order ) );
	}

	/**
	 * Whether an order has a free line earned by a paid line in it.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function needs_refund_warning( $order ) {
		$paid = array();
		$rule = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}

			if ( salemint_bogo_is_free_order_item( $item ) ) {
				$rule[] = Order_Items::get_item_data( $item )['rule_product_id'];
			} else {
				// A variation line's product ID is its parent's, which holds the rule.
				$paid[] = absint( $item->get_product_id() );
			}
		}

		$show = (bool) array_intersect( $rule, $paid );

		/**
		 * Filter whether the admin refund UI warns about free items.
		 *
		 * @since 1.0.0
		 *
		 * @param bool      $show  Whether to show the warning.
		 * @param \WC_Order $order Order.
		 */
		return (bool) apply_filters( 'salemint_bogo_show_refund_warning', $show, $order );
	}
}
