<?php
/**
 * BOGO rule resolver.
 *
 * @package SaleMint\BOGO
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * Class Rule
 *
 * Single place that turns the global options and a product's own BOGO
 * meta into the effective rule for that product. Cart code must read the
 * rule through `Rule::for_product()`, never from options or meta directly.
 */
class Rule {

	/**
	 * Option: master switch (`yes|no`).
	 *
	 * @since 1.0.0
	 */
	const OPTION_ENABLED = 'salemint_bogo_enabled';

	/**
	 * Option: global buy quantity.
	 *
	 * @since 1.0.0
	 */
	const OPTION_BUY_QTY = 'salemint_bogo_buy_qty';

	/**
	 * Option: global free quantity.
	 *
	 * @since 1.0.0
	 */
	const OPTION_FREE_QTY = 'salemint_bogo_free_qty';

	/**
	 * Option: global discount type (`free|percent`).
	 *
	 * @since 1.0.0
	 */
	const OPTION_DISCOUNT_TYPE = 'salemint_bogo_discount_type';

	/**
	 * Option: global discount value (percent off for `percent`).
	 *
	 * @since 1.0.0
	 */
	const OPTION_DISCOUNT_VALUE = 'salemint_bogo_discount_value';

	/**
	 * Option: block coupons while a free item is in the cart (`yes|no`).
	 *
	 * @since 1.0.0
	 */
	const OPTION_BLOCK_COUPONS = 'salemint_bogo_block_coupons';

	/**
	 * Option: coupon codes that may still stack with a free item (array, lowercase).
	 *
	 * @since 1.0.0
	 */
	const OPTION_ALLOWED_COUPONS = 'salemint_bogo_allowed_coupons';

	/**
	 * Option: show the offer message on product pages (`yes|no`).
	 *
	 * @since 1.0.0
	 */
	const OPTION_MESSAGE_ENABLED = 'salemint_bogo_message_enabled';

	/**
	 * Option: offer message template (`simple|gift|badge|minimal`).
	 *
	 * @since 1.0.0
	 */
	const OPTION_MESSAGE_TEMPLATE = 'salemint_bogo_message_template';

	/**
	 * Option: where the offer message shows
	 * (`before_add_to_cart|after_add_to_cart|below_price`).
	 *
	 * @since 1.0.0
	 */
	const OPTION_MESSAGE_POSITION = 'salemint_bogo_message_position';

	/**
	 * Product meta: offer message (`global|hidden`, or a template key).
	 *
	 * @since 1.0.0
	 */
	const META_MESSAGE = '_salemint_bogo_message';

	/**
	 * Product meta: per-product enable flag (`yes|no`).
	 *
	 * @since 1.0.0
	 */
	const META_ENABLED = '_salemint_bogo_enabled';

	/**
	 * Product meta: quantity source (`global|custom`).
	 *
	 * @since 1.0.0
	 */
	const META_QTY_SOURCE = '_salemint_bogo_qty_source';

	/**
	 * Product meta: custom buy quantity.
	 *
	 * @since 1.0.0
	 */
	const META_BUY_QTY = '_salemint_bogo_buy_qty';

	/**
	 * Product meta: custom free quantity.
	 *
	 * @since 1.0.0
	 */
	const META_FREE_QTY = '_salemint_bogo_free_qty';

	/**
	 * Product meta: free item source (`same|other`).
	 *
	 * @since 1.0.0
	 */
	const META_FREE_TYPE = '_salemint_bogo_free_type';

	/**
	 * Product meta: ID of the different free product or variation.
	 *
	 * @since 1.0.0
	 */
	const META_FREE_PRODUCT_ID = '_salemint_bogo_free_product_id';

	/**
	 * Product meta: discount type (`global|free|percent`).
	 *
	 * @since 1.0.0
	 */
	const META_DISCOUNT_TYPE = '_salemint_bogo_discount_type';

	/**
	 * Product meta: discount value (percent off for `percent`).
	 *
	 * @since 1.0.0
	 */
	const META_DISCOUNT_VALUE = '_salemint_bogo_discount_value';

	/**
	 * Product meta: first day of the offer (`Y-m-d`, empty for none).
	 *
	 * @since 1.0.0
	 */
	const META_START_DATE = '_salemint_bogo_start_date';

