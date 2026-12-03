<?php
/**
 * Offer message on the single product page.
 *
 * @package SaleMint\BOGO
 */

namespace SaleMint\BOGO;

defined( 'ABSPATH' ) || exit;

/**
 * Class Offer_Message
 *
 * Tells shoppers on the product page that the product has a BOGO offer,
 * e.g. "Buy 2, get 1 free!". The message shows only while the product's
 * rule is active (`Rule::for_product()`) and its free item is in stock.
 * Free has four predefined templates; the text can't be edited.
 *
 * Classic themes get it through the WooCommerce hook for the chosen
 * position. Block themes get it through `render_block` on the add to cart
 * form or product price block; a template with neither shows nothing.
 */
class Offer_Message {

	/**
	 * Template: "Buy 2, get 1 free!".
	 *
	 * @since 1.0.0
	 */
	const TEMPLATE_SIMPLE = 'simple';

	/**
	 * Template: "Buy 2 and get 1 × Product B free!", linking to the free product.
	 *
	 * @since 1.0.0
	 */
	const TEMPLATE_GIFT = 'gift';

	/**
	 * Template: the simple text in a highlighted box.
	 *
	 * @since 1.0.0
	 */
	const TEMPLATE_BADGE = 'badge';

	/**
	 * Template: "BOGO offer: 2+1".
	 *
	 * @since 1.0.0
	 */
	const TEMPLATE_MINIMAL = 'minimal';

	/**
	 * Product message setting: use the global template.
	 *
	 * @since 1.0.0
	 */
	const MESSAGE_GLOBAL = 'global';

	/**
	 * Product message setting: show no message (the offer still applies).
	 *
	 * @since 1.0.0
	 */
	const MESSAGE_HIDDEN = 'hidden';

	/**
	 * Position: above the add to cart form.
	 *
	 * @since 1.0.0
	 */
	const POSITION_BEFORE_ADD_TO_CART = 'before_add_to_cart';

	/**
	 * Position: below the add to cart form.
	 *
	 * @since 1.0.0
	 */
	const POSITION_AFTER_ADD_TO_CART = 'after_add_to_cart';

	/**
	 * Position: below the price.
	 *
	 * @since 1.0.0
	 */
	const POSITION_BELOW_PRICE = 'below_price';

	/**
	 * Handle of the frontend stylesheet registered in `Assets`.
	 *
	 * @since 1.0.0
	 */
	const STYLE_HANDLE = 'salemint-bogo-frontend';

	/**
	 * Template file, relative to `templates/`.
	 *
	 * @since 1.0.0
	 */
	const TEMPLATE_FILE = 'single-product/offer-message.php';

	/**
	 * Blocks the message is placed before or after in block themes.
	 *
	 * @since 1.0.0
	 */
	const ADD_TO_CART_BLOCKS = array( 'woocommerce/add-to-cart-form', 'woocommerce/add-to-cart-with-options' );

	/**
	 * Block the message is placed below for the "Below price" position.
	 *
	 * @since 1.0.0
	 */
	const PRICE_BLOCK = 'woocommerce/product-price';

	/**
	 * IDs of the products whose message has been printed in this request.
	 *
	 * The add to cart form block runs the classic form hooks too, so this
	 * stops a block theme showing the message twice.
	 *
	 * @var bool[]
	 */
	private $rendered = array();

	/**
	 * Offer_Message constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		switch ( self::get_position() ) {
			case self::POSITION_AFTER_ADD_TO_CART:
				add_action( 'woocommerce_after_add_to_cart_form', array( $this, 'output' ) );
				break;

			case self::POSITION_BELOW_PRICE:
				// The price prints at priority 10.
				add_action( 'woocommerce_single_product_summary', array( $this, 'output' ), 11 );
				break;

			default:
				add_action( 'woocommerce_before_add_to_cart_form', array( $this, 'output' ) );
		}

		add_filter( 'render_block', array( $this, 'render_block' ), 10, 3 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ), 20 );
	}

	/**
	 * Get the message templates.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Labels keyed by template.
	 */
	public static function get_templates() {
		$templates = array(
			self::TEMPLATE_SIMPLE  => __( 'Simple', 'salemint-buy-one-get-one-for-woocommerce' ),
			self::TEMPLATE_GIFT    => __( 'Gift', 'salemint-buy-one-get-one-for-woocommerce' ),
			self::TEMPLATE_BADGE   => __( 'Badge', 'salemint-buy-one-get-one-for-woocommerce' ),
			self::TEMPLATE_MINIMAL => __( 'Minimal', 'salemint-buy-one-get-one-for-woocommerce' ),
		);

		/**
		 * Filter the offer message templates.
		 *
		 * Pro adds a "Custom" template here and fills its text through the
		 * `salemint_bogo_offer_message` filter.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $templates Labels keyed by template.
		 */
		$templates = apply_filters( 'salemint_bogo_message_templates', $templates );
		$templates = is_array( $templates ) ? $templates : array();

		// Product settings, never templates of their own.
		unset( $templates[ self::MESSAGE_GLOBAL ], $templates[ self::MESSAGE_HIDDEN ] );

		return $templates;
	}

