<?php
/**
 * All our plugins custom functions.
 *
 * @package SaleMint\BOGO
 *
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Directory inside the active (child) theme where the plugin's templates
 * can be overridden, relative to the theme root, e.g.
 * yourtheme/salemint-bogo/single-product/offer-message.php.
 *
 * @since 1.0.0
 *
 * @return string Theme-relative path with a trailing slash.
 */
function salemint_bogo_theme_template_path() {
	/**
	 * Filter the theme-relative directory searched for template overrides.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path Theme-relative path with a trailing slash.
	 */
	return trailingslashit( apply_filters( 'salemint_bogo_theme_template_path', 'salemint-bogo/' ) );
}

/**
 * Get other templates (e.g. product attributes) passing attributes and including the file.
 *
 * @param mixed  $template_name Template Name.
 * @param array  $args          (default: array()) arguments.
 * @param string $template_path (default: '').
 * @param string $default_path  (default: '').
 *
 * @since 1.0.0
 *
 * @return void
 */
function salemint_bogo_get_template( $template_name, $args = array(), $template_path = '', $default_path = '' ) {
	if ( $args && is_array( $args ) ) {
	  extract( $args ); //phpcs:ignore
	}

	$extension = salemint_bogo_get_extension( $template_name ) ? '' : '.php';

	$located = salemint_bogo_locate_template( $template_name . $extension, $template_path, $default_path );

	if ( ! file_exists( $located ) ) {
		_doing_it_wrong( __FUNCTION__, sprintf( '<code>%s</code> does not exist.', esc_html( $located ) ), '2.1' );

		return;
	}

	do_action( 'salemint_bogo_before_template_part', $template_name, $template_path, $located, $args );

	include $located;

	do_action( 'salemint_bogo_after_template_part', $template_name, $template_path, $located, $args );
}

/**
 * Locate a template and return the path for inclusion.
 *
 * This is the load order:
 *
 *      yourtheme       /   $template_path  /   $template_name
 *      $default_path   /   $template_name
 *
 * @param mixed  $template_name Template name.
 * @param string $template_path Theme-relative directory to look in (default: salemint_bogo_theme_template_path()).
 * @param string $default_path  Plugin directory to fall back to (default: SALEMINT_BOGO_TEMPLATE_PATH).
 *
 * @since 1.0.0
 *
 * @return string
 */
function salemint_bogo_locate_template( $template_name, $template_path = '', $default_path = '' ) {
	if ( ! $template_path ) {
		$template_path = salemint_bogo_theme_template_path();
	}

	if ( ! $default_path ) {
		$default_path = SALEMINT_BOGO_TEMPLATE_PATH;
	}

	// Look within passed path within the theme - this is priority.
	$template = locate_template(
		array(
			trailingslashit( $template_path ) . $template_name,
		)
	);

	// Get default template.
	if ( ! $template ) {
		$template = $default_path . $template_name;
	}

	// Return what we found.
	return apply_filters( 'salemint_bogo_locate_template', $template, $template_name, $template_path );
}

/**
 * Get filename extension.
 *
 * @param string $file_name File name.
 *
 * @since 1.0.0
 *
 * @return false|string
 */
function salemint_bogo_get_extension( $file_name ) {
	$n = strrpos( $file_name, '.' );

	return ( false === $n ) ? '' : substr( $file_name, $n + 1 );
}

/**
 * Whether a cart item is a free BOGO line added by the cart engine.
 *
 * @param array $cart_item Cart item.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function salemint_bogo_is_free_cart_item( array $cart_item ): bool {
	return isset( $cart_item[ \SaleMint\BOGO\Cart_Engine::CART_ITEM_KEY ] );
}

/**
 * Whether an order line item is a free BOGO line recorded at checkout.
 *
 * @param WC_Order_Item_Product $item Order line item. Anything else is never free.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function salemint_bogo_is_free_order_item( $item ): bool {
	return $item instanceof WC_Order_Item_Product && 'yes' === $item->get_meta( \SaleMint\BOGO\Order_Items::META_FREE );
}
