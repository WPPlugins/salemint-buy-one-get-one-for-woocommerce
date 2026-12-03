/**
 * Product data > BOGO tab: show the offer fields only while the offer is
 * enabled, the quantity fields only for Custom quantities, the free
 * product search only for "A different product", the discount percentage
 * only for "Percentage off", and the sold-individually
 * warning only while "Sold individually" is checked with "Same product".
 * The end date picker can't go before the start date.
 */
( function () {
	'use strict';

	function toggle( element, visible ) {
		if ( element ) {
			element.style.display = visible ? '' : 'none';
		}
	}

	function init() {
		var panel = document.getElementById( 'salemint_bogo_product_data' );

		if ( ! panel ) {
			return;
		}

		var enabled = document.getElementById( '_salemint_bogo_enabled' );
		var soldIndividually = document.getElementById( '_sold_individually' );
		var options = panel.querySelector( '.salemint-bogo-options' );
		var customQty = panel.querySelector( '.salemint-bogo-custom-qty' );
		var freeProduct = panel.querySelector( '.salemint-bogo-free-product' );
		var discountValue = panel.querySelector(
			'.salemint-bogo-discount-value'
		);
		var warning = panel.querySelector(
			'.salemint-bogo-sold-individually-warning'
		);
		var startDate = document.getElementById( '_salemint_bogo_start_date' );
		var endDate = document.getElementById( '_salemint_bogo_end_date' );

		function sync() {
			var source = panel.querySelector(
				'input[name="_salemint_bogo_qty_source"]:checked'
			);

			var freeType = panel.querySelector(
				'input[name="_salemint_bogo_free_type"]:checked'
			);
			var isOther = !! freeType && 'other' === freeType.value;
			var discountType = panel.querySelector(
				'input[name="_salemint_bogo_discount_type"]:checked'
			);

			toggle( options, enabled && enabled.checked );
			toggle( customQty, !! source && 'custom' === source.value );
			toggle( freeProduct, isOther );
			toggle(
				discountValue,
				!! discountType && 'percent' === discountType.value
			);

			if ( soldIndividually ) {
				toggle( warning, soldIndividually.checked && ! isOther );
			}

			if ( startDate && endDate ) {
				endDate.min = startDate.value;
			}
		}

		panel.addEventListener( 'change', sync );

		if ( soldIndividually ) {
			soldIndividually.addEventListener( 'change', sync );
		}

		sync();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