	/**
	 * Whether a value is a registered template.
	 *
	 * @param mixed $template Template key.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_template( $template ) {
		return is_string( $template ) && '' !== $template && array_key_exists( $template, self::get_templates() );
	}

	/**
	 * Get the positions the message can show at.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Labels keyed by position.
	 */
	public static function get_positions() {
		return array(
			self::POSITION_BEFORE_ADD_TO_CART => __( 'Above add to cart', 'salemint-buy-one-get-one-for-woocommerce' ),
			self::POSITION_AFTER_ADD_TO_CART  => __( 'Below add to cart', 'salemint-buy-one-get-one-for-woocommerce' ),
			self::POSITION_BELOW_PRICE        => __( 'Below price', 'salemint-buy-one-get-one-for-woocommerce' ),
		);
	}

	/**
	 * Whether the offer message shows on product pages.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return 'yes' === get_option( Rule::OPTION_MESSAGE_ENABLED, 'yes' );
	}

	/**
	 * Get the stored position, "Above add to cart" when it isn't a known one.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_position() {
		$position = get_option( Rule::OPTION_MESSAGE_POSITION, self::POSITION_BEFORE_ADD_TO_CART );

		return is_string( $position ) && array_key_exists( $position, self::get_positions() ) ? $position : self::POSITION_BEFORE_ADD_TO_CART;
	}

	/**
	 * Get the global template, "Simple" when the stored one isn't registered
	 * (for example a Pro template while Pro is inactive).
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_global_template() {
		$template = get_option( Rule::OPTION_MESSAGE_TEMPLATE, self::TEMPLATE_SIMPLE );

		return self::is_template( $template ) ? $template : self::TEMPLATE_SIMPLE;
	}

	/**
	 * Get a product's stored message setting.
	 *
	 * A variation reads its parent's setting.
	 *
	 * @param \WC_Product $product Product or variation.
	 *
	 * @since 1.0.0
	 *
	 * @return string `global`, `hidden`, or a template key (possibly no longer registered).
	 */
	public static function get_product_setting( $product ) {
		$source_product = Rule::get_settings_product( $product );
		$setting        = $source_product ? (string) $source_product->get_meta( Rule::META_MESSAGE ) : '';

		return '' === $setting ? self::MESSAGE_GLOBAL : $setting;
	}

	/**
	 * Get the template a product's message uses.
	 *
	 * @param \WC_Product $product Product or variation.
	 *
	 * @since 1.0.0
	 *
	 * @return string Template key, or empty when the product hides its message.
	 */
	public static function get_template_for_product( $product ) {
		$setting = self::get_product_setting( $product );

		if ( self::MESSAGE_HIDDEN === $setting ) {
			return '';
		}

		// `global`, or a template that is no longer registered.
		return self::is_template( $setting ) ? $setting : self::get_global_template();
	}

	/**
	 * Get what a product's message shows, or null when it shows none.
	 *
	 * No message when the message is off store-wide or hidden on the
	 * product, the product has no offer right now (off, not opted in,
	 * scheduled or ended), or the free item can't be given: unavailable or
	 * out of stock.
	 *
	 * @param \WC_Product $product Product the page is for.
	 *
	 * @since 1.0.0
	 *
	 * @return array|null {
	 *     @type array       $rule         Rule from `Rule::for_product()`.
	 *     @type string      $template     Template key.
	 *     @type \WC_Product $free_product Product given away: the product itself in same mode.
	 * }
	 */
	public static function get_offer( $product ) {
		if ( ! $product instanceof \WC_Product || ! self::is_enabled() ) {
			return null;
		}

		$template = self::get_template_for_product( $product );

		if ( '' === $template ) {
			return null;
		}

		$rule = Rule::for_product( $product );

		if ( ! $rule ) {
			return null;
		}

		$free_product = self::get_free_product( $rule, $product );

		if ( ! $free_product ) {
			return null;
		}

		return array(
			'rule'         => $rule,
			'template'     => $template,
			'free_product' => $free_product,
		);
	}

