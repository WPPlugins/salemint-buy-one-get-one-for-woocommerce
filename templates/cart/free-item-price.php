<?php
/**
 * Price or subtotal of a free cart line: the original price struck
 * through, the discounted price (not shown when fully free), then the
 * "Free" or "50% off" badge.
 *
 * This template can be overridden by copying it to
 * yourtheme/salemint-bogo/cart/free-item-price.php.
 *
 * @package SaleMint\BOGO\Templates
 *
 * @var array  $cart_item           Free cart item.
 * @var string $original_price_html Formatted original price, empty when it is 0.
 * @var string $price_html          Formatted discounted price, empty for a fully free line.
 * @var string $label               Badge text.
 */

defined( 'ABSPATH' ) || exit;

if ( '' !== $original_price_html ) : ?>
<del aria-hidden="true"><?php echo wp_kses_post( $original_price_html ); ?></del>
<span class="screen-reader-text">
	<?php
	/* translators: %s: original price. */
	printf( esc_html__( 'Original price was: %s.', 'salemint-buy-one-get-one-for-woocommerce' ), esc_html( wp_strip_all_tags( $original_price_html ) ) );
	?>
</span>
<?php endif; ?>
<?php if ( ! empty( $price_html ) ) : ?>
<ins aria-hidden="true"><?php echo wp_kses_post( $price_html ); ?></ins>
<span class="screen-reader-text">
	<?php
	/* translators: %s: discounted price. */
	printf( esc_html__( 'Current price is: %s.', 'salemint-buy-one-get-one-for-woocommerce' ), esc_html( wp_strip_all_tags( $price_html ) ) );
	?>
</span>
<?php endif; ?>
<span class="salemint-bogo-free-badge"><?php echo esc_html( $label ); ?></span>
