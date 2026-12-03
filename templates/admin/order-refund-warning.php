<?php
/**
 * Warning row in the admin order items table, shown only in the refund UI
 * (WooCommerce shows and hides `div.refund` with the refund inputs).
 *
 * This template can be overridden by copying it to
 * yourtheme/salemint-bogo/admin/order-refund-warning.php.
 *
 * @package SaleMint\BOGO\Templates
 *
 * @var \WC_Order $order Order.
 */

defined( 'ABSPATH' ) || exit;
?>
<tr class="salemint-bogo-refund-warning">
	<td colspan="100">
		<div class="refund" style="display: none;">
			<div class="notice notice-warning inline">
				<p><?php esc_html_e( 'This order includes free items earned by the products in it. If you refund those products, refund or return the free items as well if needed.', 'salemint-buy-one-get-one-for-woocommerce' ); ?></p>
			</div>
		</div>
	</td>
</tr>
