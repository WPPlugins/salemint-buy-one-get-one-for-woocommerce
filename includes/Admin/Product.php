<?php
/**
 * Product edit screen: the "BOGO" Product data tab, and the BOGO toggle in
 * Quick Edit and Bulk Edit.
 *
 * @package SaleMint\BOGO\Admin
 */

namespace SaleMint\BOGO\Admin;

defined( 'ABSPATH' ) || exit;

use SaleMint\BOGO\Offer_Message;
use SaleMint\BOGO\Rule;

/**
 * Class Product
 */
class Product {

	/**
	 * Product data tab key.
	 *
	 * @since 1.0.0
	 */
	const TAB = 'salemint_bogo';

	/**
	 * ID of the Product data panel the tab opens.
	 *
	 * @since 1.0.0
	 */
	const PANEL_ID = 'salemint_bogo_product_data';

	/**
	 * Request field of the Quick Edit / Bulk Edit "BOGO" dropdown.
	 *
	 * @since 1.0.0
	 */
	const EDIT_FIELD = 'salemint_bogo_edit_enabled';

	/**
	 * Product constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'product_data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'product_data_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );

		add_action( 'woocommerce_product_quick_edit_end', array( $this, 'render_edit_field' ) );
		add_action( 'woocommerce_product_bulk_edit_end', array( $this, 'render_edit_field' ) );
		add_action( 'woocommerce_product_quick_edit_save', array( $this, 'save_edit_field' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( $this, 'save_edit_field' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Add the "BOGO" tab to the Product data box, for simple and variable
	 * products only.
	 *
	 * @param array $tabs Product data tabs.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function product_data_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'label'    => __( 'BOGO', 'salemint-buy-one-get-one-for-woocommerce' ),
			'target'   => self::PANEL_ID,
			'class'    => array( 'show_if_simple', 'show_if_variable', 'hide_if_grouped', 'hide_if_external' ),
			'priority' => 75,
		);

		return $tabs;
	}

	/**
	 * Print the "BOGO" Product data panel.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function product_data_panel() {
		global $post;

		$product = $post ? wc_get_product( $post->ID ) : false;

		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$global          = Rule::get_global();
		$free_type       = Rule::FREE_TYPE_OTHER === $product->get_meta( Rule::META_FREE_TYPE ) ? Rule::FREE_TYPE_OTHER : Rule::FREE_TYPE_SAME;
		$free_product_id = absint( $product->get_meta( Rule::META_FREE_PRODUCT_ID ) );
		$free_product    = $free_product_id ? wc_get_product( $free_product_id ) : false;
		$discount_type   = (string) $product->get_meta( Rule::META_DISCOUNT_TYPE );
		$discount_type   = '' === $discount_type ? Rule::DISCOUNT_GLOBAL : $discount_type;
		$discount_value  = $product->get_meta( Rule::META_DISCOUNT_VALUE );
		$start_date      = (string) $product->get_meta( Rule::META_START_DATE );
		$end_date        = (string) $product->get_meta( Rule::META_END_DATE );

		salemint_bogo_get_template(
			'admin/product-data-panel.php',
			array(
				'panel_id'                  => self::PANEL_ID,
				'product'                   => $product,
				'enabled'                   => 'yes' === $product->get_meta( Rule::META_ENABLED ) ? 'yes' : 'no',
				'qty_source'                => 'custom' === $product->get_meta( Rule::META_QTY_SOURCE ) ? 'custom' : 'global',
				'buy_qty'                   => $product->get_meta( Rule::META_BUY_QTY ),
				'free_qty'                  => $product->get_meta( Rule::META_FREE_QTY ),
				'global'                    => $global,
				'free_type'                 => $free_type,
				'free_product_id'           => $free_product_id,
				'free_product_label'        => $this->get_free_product_label( $free_product_id, $free_product ),
				'free_product_warning'      => Rule::FREE_TYPE_OTHER === $free_type && $free_product_id && ! Rule::is_free_product_available( $free_product ),
				'sold_individually_warning' => $this->has_sold_individually_conflict( $product, $free_type ),
				'discount_type'             => $discount_type,
				'discount_value'            => is_numeric( $discount_value ) ? Rule::format_percent( $discount_value, false ) : '',
				'discount_types'            => Rule::get_discount_types(),
				'global_discount_label'     => $this->get_global_discount_label(),
				'discount_warning'          => Rule::DISCOUNT_GLOBAL !== $discount_type && ! Rule::is_discount_type( $discount_type ),
				'start_date'                => $start_date,
				'end_date'                  => $end_date,
				'schedule_notice'           => $this->get_schedule_notice( $start_date, $end_date ),
				'message'                   => Offer_Message::get_product_setting( $product ),
				'message_options'           => $this->get_message_options(),
			)
		);
	}

	/**
	 * Get the options of the "Message" select: "Use global template
	 * (Simple)", each template, then "Hide message".
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Labels keyed by setting.
	 */
	private function get_message_options() {
		$templates = Offer_Message::get_templates();
		$global    = Offer_Message::get_global_template();
		$options   = array(
			Offer_Message::MESSAGE_GLOBAL => sprintf(
				/* translators: %s: global template name, e.g. "Simple". */
				__( 'Use global template (%s)', 'salemint-buy-one-get-one-for-woocommerce' ),
				isset( $templates[ $global ] ) ? $templates[ $global ] : $global
			),
		);

		foreach ( $templates as $template => $label ) {
			$options[ $template ] = $label;
		}

		$options[ Offer_Message::MESSAGE_HIDDEN ] = __( 'Hide message', 'salemint-buy-one-get-one-for-woocommerce' );

		return $options;
	}

