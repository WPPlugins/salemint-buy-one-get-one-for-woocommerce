/**
 * WooCommerce > Settings > BOGO: dim the rule fields while the master
 * switch is off, show "Discount %" only for "Percentage off", and show
 * "Allowed coupons" only while coupons are blocked. The fields stay
 * editable so the rule can be prepared before offers go live. The offer
 * message fields show only while the message is on, and the preview shows
 * only the selected template.
 */
( function () {
	'use strict';

	function init() {
		var toggle = document.getElementById( 'salemint_bogo_enabled' );

		if ( ! toggle ) {
			return;
		}

		var rows = [];
		var discountType = document.getElementById(
			'salemint_bogo_discount_type'
		);
		var discountValue = document.getElementById(
			'salemint_bogo_discount_value'
		);
		var discountValueRow = discountValue
			? discountValue.closest( 'tr' )
			: null;
		var blockCoupons = document.getElementById(
			'salemint_bogo_block_coupons'
		);
		var allowedCoupons = document.getElementById(
			'salemint_bogo_allowed_coupons'
		);
		var allowedCouponsRow = allowedCoupons
			? allowedCoupons.closest( 'tr' )
			: null;
		var messageEnabled = document.getElementById(
			'salemint_bogo_message_enabled'
		);
		var messageTemplate = document.getElementById(
			'salemint_bogo_message_template'
		);
		var messageRows = [];
		var previews = document.querySelectorAll(
			'.salemint-bogo-message-preview'
		);

		document
			.querySelectorAll(
				'.salemint-bogo-message-field, .salemint-bogo-message-preview-row'
			)
			.forEach( function ( field ) {
				var row = field.closest( 'tr' );

				if ( row ) {
					messageRows.push( row );
				}
			} );

		document
			.querySelectorAll( '.salemint-bogo-qty' )
			.forEach( function ( field ) {
				var row = field.closest( 'tr' );

				if ( row ) {
					rows.push( row );
				}
			} );

		function sync() {
			rows.forEach( function ( row ) {
				row.style.opacity = toggle.checked ? '' : '0.5';
			} );

			if ( discountType && discountValueRow ) {
				discountValueRow.style.display =
					'percent' === discountType.value ? '' : 'none';
			}

			if ( blockCoupons && allowedCouponsRow ) {
				allowedCouponsRow.style.display = blockCoupons.checked
					? ''
					: 'none';
			}

			if ( messageEnabled ) {
				messageRows.forEach( function ( row ) {
					row.style.display = messageEnabled.checked ? '' : 'none';
				} );
			}

			if ( messageTemplate ) {
				previews.forEach( function ( preview ) {
					preview.style.display =
						messageTemplate.value ===
						preview.getAttribute( 'data-template' )
							? ''
							: 'none';
				} );
			}
		}

		initCouponSearch( allowedCoupons );

		toggle.addEventListener( 'change', sync );

		if ( discountType ) {
			discountType.addEventListener( 'change', sync );
		}

		if ( blockCoupons ) {
			blockCoupons.addEventListener( 'change', sync );
		}

		if ( messageEnabled ) {
			messageEnabled.addEventListener( 'change', sync );
		}

		if ( messageTemplate ) {
			messageTemplate.addEventListener( 'change', sync );
		}

		sync();
	}

	// "Allowed coupons": search the store's coupons as the admin types.
	function initCouponSearch( select ) {
		var params = window.salemintBogoSettings;
		var $ = window.jQuery;

		if ( ! select || ! params || ! $ || ! $.fn.selectWoo ) {
			return;
		}

		$( select ).selectWoo( {
			allowClear: true,
			placeholder: select.getAttribute( 'data-placeholder' ) || '',
			minimumInputLength: 1,
			width: 'resolve',
			language: {
				inputTooShort: function () {
					return params.inputTooShort;
				},
				noResults: function () {
					return params.noResults;
				},
				searching: function () {
					return params.searching;
				},
			},
			ajax: {
				url: params.ajaxUrl,
				dataType: 'json',
				delay: 250,
				cache: true,
				data: function ( query ) {
					return {
						term: query.term,
						action: params.searchAction,
						security: params.searchNonce,
					};
				},
				processResults: function ( data ) {
					return {
						results: Object.keys( data || {} ).map(
							function ( code ) {
								return { id: code, text: data[ code ] };
							}
						),
					};
				},
			},
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
