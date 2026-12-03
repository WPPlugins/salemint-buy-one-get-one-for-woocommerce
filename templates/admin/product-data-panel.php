<?php
/**
 * Product data > "BOGO" panel.
 *
 * @package SaleMint\BOGO\Templates
 *
 * @var string      $panel_id                  Panel element ID.
 * @var \WC_Product $product                   Product being edited.
 * @var string      $enabled                   `yes` or `no`.
 * @var string      $qty_source                `global` or `custom`.
 * @var int|string  $buy_qty                   Stored custom buy quantity.
 * @var int|string  $free_qty                  Stored custom free quantity.
 * @var array       $global                    Global rule: buy_qty, free_qty.
 * @var string      $free_type                 `same` or `other`.
 * @var int         $free_product_id           Stored free product ID, 0 for none.
 * @var string      $free_product_label        Label of the stored free product.
 * @var bool        $free_product_warning      Whether the stored free product is unavailable.
 * @var bool        $sold_individually_warning Whether to show the sold-individually warning.
 * @var string      $discount_type             Stored discount type, `global` by default.
 * @var string      $discount_value            Stored discount percentage, formatted.
 * @var string[]    $discount_types            Registered discount types, labels keyed by type.
 * @var string      $global_discount_label     Label of the "Use global" option.
 * @var bool        $discount_warning          Whether the stored type is not registered.
 * @var string      $start_date                Stored start date, `Y-m-d` or empty.
 * @var string      $end_date                  Stored end date, `Y-m-d` or empty.
 * @var string      $schedule_notice           Notice for a scheduled or ended offer, empty while running.
 * @var string      $message                   Stored message setting: `global`, `hidden` or a template.
 * @var string[]    $message_options           "Message" select options, labels keyed by setting.
 */

use SaleMint\BOGO\Rule;