	/**
	 * Get the notice for an offer outside its dates: "This offer starts on
	 * December 1, 2026." or "This offer has already ended."
	 *
	 * @param string $start_date Stored start date.
	 * @param string $end_date   Stored end date.
	 *
	 * @since 1.0.0
	 *
	 * @return string Empty while the offer is running or has no dates.
	 */
	private function get_schedule_notice( $start_date, $end_date ) {
		$schedule = array(
			'start' => Rule::parse_date( $start_date ),
			'end'   => Rule::parse_date( $end_date, true ),
		);

		switch ( Rule::get_schedule_status( $schedule ) ) {
			case Rule::SCHEDULE_SCHEDULED:
				return sprintf(
					/* translators: %s: start date. */
					__( 'This offer starts on %s.', 'salemint-buy-one-get-one-for-woocommerce' ),
					wp_date( get_option( 'date_format', 'F j, Y' ), $schedule['start']->getTimestamp(), wp_timezone() )
				);

			case Rule::SCHEDULE_ENDED:
				return __( 'This offer has already ended.', 'salemint-buy-one-get-one-for-woocommerce' );
		}

		return '';
	}

	/**
	 * Get the "Use global" discount label: "Use global (Free)" or
	 * "Use global (50% off)".
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function get_global_discount_label() {
		$global   = Rule::get_global_discount();
		$discount = Rule::get_discount( $global['discount_type'], $global['discount_value'] );
		$types    = Rule::get_discount_types();

		if ( ! $discount ) {
			$summary = __( 'not available', 'salemint-buy-one-get-one-for-woocommerce' );
		} elseif ( Rule::DISCOUNT_PERCENT === $discount['discount_type'] ) {
			$summary = sprintf(
				/* translators: %s: percentage, e.g. 50 or 12.5. */
				__( '%s%% off', 'salemint-buy-one-get-one-for-woocommerce' ),
				Rule::format_percent( $discount['discount_value'] )
			);
		} else {
			$summary = $types[ $discount['discount_type'] ];
		}

		/* translators: %s: global discount, e.g. "Free" or "50% off". */
		return sprintf( __( 'Use global (%s)', 'salemint-buy-one-get-one-for-woocommerce' ), $summary );
	}

	/**
	 * Get the label of the selected option in the "Free product" search.
	 *
	 * A deleted product keeps an option labelled with its ID, so saving the
	 * tab again doesn't silently drop the choice.
	 *
	 * @param int               $free_product_id Stored free product ID.
	 * @param \WC_Product|false $free_product    Stored free product, if it still exists.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function get_free_product_label( $free_product_id, $free_product ) {
		if ( ! $free_product_id ) {
			return '';
		}

		if ( $free_product instanceof \WC_Product ) {
			return wp_strip_all_tags( $free_product->get_formatted_name() );
		}

		/* translators: %d: product ID. */
		return sprintf( __( '#%d (deleted)', 'salemint-buy-one-get-one-for-woocommerce' ), $free_product_id );
	}

	/**
	 * Whether the sold-individually warning applies to a product.
	 *
	 * A sold-individually product can never reach a Buy quantity above 1,
	 * and a free extra unit of the same product conflicts with core's
	 * one-per-order rule. A different free product avoids the conflict.
	 *
	 * @param \WC_Product $product   Product being edited.
	 * @param string      $free_type Free type, `same` or `other`.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function has_sold_individually_conflict( $product, $free_type = Rule::FREE_TYPE_SAME ) {
		return $product instanceof \WC_Product && $product->get_sold_individually() && Rule::FREE_TYPE_OTHER !== $free_type;
	}

	/**
	 * Stage the BOGO tab fields on the product before WooCommerce saves it.
	 *
	 * Hooked to `woocommerce_admin_process_product_object`, so the meta is
	 * saved through the product object with the rest of the product. An
	 * invalid custom quantity shows an error and keeps its previous value;
	 * every other field still saves. "A different product" with no valid
	 * product chosen shows an error and saves as "Same product".
	 *
	 * @param \WC_Product $product Product being saved.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function save_product( $product ) {
		if ( ! $product instanceof \WC_Product || ! Rule::is_supported_type( $product ) || $product->is_type( 'variation' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WC_Admin_Meta_Boxes::save_meta_boxes() verifies the nonce before this action fires.
		$enabled         = isset( $_POST[ Rule::META_ENABLED ] ) ? 'yes' : 'no';
		$qty_source      = isset( $_POST[ Rule::META_QTY_SOURCE ] ) ? sanitize_key( wp_unslash( $_POST[ Rule::META_QTY_SOURCE ] ) ) : 'global';
		$quantities      = array(
			Rule::META_BUY_QTY  => isset( $_POST[ Rule::META_BUY_QTY ] ) ? sanitize_text_field( wp_unslash( $_POST[ Rule::META_BUY_QTY ] ) ) : '',
			Rule::META_FREE_QTY => isset( $_POST[ Rule::META_FREE_QTY ] ) ? sanitize_text_field( wp_unslash( $_POST[ Rule::META_FREE_QTY ] ) ) : '',
		);
		$free_type       = isset( $_POST[ Rule::META_FREE_TYPE ] ) ? sanitize_key( wp_unslash( $_POST[ Rule::META_FREE_TYPE ] ) ) : Rule::FREE_TYPE_SAME;
		$free_product_id = isset( $_POST[ Rule::META_FREE_PRODUCT_ID ] ) ? absint( wp_unslash( $_POST[ Rule::META_FREE_PRODUCT_ID ] ) ) : 0;
		$discount_type   = isset( $_POST[ Rule::META_DISCOUNT_TYPE ] ) && is_string( $_POST[ Rule::META_DISCOUNT_TYPE ] ) ? sanitize_key( wp_unslash( $_POST[ Rule::META_DISCOUNT_TYPE ] ) ) : '';
		$discount_value  = isset( $_POST[ Rule::META_DISCOUNT_VALUE ] ) && is_scalar( $_POST[ Rule::META_DISCOUNT_VALUE ] ) ? sanitize_text_field( wp_unslash( $_POST[ Rule::META_DISCOUNT_VALUE ] ) ) : '';
		$start_date      = isset( $_POST[ Rule::META_START_DATE ] ) && is_scalar( $_POST[ Rule::META_START_DATE ] ) ? sanitize_text_field( wp_unslash( $_POST[ Rule::META_START_DATE ] ) ) : '';
		$end_date        = isset( $_POST[ Rule::META_END_DATE ] ) && is_scalar( $_POST[ Rule::META_END_DATE ] ) ? sanitize_text_field( wp_unslash( $_POST[ Rule::META_END_DATE ] ) ) : '';
		$message         = isset( $_POST[ Rule::META_MESSAGE ] ) && is_string( $_POST[ Rule::META_MESSAGE ] ) ? sanitize_key( wp_unslash( $_POST[ Rule::META_MESSAGE ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'custom' !== $qty_source ) {
			$qty_source = 'global';
		}

		$product->update_meta_data( Rule::META_ENABLED, $enabled );
		$product->update_meta_data( Rule::META_QTY_SOURCE, $qty_source );

		// Global quantities leave the custom values stored, so switching back restores them.
		if ( 'custom' === $qty_source ) {
			$has_error = false;

			foreach ( $quantities as $key => $value ) {
				if ( is_string( $value ) && Rule::is_valid_qty( $value ) ) {
					$product->update_meta_data( $key, (int) $value );
				} else {
					$has_error = true;
				}
			}

			// A disabled offer's hidden fields don't need to block anything.
			if ( $has_error && 'yes' === $enabled ) {
				\WC_Admin_Meta_Boxes::add_error(
					__( 'BOGO: buy and free quantities must be whole numbers of 1 or more.', 'salemint-buy-one-get-one-for-woocommerce' )
				);
			}
		}

		$this->save_free_item( $product, $free_type, $free_product_id, 'yes' === $enabled );
		$this->save_discount( $product, $discount_type, $discount_value, 'yes' === $enabled );
		$this->save_schedule( $product, $start_date, $end_date, 'yes' === $enabled );

		// Anything else (nothing posted, or an unregistered template) keeps the stored setting.
		if ( in_array( $message, array( Offer_Message::MESSAGE_GLOBAL, Offer_Message::MESSAGE_HIDDEN ), true ) || Offer_Message::is_template( $message ) ) {
			$product->update_meta_data( Rule::META_MESSAGE, $message );
		}

		/**
		 * Fires after the BOGO tab fields are staged on the product, before
		 * WooCommerce saves it. Pro saves its own tab fields here, in the
		 * same request.
		 *
		 * @since 1.0.0
		 *
		 * @param \WC_Product $product Product being saved.
		 */
		do_action( 'salemint_bogo_product_settings_saved', $product );
	}

	/**
	 * Stage the free item fields on the product.
	 *
	 * "A different product" needs an existing simple product or variation
	 * other than the trigger product itself. The stored ID is also accepted
	 * unchanged, so a free product that was deleted later keeps the choice
	 * (and its warning) instead of turning into a free unit of the trigger.
	 *
	 * @param \WC_Product $product         Product being saved.
	 * @param string      $free_type       Posted free type.
	 * @param int         $free_product_id Posted free product ID.
	 * @param bool        $enabled         Whether the offer is enabled.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function save_free_item( $product, $free_type, $free_product_id, $enabled ) {
		if ( Rule::FREE_TYPE_OTHER !== $free_type ) {
			$product->update_meta_data( Rule::META_FREE_TYPE, Rule::FREE_TYPE_SAME );

			return;
		}

		// The trigger product as its own "different" free product is the same product.
		if ( $free_product_id === $product->get_id() ) {
			$product->update_meta_data( Rule::META_FREE_TYPE, Rule::FREE_TYPE_SAME );

			return;
		}

		$is_valid = $free_product_id && (
			Rule::is_free_product_type( wc_get_product( $free_product_id ) )
			|| absint( $product->get_meta( Rule::META_FREE_PRODUCT_ID ) ) === $free_product_id
		);

		if ( ! $is_valid ) {
			$product->update_meta_data( Rule::META_FREE_TYPE, Rule::FREE_TYPE_SAME );

			// A disabled offer's hidden fields don't need to block anything.
			if ( $enabled ) {
				\WC_Admin_Meta_Boxes::add_error(
					__( 'BOGO: choose a free product, or select Same product.', 'salemint-buy-one-get-one-for-woocommerce' )
				);
			}

			return;
		}

		$product->update_meta_data( Rule::META_FREE_TYPE, Rule::FREE_TYPE_OTHER );
		$product->update_meta_data( Rule::META_FREE_PRODUCT_ID, $free_product_id );
	}

	/**
	 * Stage the discount fields on the product.
	 *
	 * "Percentage off" needs a percentage from 1 to 100; an invalid one
	 * shows an error and keeps the stored type and value. 100% is saved as
	 * "Free". Nothing posted (no option checked, as when the stored type
	 * belongs to an inactive Pro) keeps the stored type. A type Pro
	 * registers is saved, and Pro saves its value.
	 *
	 * @param \WC_Product $product        Product being saved.
	 * @param string      $discount_type  Posted discount type.
	 * @param string      $discount_value Posted discount value.
	 * @param bool        $enabled        Whether the offer is enabled.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function save_discount( $product, $discount_type, $discount_value, $enabled ) {
		if ( Rule::DISCOUNT_PERCENT === $discount_type ) {
			$discount = Rule::get_discount( $discount_type, $discount_value );

			if ( ! $discount ) {
				// A disabled offer's hidden fields don't need to block anything.
				if ( $enabled ) {
					\WC_Admin_Meta_Boxes::add_error(
						__( 'BOGO: discount must be between 1 and 100.', 'salemint-buy-one-get-one-for-woocommerce' )
					);
				}

				return;
			}

			$product->update_meta_data( Rule::META_DISCOUNT_TYPE, $discount['discount_type'] );
			$product->update_meta_data( Rule::META_DISCOUNT_VALUE, (float) $discount_value );

			return;
		}

		// Global and Free leave the stored percentage, so switching back restores it.
		if ( Rule::DISCOUNT_GLOBAL === $discount_type || Rule::is_discount_type( $discount_type ) ) {
			$product->update_meta_data( Rule::META_DISCOUNT_TYPE, $discount_type );
		}
	}

	/**
	 * Stage the offer start and end dates on the product.
	 *
	 * Both are optional `Y-m-d` dates. A malformed date, or an end date
	 * before the start date, shows an error and keeps both stored dates. An
	 * end date in the past is saved: the offer simply stays off, and the tab
	 * says it has ended.
	 *
	 * @param \WC_Product $product    Product being saved.
	 * @param string      $start_date Posted start date.
	 * @param string      $end_date   Posted end date.
	 * @param bool        $enabled    Whether the offer is enabled.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function save_schedule( $product, $start_date, $end_date, $enabled ) {
		$start_date = trim( $start_date );
		$end_date   = trim( $end_date );
		$error      = '';

		if ( ( '' !== $start_date && ! Rule::is_valid_date( $start_date ) ) || ( '' !== $end_date && ! Rule::is_valid_date( $end_date ) ) ) {
			$error = __( 'BOGO: enter the offer dates as YYYY-MM-DD.', 'salemint-buy-one-get-one-for-woocommerce' );
		} elseif ( '' !== $start_date && '' !== $end_date && $end_date < $start_date ) {
			// `Y-m-d` strings sort the same way as the dates.
			$error = __( 'BOGO: the end date must be on or after the start date.', 'salemint-buy-one-get-one-for-woocommerce' );
		}

		if ( '' !== $error ) {
			// A disabled offer's hidden fields don't need to block anything.
			if ( $enabled ) {
				\WC_Admin_Meta_Boxes::add_error( $error );
			}

			return;
		}

		$product->update_meta_data( Rule::META_START_DATE, $start_date );
		$product->update_meta_data( Rule::META_END_DATE, $end_date );
	}

	/**
	 * Print the "BOGO" dropdown in Quick Edit and Bulk Edit.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_edit_field() {
		$options = array(
			''    => __( '— No change —', 'salemint-buy-one-get-one-for-woocommerce' ),
			'yes' => __( 'Enable', 'salemint-buy-one-get-one-for-woocommerce' ),
			'no'  => __( 'Disable', 'salemint-buy-one-get-one-for-woocommerce' ),
		);
		?>
		<label class="alignleft salemint-bogo-edit-field">
			<span class="title"><?php esc_html_e( 'BOGO', 'salemint-buy-one-get-one-for-woocommerce' ); ?></span>
			<span class="input-text-wrap">
				<select name="<?php echo esc_attr( self::EDIT_FIELD ); ?>">
					<?php foreach ( $options as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</span>
		</label>
		<?php
	}

	/**
	 * Save the Quick Edit / Bulk Edit "BOGO" dropdown.
	 *
	 * WooCommerce has already saved the product when these actions fire, so
	 * this saves it again only when the flag changes. Quantities are not
	 * bulk-editable.
	 *
	 * @param \WC_Product $product Product being saved.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function save_edit_field( $product ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WC_Admin_Post_Types::bulk_and_quick_edit_save_post() verifies the nonce before these actions fire.
		$value = isset( $_REQUEST[ self::EDIT_FIELD ] ) ? sanitize_key( wp_unslash( $_REQUEST[ self::EDIT_FIELD ] ) ) : '';

		if ( ! in_array( $value, array( 'yes', 'no' ), true ) ) {
			return;
		}

		if ( ! $product instanceof \WC_Product || ! Rule::is_supported_type( $product ) || $product->is_type( 'variation' ) ) {
			return;
		}

		if ( $product->get_meta( Rule::META_ENABLED ) === $value ) {
			return;
		}

		$product->update_meta_data( Rule::META_ENABLED, $value );
		$product->save();
	}

	/**
	 * Load the BOGO tab script on the product edit screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function enqueue_scripts( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || 'product' !== get_post_type() ) {
			return;
		}

		wp_enqueue_script( 'salemint-bogo-admin-product' );
	}
}