	/**
	 * Product meta: last day of the offer (`Y-m-d`, empty for none).
	 *
	 * @since 1.0.0
	 */
	const META_END_DATE = '_salemint_bogo_end_date';

	/**
	 * Schedule status: no start date in the future and no end date in the past.
	 *
	 * @since 1.0.0
	 */
	const SCHEDULE_RUNNING = 'running';

	/**
	 * Schedule status: the start date is still to come.
	 *
	 * @since 1.0.0
	 */
	const SCHEDULE_SCHEDULED = 'scheduled';

	/**
	 * Schedule status: the end date has passed.
	 *
	 * @since 1.0.0
	 */
	const SCHEDULE_ENDED = 'ended';

	/**
	 * Product discount type: use the global discount.
	 *
	 * @since 1.0.0
	 */
	const DISCOUNT_GLOBAL = 'global';

	/**
	 * Discount type: the free item costs nothing.
	 *
	 * @since 1.0.0
	 */
	const DISCOUNT_FREE = 'free';

	/**
	 * Discount type: the free item is a percentage off.
	 *
	 * @since 1.0.0
	 */
	const DISCOUNT_PERCENT = 'percent';

	/**
	 * Free type: another unit of the trigger product.
	 *
	 * @since 1.0.0
	 */
	const FREE_TYPE_SAME = 'same';

	/**
	 * Free type: one chosen different product.
	 *
	 * @since 1.0.0
	 */
	const FREE_TYPE_OTHER = 'other';

	/**
	 * Product types that can be given away as a different free product.
	 *
	 * A variable parent is not allowed: the free item must be one exact
	 * variation.
	 *
	 * @since 1.0.0
	 */
	const FREE_PRODUCT_TYPES = array( 'simple', 'variation' );

	/**
	 * Default buy and free quantity.
	 *
	 * @since 1.0.0
	 */
	const DEFAULT_QTY = 1;

	/**
	 * Product types that can carry a BOGO offer.
	 *
	 * Grouped and external products can't be added to the cart as one line.
	 *
	 * @since 1.0.0
	 */
	const SUPPORTED_TYPES = array( 'simple', 'variable' );