defined( 'ABSPATH' ) || exit;
?>
<div id="<?php echo esc_attr( $panel_id ); ?>" class="panel woocommerce_options_panel hidden">
	<div class="options_group">
		<?php
		woocommerce_wp_checkbox(
			array(
				'id'          => Rule::META_ENABLED,
				'label'       => __( 'Enable BOGO offer', 'salemint-buy-one-get-one-for-woocommerce' ),
				'description' => __( 'Give customers free units when they buy this product. The offer applies only while BOGO offers are switched on in WooCommerce > Settings > BOGO.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'value'       => $enabled,
			)
		);
		?>
	</div>

	<div class="options_group salemint-bogo-options"<?php echo 'yes' === $enabled ? '' : ' style="display:none"'; ?>>
		<p class="form-field salemint-bogo-sold-individually-warning"<?php echo $sold_individually_warning ? '' : ' style="display:none"'; ?>>
			<span class="notice notice-warning inline" style="display:block;margin:0;padding:6px 12px;">
				<?php esc_html_e( 'This product is sold individually, so a customer can only buy one and can\'t get a free extra unit of it. The offer works only with Buy quantity 1 and a different product as the free item.', 'salemint-buy-one-get-one-for-woocommerce' ); ?>
			</span>
		</p>

		<?php
		woocommerce_wp_radio(
			array(
				'id'      => Rule::META_QTY_SOURCE,
				'label'   => __( 'Quantities', 'salemint-buy-one-get-one-for-woocommerce' ),
				'value'   => $qty_source,
				'class'   => 'salemint-bogo-qty-source',
				'options' => array(
					'global' => sprintf(
						/* translators: 1: global buy quantity, 2: global free quantity. */
						__( 'Use global (Buy %1$d, get %2$d)', 'salemint-buy-one-get-one-for-woocommerce' ),
						$global['buy_qty'],
						$global['free_qty']
					),
					'custom' => __( 'Custom', 'salemint-buy-one-get-one-for-woocommerce' ),
				),
			)
		);
		?>

		<div class="salemint-bogo-custom-qty"<?php echo 'custom' === $qty_source ? '' : ' style="display:none"'; ?>>
			<?php
			woocommerce_wp_text_input(
				array(
					'id'                => Rule::META_BUY_QTY,
					'label'             => __( 'Buy quantity', 'salemint-buy-one-get-one-for-woocommerce' ),
					'description'       => __( 'Units of this product the customer must buy. Units of different variations count together.', 'salemint-buy-one-get-one-for-woocommerce' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'value'             => (string) $buy_qty,
					'placeholder'       => (string) $global['buy_qty'],
					'custom_attributes' => array(
						'min'  => '1',
						'step' => '1',
					),
				)
			);

			woocommerce_wp_text_input(
				array(
					'id'                => Rule::META_FREE_QTY,
					'label'             => __( 'Free quantity', 'salemint-buy-one-get-one-for-woocommerce' ),
					'description'       => __( 'Units the customer gets free.', 'salemint-buy-one-get-one-for-woocommerce' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'value'             => (string) $free_qty,
					'placeholder'       => (string) $global['free_qty'],
					'custom_attributes' => array(
						'min'  => '1',
						'step' => '1',
					),
				)
			);
			?>
		</div>

		<?php
		woocommerce_wp_radio(
			array(
				'id'      => Rule::META_FREE_TYPE,
				'label'   => __( 'Free item', 'salemint-buy-one-get-one-for-woocommerce' ),
				'value'   => $free_type,
				'class'   => 'salemint-bogo-free-type',
				'options' => array(
					Rule::FREE_TYPE_SAME  => __( 'Same product', 'salemint-buy-one-get-one-for-woocommerce' ),
					Rule::FREE_TYPE_OTHER => __( 'A different product', 'salemint-buy-one-get-one-for-woocommerce' ),
				),
			)
		);
		?>

		<div class="salemint-bogo-free-product"<?php echo Rule::FREE_TYPE_OTHER === $free_type ? '' : ' style="display:none"'; ?>>
			<p class="form-field">
				<label for="<?php echo esc_attr( Rule::META_FREE_PRODUCT_ID ); ?>"><?php esc_html_e( 'Free product', 'salemint-buy-one-get-one-for-woocommerce' ); ?></label>
				<select
					class="wc-product-search"
					style="width: 50%;"
					id="<?php echo esc_attr( Rule::META_FREE_PRODUCT_ID ); ?>"
					name="<?php echo esc_attr( Rule::META_FREE_PRODUCT_ID ); ?>"
					data-placeholder="<?php esc_attr_e( 'Search for a product&hellip;', 'salemint-buy-one-get-one-for-woocommerce' ); ?>"
					data-action="woocommerce_json_search_products_and_variations"
					data-exclude_type="variable,grouped,external"
					data-exclude="<?php echo esc_attr( (string) $product->get_id() ); ?>"
					data-allow_clear="true"
				>
					<?php if ( $free_product_id ) : ?>
						<option value="<?php echo esc_attr( (string) $free_product_id ); ?>" selected="selected"><?php echo esc_html( $free_product_label ); ?></option>
					<?php endif; ?>
				</select>
				<?php echo wc_help_tip( __( 'The simple product or exact variation added free. Variable products can\'t be chosen: pick one of their variations.', 'salemint-buy-one-get-one-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip() escapes its output. ?>
			</p>

			<?php if ( $free_product_warning ) : ?>
				<p class="form-field salemint-bogo-free-product-warning">
					<span class="notice notice-warning inline" style="display:block;margin:0;padding:6px 12px;">
						<?php esc_html_e( 'The free product is no longer available, so no free item is added. Choose another product, or select Same product.', 'salemint-buy-one-get-one-for-woocommerce' ); ?>
					</span>
				</p>
			<?php endif; ?>
		</div>

		<?php if ( $discount_warning ) : ?>
			<p class="form-field salemint-bogo-discount-warning">
				<span class="notice notice-warning inline" style="display:block;margin:0;padding:6px 12px;">
					<?php esc_html_e( 'This offer uses a discount type from SaleMint BOGO Pro, which is not active, so no free item is added. Choose a discount below, or activate Pro.', 'salemint-buy-one-get-one-for-woocommerce' ); ?>
				</span>
			</p>
		<?php endif; ?>

		<?php
		woocommerce_wp_radio(
			array(
				'id'      => Rule::META_DISCOUNT_TYPE,
				'label'   => __( 'Discount', 'salemint-buy-one-get-one-for-woocommerce' ),
				'value'   => $discount_type,
				'class'   => 'salemint-bogo-discount-type',
				'options' => array_merge(
					array( Rule::DISCOUNT_GLOBAL => $global_discount_label ),
					$discount_types
				),
			)
		);
		?>

		<div class="salemint-bogo-discount-value"<?php echo Rule::DISCOUNT_PERCENT === $discount_type ? '' : ' style="display:none"'; ?>>
			<?php
			woocommerce_wp_text_input(
				array(
					'id'                => Rule::META_DISCOUNT_VALUE,
					'label'             => __( 'Discount %', 'salemint-buy-one-get-one-for-woocommerce' ),
					'description'       => __( 'Percentage off the free units, from 1 to 100. 100 makes them free.', 'salemint-buy-one-get-one-for-woocommerce' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'value'             => $discount_value,
					'custom_attributes' => array(
						'min'  => '1',
						'max'  => '100',
						'step' => 'any',
					),
				)
			);
			?>
		</div>

		<?php if ( '' !== $schedule_notice ) : ?>
			<p class="form-field salemint-bogo-schedule-notice">
				<span class="notice notice-info inline" style="display:block;margin:0;padding:6px 12px;">
					<?php echo esc_html( $schedule_notice ); ?>
				</span>
			</p>
		<?php endif; ?>

		<?php
		woocommerce_wp_text_input(
			array(
				'id'                => Rule::META_START_DATE,
				'label'             => __( 'Offer starts', 'salemint-buy-one-get-one-for-woocommerce' ),
				'description'       => __( 'Optional. The offer starts at 00:00 on this day, store time. Leave empty to start now.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc_tip'          => true,
				'type'              => 'date',
				'value'             => $start_date,
				'placeholder'       => 'YYYY-MM-DD',
				'custom_attributes' => array(
					'pattern' => '[0-9]{4}-[0-9]{2}-[0-9]{2}',
				),
			)
		);

		woocommerce_wp_text_input(
			array(
				'id'                => Rule::META_END_DATE,
				'label'             => __( 'Offer ends', 'salemint-buy-one-get-one-for-woocommerce' ),
				'description'       => __( 'Optional. The offer ends at 23:59:59 on this day, store time. Leave empty to run with no end.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc_tip'          => true,
				'type'              => 'date',
				'value'             => $end_date,
				'placeholder'       => 'YYYY-MM-DD',
				'custom_attributes' => array(
					'pattern' => '[0-9]{4}-[0-9]{2}-[0-9]{2}',
				),
			)
		);

		woocommerce_wp_select(
			array(
				'id'          => Rule::META_MESSAGE,
				'label'       => __( 'Message', 'salemint-buy-one-get-one-for-woocommerce' ),
				'description' => __( 'The offer message on this product\'s page. Hiding it doesn\'t switch the offer off.', 'salemint-buy-one-get-one-for-woocommerce' ),
				'desc_tip'    => true,
				'value'       => $message,
				'options'     => $message_options,
			)
		);
		?>

		<?php
		/**
		 * Fires at the end of the BOGO panel's options, so later features
		 * and Pro can add their own fields to the tab.
		 *
		 * @since 1.0.0
		 *
		 * @param \WC_Product $product Product being edited.
		 */
		do_action( 'salemint_bogo_product_options', $product );
		?>
	</div>
</div>
