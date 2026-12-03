<?php
/**
 * Badge under a free line on the admin order screen: "Free item" or
 * "BOGO item: 50% off", and the unit price before the discount.
 *
 * This template can be overridden by copying it to
 * yourtheme/salemint-bogo/admin/order-item-badge.php.
 *
 * @package SaleMint\BOGO\Templates
 *
 * @var \WC_Order_Item_Product $item                Free order line.
 * @var string                 $label               Badge text.
 * @var string                 $original_price_html Formatted original unit price, empty when it is 0.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="salemint-bogo-order-item">
	<mark class="salemint-bogo-order-item__badge"><?php echo esc_html( $label ); ?></mark>
	<?php if ( '' !== $original_price_html ) : ?>
		<span class="salemint-bogo-order-item__original">
			<?php
			/* translators: %s: original unit price. */
			printf( esc_html__( 'Original price: %s', 'salemint-buy-one-get-one-for-woocommerce' ), wp_kses_post( $original_price_html ) );
			?>
		</span>
	<?php endif; ?>
</div>