	/**
	 * Whether BOGO offers are switched on store-wide.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$enabled = 'yes' === get_option( self::OPTION_ENABLED, 'no' );

		/**
		 * Filter the BOGO master switch.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $enabled Whether BOGO offers are enabled.
		 */
		return (bool) apply_filters( 'salemint_bogo_enabled', $enabled );
	}

	/**
	 * Get the global Buy/Free quantities.
	 *
	 * @since 1.0.0
	 *
	 * @return array {
	 *     @type int $buy_qty  Units the customer must buy.
	 *     @type int $free_qty Units the customer gets free.
	 * }
	 */
	public static function get_global() {
		return array(
			'buy_qty'  => self::to_qty( get_option( self::OPTION_BUY_QTY, self::DEFAULT_QTY ) ),
			'free_qty' => self::to_qty( get_option( self::OPTION_FREE_QTY, self::DEFAULT_QTY ) ),
		);
	}

	/**
	 * Get the global discount as stored.
	 *
	 * The type is returned even when it can't be applied (for example a
	 * Pro type while Pro is inactive); check it with `get_discount()`.
	 *
	 * @since 1.0.0
	 *
	 * @return array {
	 *     @type string $discount_type  Stored discount type, `free` by default.
	 *     @type float  $discount_value Percent off for `percent`, `0` for `free`.
	 * }
	 */
	public static function get_global_discount() {
		return self::read_discount(
			get_option( self::OPTION_DISCOUNT_TYPE, self::DISCOUNT_FREE ),
			get_option( self::OPTION_DISCOUNT_VALUE, '' )
		);
	}

	/**
	 * Get the discount types the free item can use.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Labels keyed by type.
	 */
	public static function get_discount_types() {
		$types = array(
			self::DISCOUNT_FREE    => __( 'Free', 'salemint-buy-one-get-one-for-woocommerce' ),
			self::DISCOUNT_PERCENT => __( 'Percentage off', 'salemint-buy-one-get-one-for-woocommerce' ),
		);

		/**
		 * Filter the discount types the free item can use.
		 *
		 * Pro adds `fixed_price` and `fixed_amount`, and prices them through
		 * the `salemint_bogo_free_item_price` filter. A stored type missing
		 * from this list switches the offer off.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $types Labels keyed by type.
		 */
		$types = apply_filters( 'salemint_bogo_discount_types', $types );

		$types = is_array( $types ) ? $types : array();

		// `global` is a product setting, never a discount type of its own.
		unset( $types[ self::DISCOUNT_GLOBAL ] );

		return $types;
	}

	/**
	 * Whether a discount type is registered.
	 *
	 * @param mixed $type Discount type.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_discount_type( $type ) {
		return is_string( $type ) && '' !== $type && array_key_exists( $type, self::get_discount_types() );
	}

	/**
	 * Turn a discount type and value into the discount the cart applies.
	 *
	 * A percentage of 100 is treated as `free`. Returns null when the
	 * discount can't be applied: an unregistered type, or a percentage
	 * outside 1 to 100. The cart then adds no free item, and never falls
	 * back to a fully free one.
	 *
	 * @param mixed $type  Discount type.
	 * @param mixed $value Discount value.
	 *
	 * @since 1.0.0
	 *
	 * @return array|null {
	 *     @type string $discount_type  Discount type.
	 *     @type float  $discount_value Percent off for `percent`, `0` for `free`.
	 * }
	 */
	public static function get_discount( $type, $value ) {
		if ( ! self::is_discount_type( $type ) ) {
			return null;
		}

		if ( self::DISCOUNT_FREE === $type ) {
			return array(
				'discount_type'  => self::DISCOUNT_FREE,
				'discount_value' => 0.0,
			);
		}

		if ( self::DISCOUNT_PERCENT === $type ) {
			if ( ! self::is_valid_percent( $value ) ) {
				return null;
			}

			$percent = (float) $value;

			return array(
				'discount_type'  => $percent >= 100 ? self::DISCOUNT_FREE : self::DISCOUNT_PERCENT,
				'discount_value' => $percent >= 100 ? 0.0 : $percent,
			);
		}

		// A type added by Pro: it reads its own value.
		return array(
			'discount_type'  => $type,
			'discount_value' => is_numeric( $value ) ? (float) $value : 0.0,
		);
	}

	/**
	 * Whether a raw value is a percentage from 1 to 100. Decimals are allowed.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_valid_percent( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}

		if ( ! is_string( $value ) || ! preg_match( '/^\d+(\.\d+)?$/', trim( $value ) ) ) {
			return false;
		}

		$value = (float) $value;

		return $value >= 1 && $value <= 100;
	}

	/**
	 * Format a percentage without trailing zeros: `50`, `12.5`.
	 *
	 * @param float $value    Percentage.
	 * @param bool  $localize Whether to use the store's decimal separator. Leave
	 *                        it off for form field values.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function format_percent( $value, $localize = true ) {
		$formatted = rtrim( rtrim( number_format( (float) $value, 2, '.', '' ), '0' ), '.' );

		return $localize ? str_replace( '.', wc_get_price_decimal_separator(), $formatted ) : $formatted;
	}

	/**
	 * Get the product that holds the BOGO settings for a product.
	 *
	 * Free stores and reads BOGO meta on the parent of a variation only.
	 * Variation-level meta belongs to the Pro plugin.
	 *
	 * @param \WC_Product $product Product or variation.
	 *
	 * @since 1.0.0
	 *
	 * @return \WC_Product|null
	 */
	public static function get_settings_product( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );

			return $parent instanceof \WC_Product ? $parent : null;
		}

		return $product;
	}

	/**
	 * Whether a product's type can carry a BOGO offer.
	 *
	 * A variation is checked through its parent.
	 *
	 * @param \WC_Product $product Product or variation.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_supported_type( $product ) {
		$source_product = self::get_settings_product( $product );

		if ( ! $source_product ) {
			return false;
		}

		/**
		 * Filter the product types that can carry a BOGO offer.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $types Product types.
		 */
		$types = (array) apply_filters( 'salemint_bogo_supported_product_types', self::SUPPORTED_TYPES );

		return $source_product->is_type( $types );
	}

	/**
	 * Get a product's stored BOGO settings, ignoring the master switch.
	 *
	 * Used for admin display. Returns null when the product has not opted in
	 * or its type can't carry an offer.
	 *
	 * @param \WC_Product $product Product or variation.
	 *
	 * @since 1.0.0
	 *
	 * @return array|null {
	 *     @type string $qty_source      `global` or `custom`.
	 *     @type int    $buy_qty         Effective buy quantity.
	 *     @type int    $free_qty        Effective free quantity.
	 *     @type string $free_type       `same` or `other`.
	 *     @type int    $free_product_id Stored free product ID for `other`, `0` for `same`.
	 *                                   Not checked for availability.
	 *     @type string $discount_source `global` or `product`.
	 *     @type string $discount_type   Stored discount type (100% reads as `free`). May be
	 *                                   one that can't be applied: check it with `get_discount()`.
	 *     @type float  $discount_value  Percent off for `percent`, `0` for `free`.
	 *     @type \DateTimeImmutable|null $start 00:00:00 on the first day in the store timezone,
	 *                                          null for no start date.
	 *     @type \DateTimeImmutable|null $end   23:59:59 on the last day in the store timezone,
	 *                                          null for no end date.
	 * }
	 */
	public static function get_product_settings( $product ) {
		$source_product = self::get_settings_product( $product );

		if ( ! $source_product || ! self::is_supported_type( $source_product ) || 'yes' !== $source_product->get_meta( self::META_ENABLED ) ) {
			return null;
		}

		$settings = array_merge(
			array( 'qty_source' => 'global' ),
			self::get_global()
		);

		if ( 'custom' === $source_product->get_meta( self::META_QTY_SOURCE ) ) {
			$buy_qty  = self::to_qty( $source_product->get_meta( self::META_BUY_QTY ), 0 );
			$free_qty = self::to_qty( $source_product->get_meta( self::META_FREE_QTY ), 0 );

			// Global values fill any gap the product leaves.
			$settings['qty_source'] = 'custom';
			$settings['buy_qty']    = $buy_qty ? $buy_qty : $settings['buy_qty'];
			$settings['free_qty']   = $free_qty ? $free_qty : $settings['free_qty'];
		}

		$settings['free_type']       = self::FREE_TYPE_SAME;
		$settings['free_product_id'] = 0;

		if ( self::FREE_TYPE_OTHER === $source_product->get_meta( self::META_FREE_TYPE ) ) {
			$settings['free_type']       = self::FREE_TYPE_OTHER;
			$settings['free_product_id'] = absint( $source_product->get_meta( self::META_FREE_PRODUCT_ID ) );
		}

		$discount_type = (string) $source_product->get_meta( self::META_DISCOUNT_TYPE );

		if ( '' === $discount_type || self::DISCOUNT_GLOBAL === $discount_type ) {
			$settings['discount_source'] = 'global';
			$discount                    = self::get_global_discount();
		} else {
			$settings['discount_source'] = 'product';
			$discount                    = self::read_discount( $discount_type, $source_product->get_meta( self::META_DISCOUNT_VALUE ) );
		}

		$settings          = array_merge( $settings, $discount );
		$settings['start'] = self::parse_date( $source_product->get_meta( self::META_START_DATE ) );
		$settings['end']   = self::parse_date( $source_product->get_meta( self::META_END_DATE ), true );

		return $settings;
	}

	/**
	 * Turn a stored `Y-m-d` date into a moment in the store timezone.
	 *
	 * @param mixed $value  Stored date.
	 * @param bool  $is_end Whether it is an end date: 23:59:59 instead of 00:00:00.
	 *
	 * @since 1.0.0
	 *
	 * @return \DateTimeImmutable|null Null when empty or not a real `Y-m-d` date.
	 */
	public static function parse_date( $value, $is_end = false ) {
		if ( ! self::is_valid_date( $value ) ) {
			return null;
		}

		$datetime = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', trim( $value ) . ( $is_end ? ' 23:59:59' : ' 00:00:00' ), wp_timezone() );

		return $datetime instanceof \DateTimeImmutable ? $datetime : null;
	}

	/**
	 * Whether a raw value is a real calendar date written as `Y-m-d`.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $value ), $parts ) ) {
			return false;
		}

		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	/**
	 * Where a rule is in its schedule right now.
	 *
	 * Boundaries are inclusive and compared to the second: the offer runs
	 * from 00:00:00 on the start date to 23:59:59 on the end date, store time.
	 *
	 * @param array                   $rule Rule or product settings with `start` and `end`.
	 * @param \DateTimeInterface|null $now  Moment to check, the current time by default.
	 *
	 * @since 1.0.0
	 *
	 * @return string `running`, `scheduled` or `ended`.
	 */
	public static function get_schedule_status( $rule, $now = null ) {
		$now = $now instanceof \DateTimeInterface ? $now : current_datetime();

		if ( ! empty( $rule['start'] ) && $rule['start'] instanceof \DateTimeInterface && $now->getTimestamp() < $rule['start']->getTimestamp() ) {
			return self::SCHEDULE_SCHEDULED;
		}

		if ( ! empty( $rule['end'] ) && $rule['end'] instanceof \DateTimeInterface && $now->getTimestamp() > $rule['end']->getTimestamp() ) {
			return self::SCHEDULE_ENDED;
		}

		return self::SCHEDULE_RUNNING;
	}

	/**
	 * Whether a rule's offer is running right now.
	 *
	 * Checked on every read, so no cron is needed to switch an offer on or off.
	 *
	 * @param array            $rule    Rule from `for_product()`, or product settings.
	 * @param \WC_Product|null $product Product the rule is for.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_active_now( $rule, $product = null ) {
		$active = is_array( $rule ) && self::SCHEDULE_RUNNING === self::get_schedule_status( $rule );

		/**
		 * Filter whether a rule's offer is running right now.
		 *
		 * Pro narrows the window here (weekdays, time of day).
		 *
		 * @since 1.0.0
		 *
		 * @param bool             $active  Whether the offer is within its start and end dates.
		 * @param array            $rule    Rule.
		 * @param \WC_Product|null $product Product the rule is for.
		 */
		return (bool) apply_filters( 'salemint_bogo_rule_is_active', $active, $rule, $product );
	}

	/**
	 * Read a stored discount, keeping a type that can't be applied.
	 *
	 * @param mixed $type  Stored type.
	 * @param mixed $value Stored value.
	 *
	 * @since 1.0.0
	 *
	 * @return array `discount_type`, `discount_value`.
	 */
	private static function read_discount( $type, $value ) {
		$discount = self::get_discount( $type, $value );

		if ( $discount ) {
			return $discount;
		}

		return array(
			'discount_type'  => is_scalar( $type ) ? (string) $type : '',
			'discount_value' => is_numeric( $value ) ? (float) $value : 0.0,
		);
	}

	/**
	 * Get the effective BOGO rule for a product.
	 *
	 * Returns null when BOGO is switched off store-wide, the product has
	 * not opted in, its discount can't be applied (an unregistered type
	 * such as a Pro type while Pro is inactive), or the offer is outside
	 * its schedule (`is_active_now()`). When the different free product is no longer available,
	 * the rule keeps `free_type` `other` with `free_product_id` `0`, which
	 * means no free item: the trigger product sells normally.
	 *
	 * @param \WC_Product $product Product or variation.
	 *
	 * @since 1.0.0
	 *
	 * @return array|null {
	 *     @type bool   $enabled         Always true when an array is returned.
	 *     @type int    $product_id      ID of the product that holds the settings.
	 *     @type string $qty_source      `global` or `custom`.
	 *     @type int    $buy_qty         Units the customer must buy.
	 *     @type int    $free_qty        Units the customer gets free.
	 *     @type string $free_type       `same` or `other`.
	 *     @type int    $free_product_id Free product or variation ID for `other`. Always `0`
	 *                                   for `same`: the cart uses the trigger line's own product.
	 *     @type string $discount_source `global` or `product`.
	 *     @type string $discount_type   `free`, `percent`, or a type Pro registers.
	 *     @type float  $discount_value  Percent off for `percent`, `0` for `free`.
	 *     @type \DateTimeImmutable|null $start First moment of the offer in the store timezone, or null.
	 *     @type \DateTimeImmutable|null $end   Last moment of the offer in the store timezone, or null.
	 * }
	 */
	public static function for_product( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		$rule = null;

		if ( self::is_enabled() ) {
			$settings = self::get_product_settings( $product );

			if ( $settings && self::get_discount( $settings['discount_type'], $settings['discount_value'] ) ) {
				if ( self::FREE_TYPE_OTHER === $settings['free_type'] && ! self::is_free_product_available( wc_get_product( $settings['free_product_id'] ) ) ) {
					$settings['free_product_id'] = 0;
				}

				$rule = array_merge(
					array(
						'enabled'    => true,
						'product_id' => self::get_settings_product( $product )->get_id(),
					),
					$settings
				);

				if ( ! self::is_active_now( $rule, $product ) ) {
					$rule = null;
				}
			}
		}

		/**
		 * Filter the effective BOGO rule for a product.
		 *
		 * Runs last, so Pro can add category, variation and condition layers
		 * or return null to switch the offer off.
		 *
		 * @since 1.0.0
		 *
		 * @param array|null  $rule    Effective rule, or null when no offer applies.
		 * @param \WC_Product $product Product or variation the rule is for.
		 */
		$rule = apply_filters( 'salemint_bogo_product_rule', $rule, $product );

		return is_array( $rule ) ? $rule : null;
	}

	/**
	 * Whether a product's type can be chosen as the different free product.
	 *
	 * @param mixed $product Product, or anything else.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_free_product_type( $product ) {
		return $product instanceof \WC_Product && $product->is_type( self::FREE_PRODUCT_TYPES );
	}

	/**
	 * Whether a product can be given away as a free item right now.
	 *
	 * It must be a simple product or a variation, published (a variation's
	 * parent too) and purchasable. Stock is not checked here: the cart
	 * handles stock-outs.
	 *
	 * @param mixed $product Product, or anything else.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_free_product_available( $product ) {
		if ( ! self::is_free_product_type( $product ) || 'publish' !== $product->get_status() || ! $product->is_purchasable() ) {
			return false;
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );

			if ( ! $parent instanceof \WC_Product || 'publish' !== $parent->get_status() ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get the product or variation ID to give away for a trigger cart line.
	 *
	 * Same mode returns the trigger line's own variation (or product) ID;
	 * different mode returns the rule's free product. The result is checked
	 * for availability after the filter runs, so `0` means no free item.
	 *
	 * @param array $rule              Rule from `for_product()`.
	 * @param array $trigger_cart_item Cart item of the paid trigger line.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public static function get_free_product_id( $rule, $trigger_cart_item ) {
		$id = 0;

		if ( isset( $rule['free_type'] ) && self::FREE_TYPE_OTHER === $rule['free_type'] ) {
			$id = isset( $rule['free_product_id'] ) ? absint( $rule['free_product_id'] ) : 0;
		} elseif ( ! empty( $trigger_cart_item['variation_id'] ) ) {
			$id = absint( $trigger_cart_item['variation_id'] );
		} elseif ( ! empty( $trigger_cart_item['product_id'] ) ) {
			$id = absint( $trigger_cart_item['product_id'] );
		}

		/**
		 * Filter the product or variation given away for a trigger cart line.
		 *
		 * Pro uses it for per-variation free products and customer choice.
		 *
		 * @since 1.0.0
		 *
		 * @param int   $id                Free product or variation ID, `0` for none.
		 * @param array $trigger_cart_item Cart item of the paid trigger line.
		 * @param array $rule              Rule from `Rule::for_product()`.
		 */
		$id = absint( apply_filters( 'salemint_bogo_free_product_id', $id, $trigger_cart_item, $rule ) );

		return $id && self::is_free_product_available( wc_get_product( $id ) ) ? $id : 0;
	}

	/**
	 * Whether a raw value is a whole number of 1 or more.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_valid_qty( $value ) {
		if ( is_int( $value ) ) {
			return $value >= 1;
		}

		if ( ! is_string( $value ) ) {
			return false;
		}

		$value = trim( $value );

		return '' !== $value && ctype_digit( $value ) && (int) $value >= 1;
	}

	/**
	 * Cast a stored value to a quantity, falling back when it is invalid.
	 *
	 * @param mixed $value    Stored value.
	 * @param int   $fallback Value used when $value is not a valid quantity.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	private static function to_qty( $value, $fallback = self::DEFAULT_QTY ) {
		return self::is_valid_qty( is_numeric( $value ) ? (string) $value : $value ) ? (int) $value : $fallback;
	}
}