	/**
	 * Get the product a rule gives away, if it is available and in stock.
	 *
	 * @param array       $rule    Rule from `Rule::for_product()`.
	 * @param \WC_Product $product Product the page is for.
	 *
	 * @since 1.0.0
	 *
	 * @return \WC_Product|null
	 */
	private static function get_free_product( $rule, $product ) {
		$free_product = $product;

		if ( isset( $rule['free_type'] ) && Rule::FREE_TYPE_OTHER === $rule['free_type'] ) {
			// The cart asks the same question for a trigger line of this product.
			$free_product_id = Rule::get_free_product_id(
				$rule,
				array(
					'product_id'   => $product->get_id(),
					'variation_id' => 0,
					'quantity'     => isset( $rule['buy_qty'] ) ? absint( $rule['buy_qty'] ) : 1,
				)
			);
			$free_product    = $free_product_id ? wc_get_product( $free_product_id ) : null;
		}

		return $free_product instanceof \WC_Product && $free_product->is_in_stock() ? $free_product : null;
	}

	/**
	 * Build a template's message text, escaped for HTML output.
	 *
	 * @param string $template          Template key. One Free doesn't know gets the simple text.
	 * @param array  $rule              Rule, or sample values: `buy_qty`, `free_qty`,
	 *                                  `discount_type`, `discount_value`.
	 * @param string $free_product_name Name of the free product, for the gift template.
	 * @param string $free_product_url  Link to the free product, empty for none.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_message( $template, $rule, $free_product_name = '', $free_product_url = '' ) {
		$buy     = isset( $rule['buy_qty'] ) ? absint( $rule['buy_qty'] ) : 1;
		$free    = isset( $rule['free_qty'] ) ? absint( $rule['free_qty'] ) : 1;
		$type    = isset( $rule['discount_type'] ) ? $rule['discount_type'] : Rule::DISCOUNT_FREE;
		$percent = Rule::format_percent( isset( $rule['discount_value'] ) ? $rule['discount_value'] : 0 );

		if ( self::TEMPLATE_MINIMAL === $template ) {
			/* translators: 1: units to buy, 2: units given. */
			return sprintf( esc_html__( 'BOGO offer: %1$d+%2$d', 'salemint-buy-one-get-one-for-woocommerce' ), $buy, $free );
		}

		if ( self::TEMPLATE_GIFT === $template ) {
			$name = '' !== $free_product_url
				? sprintf( '<a href="%1$s">%2$s</a>', esc_url( $free_product_url ), esc_html( $free_product_name ) )
				: esc_html( $free_product_name );

			if ( Rule::DISCOUNT_FREE === $type ) {
				/* translators: 1: units to buy, 2: units given, 3: free product name. */
				return sprintf( esc_html( _n( 'Buy %1$d and get %2$d × %3$s free!', 'Buy %1$d and get %2$d × %3$s free!', $free, 'salemint-buy-one-get-one-for-woocommerce' ) ), $buy, $free, $name );
			}

			if ( Rule::DISCOUNT_PERCENT === $type ) {
				/* translators: 1: units to buy, 2: units given, 3: free product name, 4: percentage off, e.g. 50. */
				return sprintf( esc_html( _n( 'Buy %1$d and get %2$d × %3$s at %4$s%% off!', 'Buy %1$d and get %2$d × %3$s at %4$s%% off!', $free, 'salemint-buy-one-get-one-for-woocommerce' ) ), $buy, $free, $name, esc_html( $percent ) );
			}

			/* translators: 1: units to buy, 2: units given, 3: free product name. */
			return sprintf( esc_html( _n( 'Buy %1$d and get %2$d × %3$s at a discount!', 'Buy %1$d and get %2$d × %3$s at a discount!', $free, 'salemint-buy-one-get-one-for-woocommerce' ) ), $buy, $free, $name );
		}

		// Simple, badge, and any template Free doesn't know.
		if ( Rule::DISCOUNT_FREE === $type ) {
			/* translators: 1: units to buy, 2: units given. */
			return sprintf( esc_html( _n( 'Buy %1$d, get %2$d free!', 'Buy %1$d, get %2$d free!', $free, 'salemint-buy-one-get-one-for-woocommerce' ) ), $buy, $free );
		}

		if ( Rule::DISCOUNT_PERCENT === $type ) {
			/* translators: 1: units to buy, 2: units given, 3: percentage off, e.g. 50. */
			return sprintf( esc_html( _n( 'Buy %1$d, get %2$d at %3$s%% off!', 'Buy %1$d, get %2$d at %3$s%% off!', $free, 'salemint-buy-one-get-one-for-woocommerce' ) ), $buy, $free, esc_html( $percent ) );
		}

		/* translators: 1: units to buy, 2: units given. */
		return sprintf( esc_html( _n( 'Buy %1$d, get %2$d at a discount!', 'Buy %1$d, get %2$d at a discount!', $free, 'salemint-buy-one-get-one-for-woocommerce' ) ), $buy, $free );
	}

	/**
	 * Render a product's message.
	 *
	 * @param \WC_Product $product Product the page is for.
	 *
	 * @since 1.0.0
	 *
	 * @return string HTML, empty when the product shows no message.
	 */
	public function get_html( $product ) {
		$offer = self::get_offer( $product );

		if ( ! $offer ) {
			return '';
		}

		$free_product = $offer['free_product'];
		$is_other     = $free_product->get_id() !== $product->get_id();

		ob_start();

		salemint_bogo_get_template(
			self::TEMPLATE_FILE,
			array(
				'product'      => $product,
				'rule'         => $offer['rule'],
				'template'     => $offer['template'],
				'free_product' => $free_product,
				'message'      => self::get_message(
					$offer['template'],
					$offer['rule'],
					wp_strip_all_tags( $free_product->get_name() ),
					$is_other ? (string) $free_product->get_permalink() : ''
				),
			)
		);

		/**
		 * Filter the offer message HTML on the product page.
		 *
		 * Return an empty string to hide it. Pro fills its custom template here.
		 *
		 * @since 1.0.0
		 *
		 * @param string      $html    Message HTML.
		 * @param array       $rule    Rule from `Rule::for_product()`.
		 * @param \WC_Product $product Product the page is for.
		 */
		$html = (string) apply_filters( 'salemint_bogo_offer_message', (string) ob_get_clean(), $offer['rule'], $product );

		if ( '' !== $html ) {
			// Also covers quick-view popups, which load after the page's styles.
			wp_enqueue_style( self::STYLE_HANDLE );
		}

		return $html;
	}

	/**
	 * Print the message for the product of the current WooCommerce hook.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function output() {
		global $product;

		if ( ! $product instanceof \WC_Product || isset( $this->rendered[ $product->get_id() ] ) ) {
			return;
		}

		$html = $this->get_html( $product );

		if ( '' === $html ) {
			return;
		}

		$this->rendered[ $product->get_id() ] = true;

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the template; filtered by salemint_bogo_offer_message.
	}

	/**
	 * Add the message to the add to cart form or price block of a block
	 * theme's single product template.
	 *
	 * Only the page's own product gets it, not related products or
	 * collections on the same page.
	 *
	 * @param string         $block_content Block HTML.
	 * @param array          $block         Parsed block.
	 * @param \WP_Block|null $instance      Block instance.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function render_block( $block_content, $block, $instance = null ) {
		$name     = is_array( $block ) && isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$position = self::get_position();

		if ( self::POSITION_BELOW_PRICE === $position ? self::PRICE_BLOCK !== $name : ! in_array( $name, self::ADD_TO_CART_BLOCKS, true ) ) {
			return $block_content;
		}

		if ( ! is_product() ) {
			return $block_content;
		}

		$page_product_id = absint( get_queried_object_id() );
		$product_id      = is_object( $instance ) && isset( $instance->context['postId'] ) ? absint( $instance->context['postId'] ) : $page_product_id;

		if ( ! $product_id || $product_id !== $page_product_id || isset( $this->rendered[ $product_id ] ) ) {
			return $block_content;
		}

		$html = $this->get_html( wc_get_product( $product_id ) );

		if ( '' === $html ) {
			return $block_content;
		}

		$this->rendered[ $product_id ] = true;

		return self::POSITION_BEFORE_ADD_TO_CART === $position ? $html . $block_content : $block_content . $html;
	}

	/**
	 * Load the message stylesheet on a product page whose product shows a message.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function enqueue_styles() {
		if ( ! is_product() ) {
			return;
		}

		if ( self::get_offer( wc_get_product( get_queried_object_id() ) ) ) {
			wp_enqueue_style( self::STYLE_HANDLE );
		}
	}
}
