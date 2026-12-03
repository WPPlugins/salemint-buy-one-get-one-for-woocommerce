<?php
/**
 * Cart engine: keeps the cart's free lines in sync with the BOGO rules.
 *
 * @package SaleMint\BOGO
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * Class Cart_Engine
 *
 * On every cart calculation the engine counts the paid units of each
 * product with an active rule, works out the free units they earn, and
 * adds, updates or removes the free lines so they match. Free lines carry
 * the `salemint_bogo_free` cart item data, which keeps them apart from the
 * paid lines of the same product.
 */
class Cart_Engine {

	/**
	 * Cart item data key that marks a free line.
	 *
	 * @since 1.0.0
	 */
	const CART_ITEM_KEY = 'salemint_bogo_free';

	/**
	 * Logger source.
	 *
	 * @since 1.0.0
	 */
	const LOG_SOURCE = 'salemint-bogo';

	/**
	 * Session key holding the stock shortages already told to the customer.
	 *
	 * @since 1.0.0
	 */
	const SESSION_STOCK_NOTICES = 'salemint_bogo_stock_notices';

	/**
	 * Discount type: the free line costs nothing.
	 *
	 * @since 1.0.0
	 */
	const DISCOUNT_FREE = Rule::DISCOUNT_FREE;

	/**
	 * Discount type: the free line is a percentage off.
	 *
	 * @since 1.0.0
	 */
	const DISCOUNT_PERCENT = Rule::DISCOUNT_PERCENT;

	/**
	 * Whether a sync is running. Adding a line fires another cart
	 * calculation, which must not start a second sync.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	private static $syncing = false;

	/**
	 * Prices seen and set on free line product objects, so a recalculation
	 * doesn't take the price the engine set as the original price.
	 *
	 * @since 1.0.0
	 *
	 * @var \WeakMap
	 */
	private $prices;

	/**
	 * Match keys of free lines the customer just removed and the engine is
	 * putting back. They get the removal notice, not the "added" notice.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	private $restoring = array();

	/**
	 * Cart_Engine constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		$this->prices = new \WeakMap();

		add_action( 'woocommerce_before_calculate_totals', array( $this, 'before_calculate_totals' ), 20 );
		add_action( 'woocommerce_cart_item_removed', array( $this, 'cart_item_removed' ), 10, 2 );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( $this, 'cart_item_quantity_updated' ), 10, 4 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'check_cart_items' ) );
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'get_cart_item_from_session' ), 10, 2 );
	}

	/**
	 * Sync the free lines before WooCommerce calculates the cart totals.
	 *
	 * Runs at priority 20, after most price plugins, so the original price
	 * of a free line includes their changes.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function before_calculate_totals( $cart ) {
		$this->sync( $cart );
	}

	/**
	 * Resync when the customer removes a line.
	 *
	 * Removing a paid line removes its free line in the same request. A
	 * removed free line is put back with a notice, unless the
	 * `salemint_bogo_can_remove_free_item` filter allows removing it.
	 *
	 * @param string   $cart_item_key Removed cart item key.
	 * @param \WC_Cart $cart          Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function cart_item_removed( $cart_item_key, $cart ) {
		if ( self::$syncing || ! $cart instanceof \WC_Cart ) {
			return;
		}

		$removed   = $cart->get_removed_cart_contents();
		$cart_item = isset( $removed[ $cart_item_key ] ) ? $removed[ $cart_item_key ] : array();

		if ( salemint_bogo_is_free_cart_item( $cart_item ) && ! self::can_remove_free_item( $cart_item, $cart_item_key ) ) {
			// No "Undo" for a line that comes straight back.
			unset( $removed[ $cart_item_key ] );
			$cart->set_removed_cart_contents( $removed );

			$this->restoring[ $this->get_match_key( $cart_item ) ] = true;

			$this->add_notice( __( "Free items are part of your offer and can't be removed.", 'salemint-buy-one-get-one-for-woocommerce' ), 'notice' );
		}

		$changed = $this->sync( $cart );

		$this->restoring = array();

		// Re-adding a line calculated the totals while the sync was running, before the free price was set.
		if ( $changed ) {
			$cart->calculate_totals();
		}
	}

	/**
	 * Resync when a line's quantity changes.
	 *
	 * A changed paid quantity updates its free line at once, and a forced
	 * change to a free line is put back to the earned quantity.
	 *
	 * @param string   $cart_item_key Cart item key.
	 * @param int      $quantity      New quantity.
	 * @param int      $old_quantity  Old quantity.
	 * @param \WC_Cart $cart          Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function cart_item_quantity_updated( $cart_item_key, $quantity, $old_quantity, $cart ) {
		if ( self::$syncing ) {
			return;
		}

		$this->sync( $cart );
	}

	/**
	 * Check the free lines again before checkout, so a tampered cart can't
	 * check out more free units than it earned.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function check_cart_items() {
		$cart = function_exists( 'WC' ) && WC() ? WC()->cart : null;

		if ( $cart instanceof \WC_Cart && $this->sync( $cart ) ) {
			$cart->calculate_totals();
		}
	}

	/**
	 * Restore the free line data when the cart loads from the session.
	 *
	 * @param array $cart_item Cart item built from the session.
	 * @param array $values    Stored cart item values.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_cart_item_from_session( $cart_item, $values ) {
		if ( is_array( $values ) && array_key_exists( self::CART_ITEM_KEY, $values ) ) {
			$cart_item[ self::CART_ITEM_KEY ] = self::normalize_free_data( $values[ self::CART_ITEM_KEY ] );
		}

		return $cart_item;
	}

	/**
	 * Make the cart's free lines match the free units the paid lines earn.
	 *
	 * If anything goes wrong, the affected free lines are removed and the
	 * error is logged: the customer never gets a free item they didn't
	 * earn, and the paid lines are left alone.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether any free line was added, changed or removed.
	 */
	public function sync( $cart ) {
		if ( self::$syncing || ! $cart instanceof \WC_Cart ) {
			return false;
		}

		self::$syncing = true;

		try {
			$changed = $this->run_sync( $cart );
		} catch ( \Throwable $e ) {
			$this->log( 'Cart sync failed: ' . $e->getMessage() );

			$changed = $this->remove_free_lines( $cart );
		} finally {
			self::$syncing = false;
		}

		return $changed;
	}

