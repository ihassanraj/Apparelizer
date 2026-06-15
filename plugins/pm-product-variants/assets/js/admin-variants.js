/**
 * PM Variants — admin meta box interactions.
 *
 * Handles: WP media uploader per image slot, hex → swatch live preview,
 * add / delete variant rows, and row-index re-numbering.
 */
( function ( $ ) {
	'use strict';

	var $tbody;
	var rowTemplate;

	/* ------------------------------------------------------------------ */
	/*  Initialise                                                         */
	/* ------------------------------------------------------------------ */

	var hasEyeDropper = typeof window.EyeDropper === 'function';

	$( function () {
		$tbody      = $( '#pm-mb-tbody' );
		rowTemplate = $( '#tmpl-pm-variant-row' ).html() || '';

		$( '#pm-mb-add' ).on( 'click', addRow );
		$tbody.on( 'click', '.pm-mb__delete', deleteRow );
		$tbody.on( 'click', '.pm-mb__upload-btn', openMedia );
		$tbody.on( 'click', '.pm-mb__remove-img', removeImage );
		$tbody.on( 'click', '.pm-mb__eyedropper', openEyeDropper );
		$tbody.on( 'input', '.pm-mb__input-hex', liveHex );
		$tbody.on( 'input', '.pm-mb__input-label', autoSlug );

		initColorPickers( $tbody );
		revealEyeDroppers( $tbody );
		updateCount();
	} );

	/* ------------------------------------------------------------------ */
	/*  Eyedropper — pick color from anywhere on the page                   */
	/* ------------------------------------------------------------------ */

	/*
	 * EyeDropper API is Chromium-only (Chrome 95+, Edge, Brave, Opera). The
	 * `hidden` attribute on the button is removed only when the browser
	 * supports the API — Safari / Firefox simply never see the button, so the
	 * wpColorPicker + hex typing remain their fallback paths. Same-window only
	 * by design (security): the user clicks the dropper, the cursor turns into
	 * a magnifier, and any pixel inside the current browser window — including
	 * the variant images in the same row — is fair game.
	 */
	function revealEyeDroppers( $scope ) {
		if ( ! hasEyeDropper ) {
			return;
		}
		$scope.find( '.pm-mb__eyedropper' ).removeAttr( 'hidden' );
	}

	function openEyeDropper( e ) {
		e.preventDefault();
		if ( ! hasEyeDropper ) {
			return;
		}
		var $btn = $( this );
		var $row = $btn.closest( '.pm-mb__row' );
		var $hex = $row.find( '.pm-mb__input-hex' );

		var dropper = new window.EyeDropper();
		dropper.open()
			.then( function ( result ) {
				var hex = ( result.sRGBHex || '' ).toUpperCase();
				if ( ! /^#[0-9A-F]{6}$/.test( hex ) ) {
					return;
				}
				// Update the input value, sync wpColorPicker if present, and
				// repaint the row dot. Setting via the iris API keeps the
				// color square button in sync; the trailing change trigger
				// fires liveHex too so every preview converges.
				$hex.val( hex );
				if ( $hex.hasClass( 'wp-color-picker' ) && typeof $hex.iris === 'function' ) {
					$hex.iris( 'color', hex );
				}
				$row.find( '.pm-mb__dot' ).css( 'background', hex );
				$hex.trigger( 'change' );
			} )
			.catch( function () {
				// User pressed Esc or clicked outside — no-op.
			} );
	}

	/* ------------------------------------------------------------------ */
	/*  wp-color-picker init                                                */
	/* ------------------------------------------------------------------ */

	/*
	 * Attach the WordPress color picker to every hex input in $scope.
	 *
	 * Idempotent — skips inputs that already carry the .wp-color-picker class
	 * so re-running on a newly-cloned row (see addRow) doesn't double-wrap. The
	 * change callback mirrors the existing liveHex behavior so the row's dot
	 * preview updates whether the admin types a hex or picks one from the UI.
	 */
	function initColorPickers( $scope ) {
		if ( typeof $.fn.wpColorPicker !== 'function' ) {
			return;
		}
		$scope.find( '.pm-mb__input-hex' ).each( function () {
			var $input = $( this );
			if ( $input.hasClass( 'wp-color-picker' ) ) {
				return;
			}
			$input.wpColorPicker( {
				change: function ( event, ui ) {
					var color = ui.color.toString();
					$( event.target )
						.closest( '.pm-mb__row' )
						.find( '.pm-mb__dot' )
						.css( 'background', color );
				}
			} );
		} );
	}

	/* ------------------------------------------------------------------ */
	/*  Add variant row                                                    */
	/* ------------------------------------------------------------------ */

	function addRow() {
		var nextIndex = $tbody.find( '.pm-mb__row' ).length;
		var html      = rowTemplate.replace( /__INDEX__/g, nextIndex );
		var $row      = $( html );

		$row.find( '.pm-mb__input-label' ).val( '' );
		$row.find( '.pm-mb__input-id' ).val( '' );
		$row.find( '.pm-mb__input-hex' ).val( '#cccccc' );
		$row.find( '.pm-mb__dot' ).css( 'background', '#cccccc' );
		$row.find( 'input[type="checkbox"]' ).prop( 'checked', true );

		$tbody.append( $row );
		reindex();
		updateCount();
		initColorPickers( $row );
		revealEyeDroppers( $row );

		$row.find( '.pm-mb__input-label' ).trigger( 'focus' );
	}

	/* ------------------------------------------------------------------ */
	/*  Delete variant row                                                 */
	/* ------------------------------------------------------------------ */

	function deleteRow() {
		var $row = $( this ).closest( '.pm-mb__row' );

		if ( ! window.confirm( 'Delete this color variant?' ) ) {
			return;
		}

		$row.remove();
		reindex();
		updateCount();

		// If the deleted row was the default, auto-select the first remaining.
		if ( $tbody.find( 'input[name="pm_default"]:checked' ).length === 0 ) {
			$tbody.find( 'input[name="pm_default"]' ).first().prop( 'checked', true );
		}
	}

	/* ------------------------------------------------------------------ */
	/*  Re-index form field names after add / delete                       */
	/* ------------------------------------------------------------------ */

	function reindex() {
		$tbody.find( '.pm-mb__row' ).each( function ( i ) {
			var $row = $( this );
			$row.attr( 'data-index', i );

			$row.find( '[name]' ).each( function () {
				var name = $( this ).attr( 'name' );
				if ( name && name.indexOf( 'pm_variants[' ) === 0 ) {
					$( this ).attr( 'name', name.replace( /pm_variants\[\d+\]/, 'pm_variants[' + i + ']' ) );
				}
			} );
		} );
	}

	/* ------------------------------------------------------------------ */
	/*  Variant count label                                                */
	/* ------------------------------------------------------------------ */

	function updateCount() {
		var n = $tbody.find( '.pm-mb__row' ).length;
		$( '.pm-mb__count' ).text( n + ' color variants' );
	}

	/* ------------------------------------------------------------------ */
	/*  Hex → swatch dot live preview                                      */
	/* ------------------------------------------------------------------ */

	function liveHex() {
		var val  = $( this ).val().trim();
		var $dot = $( this ).closest( '.pm-mb__row' ).find( '.pm-mb__dot' );

		if ( /^#[0-9A-Fa-f]{6}$/.test( val ) ) {
			$dot.css( 'background', val );
		}
	}

	/* ------------------------------------------------------------------ */
	/*  Auto-generate slug from label for new variants                     */
	/* ------------------------------------------------------------------ */

	function autoSlug() {
		var $row  = $( this ).closest( '.pm-mb__row' );
		var $id   = $row.find( '.pm-mb__input-id' );
		var $radio = $row.find( 'input[name="pm_default"]' );

		// Only auto-generate for new variants (no data-locked attribute).
		if ( $id.attr( 'data-locked' ) ) {
			return;
		}

		var label = $( this ).val();
		var slug  = label.toLowerCase()
			.replace( /[^a-z0-9]+/g, '-' )
			.replace( /(^-|-$)/g, '' );

		$id.val( slug );
		$radio.val( slug );
	}

	/* ------------------------------------------------------------------ */
	/*  WP Media uploader                                                  */
	/* ------------------------------------------------------------------ */

	function openMedia( e ) {
		e.preventDefault();

		var $btn  = $( this );
		var $slot = $btn.closest( '.pm-mb__view-slot' );
		var $url  = $slot.find( '.pm-mb__view-url' );

		var frame = wp.media( {
			title:    PMVariantsAdmin.mediaTitle || 'Select image',
			button:   { text: PMVariantsAdmin.mediaButton || 'Use this image' },
			multiple: false,
			library:  { type: 'image' }
		} );

		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			var imgUrl     = attachment.sizes && attachment.sizes.thumbnail
				? attachment.sizes.thumbnail.url
				: attachment.url;

			$url.val( attachment.url );
			$btn.html( '<img src="' + imgUrl + '" alt="" class="pm-mb__thumb">' );
			$slot.find( '.pm-mb__remove-img' ).removeClass( 'hidden' );
		} );

		frame.open();
	}

	/* ------------------------------------------------------------------ */
	/*  Remove image                                                       */
	/* ------------------------------------------------------------------ */

	function removeImage( e ) {
		e.preventDefault();

		var $slot = $( this ).closest( '.pm-mb__view-slot' );

		$slot.find( '.pm-mb__view-url' ).val( '' );
		$slot.find( '.pm-mb__upload-btn' ).html( '<span class="dashicons dashicons-format-image"></span>' );
		$( this ).addClass( 'hidden' );
	}

}( jQuery ) );
