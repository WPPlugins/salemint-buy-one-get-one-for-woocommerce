<?php
/**
 * BOGO settings, registered as a WooCommerce > Settings tab.
 *
 * @package SaleMint\BOGO\Admin
 */

namespace SaleMint\BOGO\Admin;

defined( 'ABSPATH' ) || exit;

use SaleMint\BOGO\Coupon_Guard;
use SaleMint\BOGO\Offer_Message;
use SaleMint\BOGO\Rule;

if ( ! class_exists( '\WC_Settings_Page' ) ) {
	return;
}

/**
 * Class Settings
 */
class Settings extends \WC_Settings_Page {

	/**
	 * Field type of the offer message preview row.
	 *
	 * @since 1.0.0
	 */
	const PREVIEW_FIELD = 'salemint_bogo_message_preview';

	/**
	 * Settings constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		$this->id    = 'salemint_bogo';
		$this->label = __( 'BOGO', 'salemint-buy-one-get-one-for-woocommerce' );

		parent::__construct();

		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Rule::OPTION_BUY_QTY, array( $this, 'sanitize_buy_qty' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Rule::OPTION_FREE_QTY, array( $this, 'sanitize_free_qty' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Rule::OPTION_DISCOUNT_TYPE, array( $this, 'sanitize_discount_type' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Rule::OPTION_DISCOUNT_VALUE, array( $this, 'sanitize_discount_value' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Rule::OPTION_ALLOWED_COUPONS, array( $this, 'sanitize_allowed_coupons' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Rule::OPTION_MESSAGE_TEMPLATE, array( $this, 'sanitize_message_template' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Rule::OPTION_MESSAGE_POSITION, array( $this, 'sanitize_message_position' ), 10, 3 );
		add_action( 'woocommerce_admin_field_' . self::PREVIEW_FIELD, array( $this, 'output_message_preview' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Get settings sections for this page.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	protected function get_own_sections() {
		return array(
			'' => __( 'General', 'salemint-buy-one-get-one-for-woocommerce' ),
		);
	}

	/**
	 * Get the fields of the default ("General") section.
	 *
	 * WooCommerce applies the `woocommerce_get_settings_salemint_bogo`
	 * filter to the result.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	protected function get_settings_for_default_section() {
		return $this->get_general_settings();
	}

	/**
	 * Get the "General" section fields.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	protected function get_general_settings() {
		$qty_attributes = array(
			'min'  => '1',
			'step' => '1',
		);

		return array(
			array(
				'title' => __( 'Global BOGO rule', 'salemint-buy-one-get-one-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'The default "Buy X, get Y" rule. It applies to every product that has BOGO enabled and uses global quantities. It never enables BOGO on a product by itself.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'    => 'salemint_bogo_general_options',
			),
			array(
				'title'    => __( 'Enable BOGO offers', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc'     => __( 'Apply BOGO offers in the cart', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'       => Rule::OPTION_ENABLED,
				'type'     => 'checkbox',
				'default'  => 'no',
				'desc_tip' => __( 'When off, no offer applies anywhere, including products with their own quantities. Product settings are kept.', 'salemint-buy-one-get-one-for-woocommerce' ),
			),
			array(
				'title'             => __( 'Buy quantity', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc'              => __( 'Units the customer must buy.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'                => Rule::OPTION_BUY_QTY,
				'type'              => 'number',
				'default'           => (string) Rule::DEFAULT_QTY,
				'class'             => 'salemint-bogo-qty',
				'css'               => 'width: 80px;',
				'custom_attributes' => $qty_attributes,
			),
			array(
				'title'             => __( 'Free quantity', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc'              => __( 'Units the customer gets free.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'                => Rule::OPTION_FREE_QTY,
				'type'              => 'number',
				'default'           => (string) Rule::DEFAULT_QTY,
				'class'             => 'salemint-bogo-qty',
				'css'               => 'width: 80px;',
				'custom_attributes' => $qty_attributes,
			),
			array(
				'title'    => __( 'Free item discount', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc'     => __( 'Give the free units away, or sell them at a percentage off.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'       => Rule::OPTION_DISCOUNT_TYPE,
				'type'     => 'select',
				'default'  => Rule::DISCOUNT_FREE,
				'class'    => 'salemint-bogo-qty salemint-bogo-discount-type',
				'options'  => Rule::get_discount_types(),
				'desc_tip' => true,
			),
			array(
				'title'             => __( 'Discount %', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc'              => __( 'Percentage off the free units, from 1 to 100. 100 makes them free.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'                => Rule::OPTION_DISCOUNT_VALUE,
				'type'              => 'number',
				'default'           => '',
				'class'             => 'salemint-bogo-qty salemint-bogo-discount-value',
				'css'               => 'width: 80px;',
				'custom_attributes' => array(
					'min'  => '1',
					'max'  => '100',
					'step' => 'any',
				),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'salemint_bogo_general_options',
			),
			array(
				'title' => __( 'Coupons', 'salemint-buy-one-get-one-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Stop coupons stacking on top of a free item.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'    => 'salemint_bogo_coupon_options',
			),
			array(
				'title'    => __( 'Block coupons', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc'     => __( 'Block coupons when a BOGO offer is applied', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'       => Rule::OPTION_BLOCK_COUPONS,
				'type'     => 'checkbox',
				'default'  => 'yes',
				'desc_tip' => __( 'While the cart holds a free item, other coupons are rejected, and a coupon applied before the free item was earned is removed.', 'salemint-buy-one-get-one-for-woocommerce' ),
			),
			array(
				'title'             => __( 'Allowed coupons', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc'              => __( 'Coupons that still apply with a free item, such as free shipping codes.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'                => Rule::OPTION_ALLOWED_COUPONS,
				'type'              => 'multiselect',
				'default'           => array(),
				'class'             => 'salemint-bogo-coupon-search',
				'css'               => 'min-width: 350px;',
				'options'           => $this->get_coupon_options(),
				'desc_tip'          => true,
				'custom_attributes' => array(
					'data-placeholder' => __( 'Search for a coupon…', 'salemint-buy-one-get-one-for-woocommerce' ),
				),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'salemint_bogo_coupon_options',
			),
			array(
				'title' => __( 'Offer message', 'salemint-buy-one-get-one-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Tell shoppers on the product page what they get, e.g. "Buy 2, get 1 free!". The message shows only while the offer is running and the free item is in stock. Each product can pick its own template or hide the message in its BOGO tab.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'    => 'salemint_bogo_message_options',
			),
			array(
				'title'   => __( 'Offer message', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc'    => __( 'Show offer message on product pages', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'      => Rule::OPTION_MESSAGE_ENABLED,
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'    => __( 'Template', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc'     => __( 'The numbers and product come from each product\'s offer.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'       => Rule::OPTION_MESSAGE_TEMPLATE,
				'type'     => 'select',
				'default'  => Offer_Message::TEMPLATE_SIMPLE,
				'class'    => 'salemint-bogo-message-field',
				'options'  => Offer_Message::get_templates(),
				'desc_tip' => true,
			),
			array(
				'title'   => __( 'Position', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc'    => __( 'Classic themes: uses the woocommerce_before_add_to_cart_form, woocommerce_after_add_to_cart_form or woocommerce_single_product_summary (priority 11) hook. Block themes: placed around the Add to Cart Form block, or below the Product Price block. If your theme removes that hook or block, the message doesn\'t show.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'id'      => Rule::OPTION_MESSAGE_POSITION,
				'type'    => 'select',
				'default' => Offer_Message::POSITION_BEFORE_ADD_TO_CART,
				'class'   => 'salemint-bogo-message-field',
				'options' => Offer_Message::get_positions(),
			),
			array(
				'title' => __( 'Preview', 'salemint-buy-one-get-one-for-woocommerce' ),
				'type'  => self::PREVIEW_FIELD,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'salemint_bogo_message_options',
			),
		);
	}

	/**
	 * Print the offer message preview row: each template with sample values.
	 *
	 * The settings script shows only the selected template.
	 *
	 * @param array $field Field definition.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function output_message_preview( $field ) {
		$sample = array(
			'buy_qty'        => 2,
			'free_qty'       => 1,
			'discount_type'  => Rule::DISCOUNT_FREE,
			'discount_value' => 0,
		);
		?>
		<tr class="salemint-bogo-message-preview-row">
			<th scope="row" class="titledesc"><?php echo esc_html( isset( $field['title'] ) ? $field['title'] : '' ); ?></th>
			<td class="forminp">
				<?php foreach ( Offer_Message::get_templates() as $template => $label ) : ?>
					<div class="salemint-bogo-message-preview" data-template="<?php echo esc_attr( $template ); ?>">
						<p class="description"><?php echo esc_html( $label ); ?></p>
						<?php
						salemint_bogo_get_template(
							Offer_Message::TEMPLATE_FILE,
							array(
								'product'      => null,
								'rule'         => $sample,
								'template'     => $template,
								'free_product' => null,
								'message'      => Offer_Message::get_message( $template, $sample, __( 'Sample product', 'salemint-buy-one-get-one-for-woocommerce' ) ),
							)
						);
						?>
					</div>
				<?php endforeach; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Get the options of the "Allowed coupons" field: the saved codes,
	 * code => code as the admin typed it.
	 *
	 * Other coupons are found by search (`Coupon_Search`), so the field
	 * works however many coupons the store has. A saved code whose coupon
	 * was deleted is left out, so the next save drops it.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	protected function get_coupon_options() {
		$options = array();

		foreach ( Coupon_Guard::get_allowed_coupons() as $code ) {
			if ( wc_get_coupon_id_by_code( $code ) ) {
				$options[ $code ] = Coupon_Guard::get_display_code( $code );
			}
		}

		return $options;
	}

	/**
	 * Output the settings, with notices about the current rule above them.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function output() {
		global $current_section;

		if ( '' === $current_section ) {
			$this->output_notices();
		}

		parent::output();
	}

	/**
	 * Print the free-greater-than-buy warning and the no-products info notice.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	protected function output_notices() {
		$global = Rule::get_global();

		if ( $global['free_qty'] > $global['buy_qty'] ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: buy quantity, 2: free quantity. */
						__( 'Free quantity is greater than buy quantity: customers get %2$d free for every %1$d they buy. This is allowed, but check it is what you want.', 'salemint-buy-one-get-one-for-woocommerce' ),
						$global['buy_qty'],
						$global['free_qty']
					)
				)
			);
		}

		$discount = Rule::get_global_discount();

		if ( ! Rule::is_discount_type( $discount['discount_type'] ) ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html__( 'The saved free item discount uses a discount type from SaleMint BOGO Pro, which is not active, so products using the global discount give no free item. Choose a discount below.', 'salemint-buy-one-get-one-for-woocommerce' )
			);
		}

		if ( 'yes' === get_option( Rule::OPTION_ENABLED, 'no' ) && ! $this->has_opted_in_products() ) {
			printf(
				'<div class="notice notice-info inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'BOGO offers are on, but no product has BOGO enabled yet. Enable it in the BOGO tab of each product.', 'salemint-buy-one-get-one-for-woocommerce' ),
				esc_url( Products_List::get_filtered_url() ),
				esc_html__( 'View BOGO-enabled products', 'salemint-buy-one-get-one-for-woocommerce' )
			);
		}
	}

	/**
	 * Whether at least one product has opted in to BOGO.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	protected function has_opted_in_products() {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => Rule::META_ENABLED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		return ! empty( $ids );
	}

	/**
	 * Validate the buy quantity before it is saved.
	 *
	 * @param mixed $value     Sanitized value.
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Raw posted value.
	 *
	 * @since 1.0.0
	 *
	 * @return int|null Null keeps the stored value.
	 */
	public function sanitize_buy_qty( $value, $option, $raw_value ) {
		return $this->sanitize_qty(
			$raw_value,
			__( 'Buy quantity must be a whole number of 1 or more.', 'salemint-buy-one-get-one-for-woocommerce' )
		);
	}

	/**
	 * Validate the free quantity before it is saved.
	 *
	 * @param mixed $value     Sanitized value.
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Raw posted value.
	 *
	 * @since 1.0.0
	 *
	 * @return int|null Null keeps the stored value.
	 */
	public function sanitize_free_qty( $value, $option, $raw_value ) {
		return $this->sanitize_qty(
			$raw_value,
			__( 'Free quantity must be a whole number of 1 or more.', 'salemint-buy-one-get-one-for-woocommerce' )
		);
	}

	/**
	 * Validate the discount type before it is saved.
	 *
	 * "Percentage off" with an invalid percentage keeps the stored type,
	 * so the type and value stay a working pair (the value's own check
	 * shows the error). 100% is saved as `free`.
	 *
	 * @param mixed $value     Sanitized value.
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Raw posted value.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null Null keeps the stored value.
	 */
	public function sanitize_discount_type( $value, $option, $raw_value ) {
		$type = is_string( $raw_value ) ? sanitize_key( $raw_value ) : '';

		if ( ! Rule::is_discount_type( $type ) ) {
			return null;
		}

		if ( Rule::DISCOUNT_PERCENT === $type ) {
			$discount = Rule::get_discount( $type, $this->get_posted_discount_value() );

			return $discount ? $discount['discount_type'] : null;
		}

		return $type;
	}

	/**
	 * Validate the discount percentage before it is saved.
	 *
	 * Checked only while "Percentage off" is selected; otherwise the
	 * hidden field keeps its stored value.
	 *
	 * @param mixed $value     Sanitized value.
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Raw posted value.
	 *
	 * @since 1.0.0
	 *
	 * @return float|null Null keeps the stored value.
	 */
	public function sanitize_discount_value( $value, $option, $raw_value ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC_Admin_Settings::save() verifies the nonce before options are sanitized.
		$type = isset( $_POST[ Rule::OPTION_DISCOUNT_TYPE ] ) && is_string( $_POST[ Rule::OPTION_DISCOUNT_TYPE ] ) ? sanitize_key( wp_unslash( $_POST[ Rule::OPTION_DISCOUNT_TYPE ] ) ) : '';

		if ( Rule::DISCOUNT_PERCENT !== $type ) {
			return null;
		}

		$raw_value = is_scalar( $raw_value ) ? wc_clean( (string) $raw_value ) : '';

		if ( ! Rule::is_valid_percent( $raw_value ) ) {
			\WC_Admin_Settings::add_error( __( 'Discount must be between 1 and 100.', 'salemint-buy-one-get-one-for-woocommerce' ) );

			return null;
		}

		return (float) $raw_value;
	}

	/**
	 * Clean the allowed coupon codes before they are saved: formatted,
	 * lowercase and unique.
	 *
	 * @param mixed $value     Sanitized value.
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Raw posted value.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function sanitize_allowed_coupons( $value, $option, $raw_value ) {
		return Coupon_Guard::format_codes( is_array( $raw_value ) ? wc_clean( $raw_value ) : array() );
	}

	/**
	 * Validate the offer message template before it is saved.
	 *
	 * @param mixed $value     Sanitized value.
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Raw posted value.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null Null keeps the stored value.
	 */
	public function sanitize_message_template( $value, $option, $raw_value ) {
		$template = is_string( $raw_value ) ? sanitize_key( $raw_value ) : '';

		return Offer_Message::is_template( $template ) ? $template : null;
	}

	/**
	 * Validate the offer message position before it is saved.
	 *
	 * @param mixed $value     Sanitized value.
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Raw posted value.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null Null keeps the stored value.
	 */
	public function sanitize_message_position( $value, $option, $raw_value ) {
		$position = is_string( $raw_value ) ? sanitize_key( $raw_value ) : '';

		return array_key_exists( $position, Offer_Message::get_positions() ) ? $position : null;
	}

	/**
	 * Get the posted discount percentage.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function get_posted_discount_value() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WC_Admin_Settings::save() verifies the nonce before options are sanitized.
		$value = isset( $_POST[ Rule::OPTION_DISCOUNT_VALUE ] ) && is_scalar( $_POST[ Rule::OPTION_DISCOUNT_VALUE ] )
			? sanitize_text_field( wp_unslash( $_POST[ Rule::OPTION_DISCOUNT_VALUE ] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $value;
	}

	/**
	 * Validate a quantity field. On failure, record a settings error and
	 * return null so WooCommerce skips the field and keeps the stored value.
	 *
	 * @param mixed  $raw_value Raw posted value, already unslashed by WooCommerce.
	 * @param string $error     Error message.
	 *
	 * @since 1.0.0
	 *
	 * @return int|null
	 */
	protected function sanitize_qty( $raw_value, $error ) {
		$raw_value = is_scalar( $raw_value ) ? wc_clean( (string) $raw_value ) : '';

		if ( ! Rule::is_valid_qty( $raw_value ) ) {
			\WC_Admin_Settings::add_error( $error );

			return null;
		}

		return (int) $raw_value;
	}

	/**
	 * Load the settings screen script on the BOGO tab.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		if ( $this->id !== $tab ) {
			return;
		}

		// The message preview uses the product page styles.
		wp_enqueue_style( Offer_Message::STYLE_HANDLE );
		wp_enqueue_script( 'salemint-bogo-admin-settings' );
		wp_localize_script(
			'salemint-bogo-admin-settings',
			'salemintBogoSettings',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'searchAction'  => Coupon_Search::ACTION,
				'searchNonce'   => wp_create_nonce( Coupon_Search::NONCE ),
				'inputTooShort' => __( 'Type a coupon code', 'salemint-buy-one-get-one-for-woocommerce' ),
				'noResults'     => __( 'No coupons found', 'salemint-buy-one-get-one-for-woocommerce' ),
				'searching'     => __( 'Searching…', 'salemint-buy-one-get-one-for-woocommerce' ),
			)
		);
	}
}
