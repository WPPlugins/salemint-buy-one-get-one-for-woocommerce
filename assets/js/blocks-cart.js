/**
 * Cart, Checkout and Mini-Cart blocks: label free BOGO lines "Free" or
 * "50% off", give them the salemint-bogo-free-item class and hide their
 * remove link, from the `salemint-bogo` data the plugin adds to each
 * Store API cart item. The quantity selector is hidden by the Store API
 * itself, which reports a free line's quantity as not editable.
 *
 * Also shows the plugin's notices from the latest Store API cart
 * response ("You got 1 × Cap free!"), which the Store API doesn't show.
 *
 * Without the checkout filters API (old WooCommerce) the free line still
 * works and has the right price; only the label and hidden link are
 * missing.
 */
( function () {
	'use strict';

	var NAMESPACE = 'salemint-bogo';
	var wc = window.wc || {};
	var blocksCheckout = wc.blocksCheckout || {};
	var registerFilters =
		blocksCheckout.registerCheckoutFilters ||
		blocksCheckout.__experimentalRegisterCheckoutFilters;

	function getData( extensions ) {
		return extensions && extensions[ NAMESPACE ]
			? extensions[ NAMESPACE ]
			: null;
	}

	function getFreeData( extensions ) {
		var data = getData( extensions );

		return data && data.is_free ? data : null;
	}

	if ( 'function' === typeof registerFilters ) {
		registerFilters( NAMESPACE, {
			cartItemClass: function ( value, extensions ) {
				if ( ! getFreeData( extensions ) ) {
					return value;
				}

				return ( value ? value + ' ' : '' ) + 'salemint-bogo-free-item';
			},
			itemName: function ( value, extensions ) {
				var data = getFreeData( extensions );

				if ( ! data || ! data.label ) {
					return value;
				}

				return value + ' – ' + data.label;
			},
			showRemoveItemLink: function ( value, extensions ) {
				var data = getFreeData( extensions );

				return data && ! data.removable ? false : value;
			},
		} );
	}

	var wpData = window.wp && window.wp.data;

	if ( ! wpData || 'function' !== typeof wpData.subscribe ) {
		return;
	}

	function getNoticeContext() {
		if ( document.querySelector( '.wp-block-woocommerce-checkout' ) ) {
			return 'wc/checkout';
		}

		if ( document.querySelector( '.wp-block-woocommerce-cart' ) ) {
			return 'wc/cart';
		}

		return '';
	}

	function noticeId( message ) {
		var hash = 0;

		for ( var i = 0; i < message.length; i++ ) {
			hash = ( ( hash << 5 ) - hash + message.charCodeAt( i ) ) | 0;
		}

		return NAMESPACE + '-' + ( hash >>> 0 ).toString( 36 );
	}

	var lastCart = null;

	wpData.subscribe( function () {
		var store = wpData.select( 'wc/store/cart' );
		var cart = store && store.getCartData ? store.getCartData() : null;

		// Each Store API response replaces the cart data object.
		if ( ! cart || cart === lastCart ) {
			return;
		}

		lastCart = cart;

		var data = getData( cart.extensions );
		var context = getNoticeContext();

		if ( ! data || ! data.notices || ! data.notices.length || ! context ) {
			return;
		}

		var notices = wpData.dispatch( 'core/notices' );

		data.notices.forEach( function ( notice ) {
			if ( ! notice || ! notice.message ) {
				return;
			}

			notices.createNotice(
				'success' === notice.type ? 'success' : 'info',
				notice.message,
				{
					id: noticeId( notice.message ),
					context: context,
					isDismissible: true,
				}
			);
		} );
	} );
} )();
