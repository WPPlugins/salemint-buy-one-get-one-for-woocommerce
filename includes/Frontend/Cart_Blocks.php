<?php
/**
 * How free lines look in the Cart, Checkout and Mini-Cart blocks.
 *
 * @package SaleMint\BOGO\Frontend
 */

namespace SaleMint\BOGO\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class Cart_Blocks
 *
 * Loads `assets/js/blocks-cart.js` where a Cart, Checkout or Mini-Cart
 * block renders. The script labels free lines "Free" or "50% off", hides
 * their remove link and shows the plugin's Store API notices. It reads
 * the `salemint-bogo` data `Store_API` adds to the Store API responses.
 */
class Cart_Blocks {

	/**
	 * Script handle, registered in `Assets::get_scripts()`.
	 *
	 * @since 1.0.0
	 */
	const SCRIPT_HANDLE = 'salemint-bogo-blocks';

	/**
	 * Blocks that show cart lines.
	 *
	 * @since 1.0.0
	 */
	const BLOCKS = array( 'woocommerce/cart', 'woocommerce/checkout', 'woocommerce/mini-cart' );

	/**
	 * Cart_Blocks constructor.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'render_block', array( $this, 'render_block' ), 10, 2 );
	}

	/**
	 * Load the script when a block that shows cart lines renders.
	 *
	 * Block themes render the template before `wp_enqueue_scripts`, so the
	 * handle may not be registered yet. WordPress keeps a handle enqueued
	 * before it is registered and loads it once it is.
	 *
	 * @param string $block_content Block HTML.
	 * @param array  $block         Parsed block.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function render_block( $block_content, $block ) {
		$name = is_array( $block ) && isset( $block['blockName'] ) ? (string) $block['blockName'] : '';

		if ( in_array( $name, self::BLOCKS, true ) ) {
			wp_enqueue_script( self::SCRIPT_HANDLE );
		}

		return $block_content;
	}
}
