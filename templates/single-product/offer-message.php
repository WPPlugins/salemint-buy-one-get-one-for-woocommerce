<?php
/**
 * BOGO offer message on the single product page, e.g. "Buy 2, get 1 free!".
 *
 * This template can be overridden by copying it to
 * yourtheme/salemint-bogo/single-product/offer-message.php.
 *
 * @package SaleMint\BOGO\Templates
 * @version 1.0.0
 *
 * @var \WC_Product|null $product      Product the page is for. Null in the settings preview.
 * @var array            $rule         Rule from Rule::for_product(), or sample values in the preview.
 * @var string           $template     Template key: simple, gift, badge or minimal.
 * @var \WC_Product|null $free_product Product given away. Null in the settings preview.
 * @var string           $message      Message text, already escaped. The gift template links to the free product.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="salemint-bogo-offer-message salemint-bogo-offer-message--<?php echo esc_attr( $template ); ?>">
	<p><?php echo wp_kses_post( $message ); ?></p>
</div>