	/**
	 * Whether the customer may remove a free line.
	 *
	 * @param array  $cart_item     Free cart item.
	 * @param string $cart_item_key Cart item key.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function can_remove_free_item( $cart_item, $cart_item_key ) {
		/**
		 * Filter whether the customer may remove a free line.
		 *
		 * @since 1.0.0
		 *
		 * @param bool   $can_remove    Whether the line can be removed. Default false.
		 * @param array  $cart_item     Free cart item.
		 * @param string $cart_item_key Cart item key.
		 */
		return (bool) apply_filters( 'salemint_bogo_can_remove_free_item', false, $cart_item, $cart_item_key );
	}

	/**
	 * Clean stored free line data into its expected shape.
	 *
	 * @param mixed $data Stored data.
	 *
	 * @since 1.0.0
	 *
	 * @return array {
	 *     @type int    $rule_product_id ID of the product holding the rule.
	 *     @type string $trigger_key     Cart key of the main trigger line.
	 *     @type string $discount_type   `free`, `percent`, or a type Pro registers.
	 *     @type float  $discount_value  Discount value, `0` for `free`.
	 *     @type float  $original_price  Free product's price before the discount.
	 * }
	 */
	public static function normalize_free_data( $data ) {
		$data = is_array( $data ) ? $data : array();

		$discount_type = isset( $data['discount_type'] ) && is_string( $data['discount_type'] ) ? sanitize_key( $data['discount_type'] ) : '';

		return array(
			'rule_product_id' => isset( $data['rule_product_id'] ) ? absint( $data['rule_product_id'] ) : 0,
			'trigger_key'     => isset( $data['trigger_key'] ) && is_scalar( $data['trigger_key'] ) ? (string) $data['trigger_key'] : '',
			// The sync rewrites this from the rule, and prices an unknown type at full price.
			'discount_type'   => '' !== $discount_type ? $discount_type : self::DISCOUNT_FREE,
			'discount_value'  => isset( $data['discount_value'] ) && is_numeric( $data['discount_value'] ) ? (float) $data['discount_value'] : 0.0,
			'original_price'  => isset( $data['original_price'] ) && is_numeric( $data['original_price'] ) ? (float) $data['original_price'] : 0.0,
		);
	}

	/**
	 * Plan the free lines, then add, update and remove lines to match.
	 *
	 * Then, with a free line in the cart, coupons that can't be combined
	 * with it are removed (spec 07). When the `salemint_bogo_prefer_coupon`
	 * filter lets such a coupon win, no free line is planned instead.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether any free line or coupon changed.
	 */
	private function run_sync( $cart ) {
		$withhold = Coupon_Guard::withholds_free_items( $cart );
		$plan     = $withhold ? array() : $this->plan( $cart );
		$changed  = false;
		$removed  = false;

		// Existing free lines: keep one per planned line, remove the rest.
		$existing = array();
		$remove   = array();

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( ! salemint_bogo_is_free_cart_item( $cart_item ) ) {
				continue;
			}

			$match = $this->get_match_key( $cart_item );

			if ( ! isset( $plan[ $match ] ) || $plan[ $match ]['qty'] < 1 || isset( $existing[ $match ] ) ) {
				$remove[] = $cart_item_key;
				continue;
			}

			$existing[ $match ] = $cart_item_key;
		}

		// Remove first, so stale lines don't hold stock the new lines need.
		foreach ( $remove as $cart_item_key ) {
			$cart_item = $cart->get_cart_item( $cart_item_key );

			if ( $this->remove_line( $cart, $cart_item_key ) ) {
				$changed = true;
				$removed = true;

				if ( ! $withhold ) {
					$this->ended_notice( $cart_item );
				}
			}
		}

		if ( $withhold && $removed ) {
			Coupon_Guard::withheld_notice( $cart );
		}

		foreach ( $plan as $match => $line ) {
			if ( $line['qty'] < 1 ) {
				continue;
			}

			if ( isset( $existing[ $match ] ) ) {
				$changed = $this->update_line( $cart, $existing[ $match ], $line ) || $changed;
			} else {
				$changed = $this->add_line( $cart, $line ) || $changed;
			}
		}

		$this->stock_notices( $plan );
		$this->apply_prices( $cart, $plan );

		// The free item wins: a coupon applied first, or forced past the validity check, goes.
		$changed = Coupon_Guard::remove_blocked_coupons( $cart ) || $changed;

		return $changed;
	}

	/**
	 * Work out the free lines the cart should have.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return array Planned lines keyed by match key (`rule_product_id:free_product_id`).
	 */
	private function plan( $cart ) {
		$cart_items = $cart->get_cart();
		$plan       = array();

		foreach ( $this->get_trigger_groups( $cart ) as $group ) {
			try {
				$this->plan_group( $group, $cart_items, $plan );
			} catch ( \Throwable $e ) {
				$rule_product_id = is_array( $group ) && isset( $group['rule_product_id'] ) ? absint( $group['rule_product_id'] ) : 0;

				$this->log( sprintf( 'Cart sync failed for the rule of product #%d: %s', $rule_product_id, $e->getMessage() ) );

				// Lines that aren't planned are removed, so drop what this group planned so far.
				foreach ( $plan as $match => $line ) {
					if ( $line['rule_product_id'] === $rule_product_id ) {
						unset( $plan[ $match ] );
					}
				}
			}
		}

		// Cap each line at the free product's stock, counting the paid units in the cart.
		$held = $this->get_paid_stock_quantities( $cart_items );

		foreach ( $plan as $match => $line ) {
			$product  = wc_get_product( $line['free_product_id'] );
			$stock_id = $product->get_stock_managed_by_id();
			$qty      = $this->get_available_qty( $product, $line['earned'], isset( $held[ $stock_id ] ) ? $held[ $stock_id ] : 0 );

			$plan[ $match ]['product'] = $product;
			$plan[ $match ]['qty']     = $qty;

			$held[ $stock_id ] = ( isset( $held[ $stock_id ] ) ? $held[ $stock_id ] : 0 ) + $qty;
		}

		return $plan;
	}

	/**
	 * Get the groups of paid lines the engine counts, one per rule product.
	 *
	 * @param \WC_Cart $cart Cart.
	 *
	 * @since 1.0.0
	 *
	 * @return array[] Groups: `rule`, `rule_product_id`, `trigger_keys`.
	 */
	private function get_trigger_groups( $cart ) {
		$groups = array();

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( salemint_bogo_is_free_cart_item( $cart_item ) || ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof \WC_Product ) {
				continue;
			}

			$rule = Rule::for_product( $cart_item['data'] );

			if ( ! $rule ) {
				continue;
			}

			$rule_product_id = absint( $rule['product_id'] );

			if ( ! isset( $groups[ $rule_product_id ] ) ) {
				$groups[ $rule_product_id ] = array(
					'rule'            => $rule,
					'rule_product_id' => $rule_product_id,
					'trigger_keys'    => array(),
				);
			}

			$groups[ $rule_product_id ]['trigger_keys'][] = $cart_item_key;
		}

		/**
		 * Filter the groups of paid lines the cart engine counts.
		 *
		 * Free builds one group per rule product. Pro merges, splits or
		 * drops groups.
		 *
		 * @since 1.0.0
		 *
		 * @param array[]  $groups Groups: `rule`, `rule_product_id`, `trigger_keys`.
		 * @param \WC_Cart $cart   Cart.
		 */
		$groups = apply_filters( 'salemint_bogo_trigger_groups', array_values( $groups ), $cart );

		return is_array( $groups ) ? $groups : array();
	}

	/**
	 * Plan the free lines one trigger group earns.
	 *
	 * Free units are assigned to the trigger lines in order (cheapest first)
	 * up to each line's quantity; any left over go to the first line. Each
	 * assignment gives away the free product `Rule::get_free_product_id()`
	 * returns for that line, and assignments of the same product merge.
	 *
	 * @param array $group      Trigger group.
	 * @param array $cart_items Cart contents.
	 * @param array $plan       Planned lines, added to in place.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function plan_group( $group, $cart_items, &$plan ) {
		if ( ! is_array( $group ) || empty( $group['rule'] ) || ! is_array( $group['rule'] ) || empty( $group['trigger_keys'] ) ) {
			return;
		}

		$rule     = $group['rule'];
		$discount = self::get_rule_discount( $rule );

		// A discount type that can't be applied gives nothing away, never a fully free item.
		if ( ! $discount ) {
			return;
		}

		$rule            = array_merge( $rule, $discount );
		$rule_product_id = absint( $group['rule_product_id'] );
		$trigger_keys    = array();
		$trigger_units   = 0;

		foreach ( (array) $group['trigger_keys'] as $cart_item_key ) {
			if ( isset( $cart_items[ $cart_item_key ] ) && ! salemint_bogo_is_free_cart_item( $cart_items[ $cart_item_key ] ) && ! in_array( $cart_item_key, $trigger_keys, true ) ) {
				$trigger_keys[] = $cart_item_key;
				$trigger_units += max( 0, (int) $cart_items[ $cart_item_key ]['quantity'] );
			}
		}

		$buy_qty  = isset( $rule['buy_qty'] ) ? max( 1, absint( $rule['buy_qty'] ) ) : 1;
		$free_qty = isset( $rule['free_qty'] ) ? absint( $rule['free_qty'] ) : 0;
		$earned   = intdiv( $trigger_units, $buy_qty ) * $free_qty;

		/**
		 * Filter the free units a trigger group earns.
		 *
		 * Pro uses it for caps and tiers.
		 *
		 * @since 1.0.0
		 *
		 * @param int   $earned        Free units: floor( trigger units / buy qty ) * free qty.
		 * @param int   $trigger_units Paid units in the group.
		 * @param array $rule          Rule from `Rule::for_product()`.
		 */
		$earned = max( 0, (int) apply_filters( 'salemint_bogo_earned_free_qty', $earned, $trigger_units, $rule ) );

		if ( ! $earned || ! $trigger_keys ) {
			return;
		}

		$trigger_keys = $this->order_trigger_keys( $trigger_keys, $group, $cart_items );
		$assigned     = array();
		$left         = $earned;

		foreach ( $trigger_keys as $cart_item_key ) {
			$take = min( $left, max( 0, (int) $cart_items[ $cart_item_key ]['quantity'] ) );

			if ( $take > 0 ) {
				$assigned[ $cart_item_key ] = $take;
				$left                      -= $take;
			}

			if ( ! $left ) {
				break;
			}
		}

		if ( $left > 0 ) {
			$first              = reset( $trigger_keys );
			$assigned[ $first ] = ( isset( $assigned[ $first ] ) ? $assigned[ $first ] : 0 ) + $left;
		}

		foreach ( $assigned as $cart_item_key => $qty ) {
			$free_product_id = Rule::get_free_product_id( $rule, $cart_items[ $cart_item_key ] );

			if ( ! $free_product_id ) {
				continue;
			}

			$match = $rule_product_id . ':' . $free_product_id;

			if ( isset( $plan[ $match ] ) ) {
				$plan[ $match ]['earned'] += $qty;
				continue;
			}

			$plan[ $match ] = array(
				'rule'            => $rule,
				'rule_product_id' => $rule_product_id,
				'free_product_id' => $free_product_id,
				'earned'          => $qty,
				'trigger_key'     => $cart_item_key,
				'trigger_item'    => $cart_items[ $cart_item_key ],
			);
		}
	}

	/**
	 * Get the discount a rule applies, or null when it can't be applied.
	 *
	 * A rule without discount keys (for example one Pro builds through the
	 * `salemint_bogo_product_rule` filter) is fully free.
	 *
	 * @param array $rule Rule.
	 *
	 * @since 1.0.0
	 *
	 * @return array|null `discount_type`, `discount_value`.
	 */
	private static function get_rule_discount( $rule ) {
		return Rule::get_discount(
			isset( $rule['discount_type'] ) ? $rule['discount_type'] : Rule::DISCOUNT_FREE,
			isset( $rule['discount_value'] ) ? $rule['discount_value'] : 0
		);
	}

	/**
	 * Order a group's trigger lines, cheapest first.
	 *
	 * @param string[] $trigger_keys Cart keys of the group's paid lines.
	 * @param array    $group        Trigger group.
	 * @param array    $cart_items   Cart contents.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	private function order_trigger_keys( $trigger_keys, $group, $cart_items ) {
		$sorted = $trigger_keys;

		// usort() is stable in PHP 8, so lines with the same price keep their cart order.
		usort(
			$sorted,
			function ( $a, $b ) use ( $cart_items ) {
				return (float) $cart_items[ $a ]['data']->get_price() <=> (float) $cart_items[ $b ]['data']->get_price();
			}
		);

		/**
		 * Filter the order the cart engine uses a group's trigger lines in
		 * when it picks which product the free line copies.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $sorted Cart keys, cheapest line first.
		 * @param array    $group  Trigger group.
		 */
		$ordered = (array) apply_filters( 'salemint_bogo_trigger_line_order', $sorted, $group );

		// Only the group's own lines, and none left out.
		$ordered = array_values( array_intersect( array_unique( $ordered ), $trigger_keys ) );

		return array_merge( $ordered, array_values( array_diff( $sorted, $ordered ) ) );
	}

	/**
	 * Count the paid units in the cart per stock-managing product ID.
	 *
	 * @param array $cart_items Cart contents.
	 *
	 * @since 1.0.0
	 *
	 * @return int[]
	 */
	private function get_paid_stock_quantities( $cart_items ) {
		$held = array();

		foreach ( $cart_items as $cart_item ) {
			if ( salemint_bogo_is_free_cart_item( $cart_item ) || ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof \WC_Product ) {
				continue;
			}

			$stock_id          = $cart_item['data']->get_stock_managed_by_id();
			$held[ $stock_id ] = ( isset( $held[ $stock_id ] ) ? $held[ $stock_id ] : 0 ) + max( 0, (int) $cart_item['quantity'] );
		}

		return $held;
	}

	/**
	 * How many free units of a product can be added, the same way
	 * WooCommerce checks stock when adding to the cart.
	 *
	 * @param \WC_Product $product Free product.
	 * @param int         $wanted  Earned free units.
	 * @param int         $held    Units of the same stock already in the cart.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	private function get_available_qty( $product, $wanted, $held ) {
		if ( ! $product->is_in_stock() ) {
			return 0;
		}

		if ( ! $product->managing_stock() || $product->backorders_allowed() ) {
			return $wanted;
		}

		return max( 0, min( $wanted, (int) $product->get_stock_quantity() - $held ) );
	}

	/**
	 * Add a planned free line.
	 *
	 * @param \WC_Cart $cart Cart.
	 * @param array    $line Planned line.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether the line was added.
	 */
	private function add_line( $cart, $line ) {
		$product      = $line['product'];
		$is_variation = $product->is_type( 'variation' );
		$variation_id = $is_variation ? $product->get_id() : 0;
		$variation    = array();

		if ( $is_variation ) {
			$trigger = $line['trigger_item'];

			// Same product: copy the trigger line's chosen attributes, which fill any "Any …" attribute.
			$variation = isset( $trigger['variation_id'] ) && absint( $trigger['variation_id'] ) === $variation_id && ! empty( $trigger['variation'] )
				? (array) $trigger['variation']
				: wc_get_product_variation_attributes( $variation_id );
		}

		$cart_item_key = $cart->add_to_cart(
			$is_variation ? $product->get_parent_id() : $product->get_id(),
			$line['qty'],
			$variation_id,
			$variation,
			array( self::CART_ITEM_KEY => $this->build_free_data( $line ) )
		);

		if ( ! $cart_item_key ) {
			return false;
		}

		$cart_item = $cart->get_cart_item( $cart_item_key );

		/**
		 * Fires after the cart engine adds a free line.
		 *
		 * @since 1.0.0
		 *
		 * @param string $cart_item_key Cart item key.
		 * @param array  $cart_item     Cart item.
		 */
		do_action( 'salemint_bogo_free_item_added', $cart_item_key, $cart_item );

		if ( empty( $this->restoring[ $this->get_match_key( $cart_item ) ] ) ) {
			$message = sprintf(
				/* translators: 1: free quantity, 2: product name. */
				__( 'You got %1$s × %2$s free!', 'salemint-buy-one-get-one-for-woocommerce' ),
				$line['qty'],
				esc_html( $product->get_name() )
			);

			/**
			 * Filter the notice shown when a free item is added to the cart.
			 *
			 * @since 1.0.0
			 *
			 * @param string      $message Notice text.
			 * @param int         $qty     Free quantity.
			 * @param \WC_Product $product Free product.
			 */
			$this->add_notice( (string) apply_filters( 'salemint_bogo_added_notice', $message, $line['qty'], $product ) );
		}

		return true;
	}

	/**
	 * Bring an existing free line in line with its plan.
	 *
	 * @param \WC_Cart $cart          Cart.
	 * @param string   $cart_item_key Free line's cart item key.
	 * @param array    $line          Planned line.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether the quantity changed.
	 */
	private function update_line( $cart, $cart_item_key, $line ) {
		$contents = $cart->get_cart_contents();
		$current  = self::normalize_free_data( $contents[ $cart_item_key ][ self::CART_ITEM_KEY ] );
		$data     = $this->build_free_data( $line );

		// The original price is kept up to date by apply_prices().
		$data['original_price'] = $current['original_price'];

		if ( $current !== $contents[ $cart_item_key ][ self::CART_ITEM_KEY ] || $current !== $data ) {
			$contents[ $cart_item_key ][ self::CART_ITEM_KEY ] = $data;
			$cart->set_cart_contents( $contents );
		}

		if ( (int) $contents[ $cart_item_key ]['quantity'] === $line['qty'] ) {
			return false;
		}

		$cart->set_quantity( $cart_item_key, $line['qty'], false );

		/**
		 * Fires after the cart engine changes a free line's quantity.
		 *
		 * @since 1.0.0
		 *
		 * @param string $cart_item_key Cart item key.
		 * @param array  $cart_item     Cart item.
		 */
		do_action( 'salemint_bogo_free_item_updated', $cart_item_key, $cart->get_cart_item( $cart_item_key ) );

		$this->add_notice(
			sprintf(
				/* translators: 1: free quantity, 2: product name. */
				__( 'You now get %1$s × %2$s free.', 'salemint-buy-one-get-one-for-woocommerce' ),
				$line['qty'],
				esc_html( $line['product']->get_name() )
			)
		);

		return true;
	}

	/**
	 * Remove a free line without leaving an "Undo" entry behind.
	 *
	 * @param \WC_Cart $cart          Cart.
	 * @param string   $cart_item_key Free line's cart item key.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether the line was removed.
	 */
	private function remove_line( $cart, $cart_item_key ) {
		$cart_item = $cart->get_cart_item( $cart_item_key );

		if ( ! $cart_item || ! $cart->remove_cart_item( $cart_item_key ) ) {
			return false;
		}

		$removed = $cart->get_removed_cart_contents();
		unset( $removed[ $cart_item_key ] );
		$cart->set_removed_cart_contents( $removed );

		/**
		 * Fires after the cart engine removes a free line.
		 *
		 * @since 1.0.0
		 *
		 * @param string $cart_item_key Cart item key.
		 * @param array  $cart_item     Cart item as it was before removal.
		 */
		do_action( 'salemint_bogo_free_item_removed', $cart_item_key, $cart_item );

		return true;
	}

	/**
	 * Remove free lines, all of them or those of one rule product.
	 *
	 * Used when a sync fails. Each removal is tried on its own.
	 *
	 * @param \WC_Cart $cart            Cart.
	 * @param int|null $rule_product_id Rule product ID, or null for all.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether any line was removed.
	 */
	private function remove_free_lines( $cart, $rule_product_id = null ) {
		$changed = false;

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( ! salemint_bogo_is_free_cart_item( $cart_item ) ) {
				continue;
			}

			$data = self::normalize_free_data( $cart_item[ self::CART_ITEM_KEY ] );

			if ( null !== $rule_product_id && $data['rule_product_id'] !== $rule_product_id ) {
				continue;
			}

			try {
				$changed = $this->remove_line( $cart, $cart_item_key ) || $changed;
			} catch ( \Throwable $e ) {
				$this->log( 'Could not remove free cart line ' . $cart_item_key . ': ' . $e->getMessage() );
			}
		}

		return $changed;
	}

	/**
	 * Set each free line's price from its original price and discount.
	 *
	 * The original price is the free product's price as the cart sees it
	 * when the engine runs, so it includes a sale price and changes other
	 * plugins make at a lower priority.
	 *
	 * @param \WC_Cart $cart Cart.
	 * @param array    $plan Planned lines, keyed by match key.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function apply_prices( $cart, $plan ) {
		$contents = $cart->get_cart_contents();
		$dirty    = false;

		foreach ( $contents as $cart_item_key => $cart_item ) {
			if ( ! salemint_bogo_is_free_cart_item( $cart_item ) || ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof \WC_Product ) {
				continue;
			}

			$product = $cart_item['data'];
			$current = (float) $product->get_price();
			$known   = isset( $this->prices[ $product ] ) ? $this->prices[ $product ] : null;

			// A price still equal to the one set last time is ours; anything else is a new original price.
			$original = $known && $current === $known['set'] ? $known['original'] : $current;
			$match    = $this->get_match_key( $cart_item );
			$rule     = isset( $plan[ $match ]['rule'] ) ? $plan[ $match ]['rule'] : null;
			$data     = self::normalize_free_data( $cart_item[ self::CART_ITEM_KEY ] );

			$data['original_price'] = $original;

			$cart_item[ self::CART_ITEM_KEY ] = $data;

			$price = self::get_free_item_price( $original, $cart_item, $rule );

			$product->set_price( $price );

			$this->prices[ $product ] = array(
				'original' => $original,
				'set'      => $price,
			);

			if ( $contents[ $cart_item_key ][ self::CART_ITEM_KEY ] !== $data ) {
				$contents[ $cart_item_key ][ self::CART_ITEM_KEY ] = $data;

				$dirty = true;
			}
		}

		if ( $dirty ) {
			$cart->set_cart_contents( $contents );
		}
	}

	/**
	 * Work out a free line's unit price from its original price and discount.
	 *
	 * `free` costs 0 and `percent` takes the percentage off, rounded to the
	 * store's price decimals. The price is in the same tax basis as the
	 * product's stored price, so WooCommerce taxes the reduced line as
	 * usual. Any other type keeps the original price unless the
	 * `salemint_bogo_free_item_price` filter sets one.
	 *
	 * @param float      $original_price Unit price before the discount.
	 * @param array      $cart_item      Free cart item, with its `salemint_bogo_free` data.
	 * @param array|null $rule           Rule the line belongs to.
	 *
	 * @since 1.0.0
	 *
	 * @return float
	 */
	public static function get_free_item_price( $original_price, $cart_item, $rule ) {
		$original_price = max( 0.0, (float) $original_price );
		$data           = self::normalize_free_data( isset( $cart_item[ self::CART_ITEM_KEY ] ) ? $cart_item[ self::CART_ITEM_KEY ] : array() );

		if ( self::DISCOUNT_FREE === $data['discount_type'] ) {
			$price = 0.0;
		} elseif ( self::DISCOUNT_PERCENT === $data['discount_type'] ) {
			$percent = min( 100.0, max( 0.0, $data['discount_value'] ) );
			$price   = round( $original_price * ( 1 - $percent / 100 ), wc_get_price_decimals() );
		} else {
			$price = $original_price;
		}

		/**
		 * Filter a free line's unit price.
		 *
		 * Pro prices its `fixed_price` and `fixed_amount` types here.
		 *
		 * @since 1.0.0
		 *
		 * @param float      $price          Unit price after the discount.
		 * @param float      $original_price Unit price before the discount.
		 * @param array      $cart_item      Free cart item.
		 * @param array|null $rule           Rule the line belongs to.
		 */
		$filtered = apply_filters( 'salemint_bogo_free_item_price', $price, $original_price, $cart_item, $rule );

		// A broken filter result keeps the discount, never a free item.
		return is_numeric( $filtered ) ? max( 0.0, (float) $filtered ) : $price;
	}

	/**
	 * Build the `salemint_bogo_free` data of a planned line.
	 *
	 * @param array $line Planned line.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function build_free_data( $line ) {
		return array(
			'rule_product_id' => $line['rule_product_id'],
			'trigger_key'     => (string) $line['trigger_key'],
			'discount_type'   => (string) $line['rule']['discount_type'],
			'discount_value'  => (float) $line['rule']['discount_value'],
			'original_price'  => (float) $line['product']->get_price(),
		);
	}

	/**
	 * Tell the customer about free items that are out of stock, once per change.
	 *
	 * @param array $plan Planned lines.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function stock_notices( $plan ) {
		$session   = $this->get_session();
		$told      = $session ? (array) $session->get( self::SESSION_STOCK_NOTICES, array() ) : array();
		$shortages = array();

		foreach ( $plan as $match => $line ) {
			if ( $line['qty'] >= $line['earned'] ) {
				continue;
			}

			$shortages[ $match ] = $line['qty'];

			if ( isset( $told[ $match ] ) && $told[ $match ] === $line['qty'] ) {
				continue;
			}

			$name = esc_html( $line['product']->get_name() );

			if ( $line['qty'] < 1 ) {
				$message = sprintf(
					/* translators: %s: product name. */
					__( "The free item %s is out of stock, so it couldn't be added.", 'salemint-buy-one-get-one-for-woocommerce' ),
					$name
				);
			} else {
				$message = sprintf(
					/* translators: 1: free units added, 2: free units earned, 3: product name. */
					__( 'Only %1$s of your %2$s free %3$s could be added, because the rest is out of stock.', 'salemint-buy-one-get-one-for-woocommerce' ),
					$line['qty'],
					$line['earned'],
					$name
				);
			}

			$this->add_notice( $message, 'notice' );
		}

		if ( $session && $told !== $shortages ) {
			$session->set( self::SESSION_STOCK_NOTICES, $shortages );
		}
	}

	/**
	 * Tell the customer a removed free line's offer has ended, when its end
	 * date has passed.
	 *
	 * @param array $cart_item Removed free cart item.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function ended_notice( $cart_item ) {
		if ( ! is_array( $cart_item ) || ! isset( $cart_item[ self::CART_ITEM_KEY ] ) || ! Rule::is_enabled() ) {
			return;
		}

		$data     = self::normalize_free_data( $cart_item[ self::CART_ITEM_KEY ] );
		$product  = $data['rule_product_id'] ? wc_get_product( $data['rule_product_id'] ) : false;
		$settings = $product ? Rule::get_product_settings( $product ) : null;

		if ( ! $settings || Rule::SCHEDULE_ENDED !== Rule::get_schedule_status( $settings ) ) {
			return;
		}

		$this->add_notice(
			sprintf(
				/* translators: %s: product name. */
				__( 'The offer on %s has ended.', 'salemint-buy-one-get-one-for-woocommerce' ),
				esc_html( $product->get_name() )
			),
			'notice'
		);
	}

	/**
	 * Get the key that matches a free line to a planned line.
	 *
	 * @param array $cart_item Free cart item.
	 *
	 * @since 1.0.0
	 *
	 * @return string `rule_product_id:free_product_id`.
	 */
	private function get_match_key( $cart_item ) {
		$data       = self::normalize_free_data( isset( $cart_item[ self::CART_ITEM_KEY ] ) ? $cart_item[ self::CART_ITEM_KEY ] : array() );
		$product_id = ! empty( $cart_item['variation_id'] ) ? absint( $cart_item['variation_id'] ) : absint( isset( $cart_item['product_id'] ) ? $cart_item['product_id'] : 0 );

		return $data['rule_product_id'] . ':' . $product_id;
	}

	/**
	 * Get the customer's WooCommerce session, when there is one.
	 *
	 * @since 1.0.0
	 *
	 * @return \WC_Session|null
	 */
	private function get_session() {
		return function_exists( 'WC' ) && WC() && WC()->session ? WC()->session : null;
	}

	/**
	 * Add a customer notice once, through `Notices` so a Store API request
	 * sends it in the cart response.
	 *
	 * @param string $message Notice text.
	 * @param string $type    Notice type.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function add_notice( $message, $type = 'success' ) {
		Notices::add( $message, $type );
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
	private function log( $message ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( $message, array( 'source' => self::LOG_SOURCE ) );
		}
	}
}
