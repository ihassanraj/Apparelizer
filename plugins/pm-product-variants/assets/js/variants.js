/**
 * Plugin A frontend JS — swatch interaction, gallery, and color event dispatch.
 *
 * Emits `pm:color-changed` on document with detail = { slug, hex, views }.
 * Plugin C and Plugin B subscribe; no AJAX needed because window.PMVariants
 * holds the full color dictionary (localized by Plugin A on page load).
 */
( function () {
	'use strict';

	/* ------------------------------------------------------------------ */
	/*  Swatch grid                                                        */
	/* ------------------------------------------------------------------ */

	var swatchContainer, swatches, colorLabel;

	function initSwatches() {
		swatchContainer = document.querySelector( '[data-pm-swatches]' );
		if ( ! swatchContainer ) {
			return;
		}

		colorLabel = swatchContainer.querySelector( '[data-pm-color-label]' );
		swatches   = Array.from( swatchContainer.querySelectorAll( '.pm-swatch' ) );

		if ( ! swatches.length ) {
			return;
		}

		swatchContainer.addEventListener( 'click', handleSwatchClick );
		swatchContainer.addEventListener( 'keydown', handleSwatchKeydown );
		swatchContainer.addEventListener( 'mouseover', handleSwatchPrefetch );
		swatchContainer.addEventListener( 'focusin', handleSwatchPrefetch );

		var selected = swatchContainer.querySelector( '.pm-swatch--selected' );
		if ( selected ) {
			dispatchColorChange( selected );
		}
	}

	/*
	 * Hover / focus prefetch — when the user dwells on a swatch for ~150ms,
	 * fetch only its front view in the background so the click feels instant.
	 *
	 * Why dwell, why front-only:
	 *   - Browsers open ~6 concurrent connections per host. Firing 4 view
	 *     requests per swatch hover on a 55-color grid floods that limit and
	 *     pushes the image we actually need next behind speculative ones.
	 *   - A mouse sweep across the grid would otherwise fire ~220 requests in
	 *     under a second. The 150 ms dwell filters intentional hovers from
	 *     incidental sweeps.
	 *   - The front view is what the gallery main image and designer thumbnail
	 *     show on click. Back / sleeves get fetched on demand when the user
	 *     opens the designer or clicks a side tab.
	 */
	var prefetched     = Object.create( null );
	var prefetchTimer  = 0;
	var PREFETCH_DWELL = 150;

	function handleSwatchPrefetch( e ) {
		var btn = e.target.closest && e.target.closest( '.pm-swatch' );
		if ( ! btn ) { return; }
		var slug = btn.getAttribute( 'data-slug' );
		if ( ! slug || prefetched[ slug ] ) { return; }

		if ( prefetchTimer ) { clearTimeout( prefetchTimer ); }
		prefetchTimer = setTimeout( function () {
			prefetchTimer = 0;
			if ( prefetched[ slug ] ) { return; }
			var views = lookupViews( slug );
			if ( ! views || ! views.front ) { return; }
			prefetched[ slug ] = true;
			var img = new Image();
			img.decoding = 'async';
			img.src = views.front;
		}, PREFETCH_DWELL );
	}

	function lookupViews( slug ) {
		if ( ! window.PMVariants || ! window.PMVariants.variants ) { return null; }
		for ( var i = 0; i < window.PMVariants.variants.length; i++ ) {
			if ( window.PMVariants.variants[ i ].id === slug ) {
				return window.PMVariants.variants[ i ].images || null;
			}
		}
		return null;
	}

	function handleSwatchClick( e ) {
		var btn = e.target.closest( '.pm-swatch' );
		if ( ! btn || btn.classList.contains( 'pm-swatch--selected' ) ) {
			return;
		}
		selectSwatch( btn );
	}

	function handleSwatchKeydown( e ) {
		var current = document.activeElement;
		if ( ! current || ! current.classList.contains( 'pm-swatch' ) ) {
			return;
		}

		var idx  = swatches.indexOf( current );
		var next = -1;
		var cols = getGridColumns();

		switch ( e.key ) {
			case 'ArrowRight':
				next = idx + 1 < swatches.length ? idx + 1 : 0;
				break;
			case 'ArrowLeft':
				next = idx - 1 >= 0 ? idx - 1 : swatches.length - 1;
				break;
			case 'ArrowDown':
				next = idx + cols < swatches.length ? idx + cols : idx;
				break;
			case 'ArrowUp':
				next = idx - cols >= 0 ? idx - cols : idx;
				break;
			case 'Home':
				next = 0;
				break;
			case 'End':
				next = swatches.length - 1;
				break;
			case ' ':
			case 'Enter':
				e.preventDefault();
				selectSwatch( current );
				return;
			default:
				return;
		}

		e.preventDefault();
		if ( next >= 0 && next < swatches.length ) {
			swatches[ next ].focus();
		}
	}

	function selectSwatch( btn ) {
		swatches.forEach( function ( s ) {
			s.classList.remove( 'pm-swatch--selected' );
			s.setAttribute( 'aria-checked', 'false' );
			s.setAttribute( 'tabindex', '-1' );
		} );

		btn.classList.add( 'pm-swatch--selected' );
		btn.setAttribute( 'aria-checked', 'true' );
		btn.setAttribute( 'tabindex', '0' );
		btn.focus();

		if ( colorLabel ) {
			colorLabel.textContent = btn.getAttribute( 'data-label' ) || '';
		}

		dispatchColorChange( btn );
	}

	function dispatchColorChange( btn ) {
		var slug  = btn.getAttribute( 'data-slug' ) || '';
		var hex   = btn.getAttribute( 'data-hex' ) || '';
		var views = lookupViews( slug ) || { front: '', back: '', leftSleeve: '', rightSleeve: '' };

		document.dispatchEvent(
			new CustomEvent( 'pm:color-changed', {
				detail: { slug: slug, hex: hex, views: views }
			} )
		);
	}

	function getGridColumns() {
		if ( ! swatches.length ) {
			return 1;
		}
		var firstTop = swatches[ 0 ].getBoundingClientRect().top;
		for ( var i = 1; i < swatches.length; i++ ) {
			if ( swatches[ i ].getBoundingClientRect().top !== firstTop ) {
				return i;
			}
		}
		return swatches.length;
	}

	/* ------------------------------------------------------------------ */
	/*  Gallery                                                            */
	/* ------------------------------------------------------------------ */

	var gallery, mainImg, thumbs, viewKeys, currentViewIdx;
	var currentViews = {};

	function initGallery() {
		gallery = document.querySelector( '[data-pm-gallery]' );
		if ( ! gallery ) {
			return;
		}

		mainImg  = gallery.querySelector( '[data-pm-gallery-main]' );
		thumbs   = Array.from( gallery.querySelectorAll( '[data-pm-gallery-thumb]' ) );
		viewKeys = thumbs.map( function ( t ) { return t.getAttribute( 'data-view' ); } );
		currentViewIdx = 0;

		thumbs.forEach( function ( thumb ) {
			currentViews[ thumb.getAttribute( 'data-view' ) ] = thumb.getAttribute( 'data-src' ) || '';
		} );

		gallery.addEventListener( 'click', handleGalleryClick );

		document.addEventListener( 'pm:color-changed', handleColorChanged );
	}

	function handleGalleryClick( e ) {
		var thumb = e.target.closest( '[data-pm-gallery-thumb]' );
		if ( thumb ) {
			var idx = thumbs.indexOf( thumb );
			if ( idx >= 0 ) {
				showView( idx );
			}
			return;
		}

		if ( e.target.closest( '[data-pm-gallery-prev]' ) ) {
			showView( currentViewIdx - 1 < 0 ? viewKeys.length - 1 : currentViewIdx - 1 );
			return;
		}

		if ( e.target.closest( '[data-pm-gallery-next]' ) ) {
			showView( ( currentViewIdx + 1 ) % viewKeys.length );
		}
	}

	function showView( idx ) {
		currentViewIdx = idx;
		var key = viewKeys[ idx ];
		var url = currentViews[ key ] || '';

		if ( mainImg && url ) {
			mainImg.src = url;
			mainImg.alt = ( thumbs[ idx ] ? thumbs[ idx ].getAttribute( 'aria-label' ) : key );
		}

		thumbs.forEach( function ( t, i ) {
			if ( i === idx ) {
				t.classList.add( 'pm-gallery__thumb--active' );
				t.setAttribute( 'aria-selected', 'true' );
			} else {
				t.classList.remove( 'pm-gallery__thumb--active' );
				t.setAttribute( 'aria-selected', 'false' );
			}
		} );
	}

	function handleColorChanged( e ) {
		var views = e.detail && e.detail.views ? e.detail.views : {};

		for ( var i = 0; i < thumbs.length; i++ ) {
			var key = viewKeys[ i ];
			var url = views[ key ] || '';
			currentViews[ key ] = url;

			var img = thumbs[ i ].querySelector( 'img' );
			if ( img && url ) {
				img.src = thumbUrl( url );
			}
		}

		showView( currentViewIdx );
	}

	/*
	 * Mirror of PM\Shared\Helpers::thumbnail_url() in JS. Server-side template
	 * rendering already swaps /500.png → /150.png for the initial thumb strip,
	 * but the variants blob localized to window.PMVariants holds full-size
	 * URLs (designer and main image both need 500). Without this rewrite, the
	 * first color change reverts thumbs to 500.png — ~380 KB of wasted fetch
	 * per color swap from a slow origin, exactly when inksoft's throttling
	 * kicks in. Inert for any URL that isn't an inksoft /500.png — media
	 * library / S3 / future locally-hosted URLs pass through unchanged.
	 */
	function thumbUrl( url ) {
		if ( ! url ) { return ''; }
		if ( url.indexOf( 'stores.inksoft.com' ) === -1 ) { return url; }
		return url.replace( /\/500\.png(\?.*)?$/, '/150.png$1' );
	}

	/* ------------------------------------------------------------------ */
	/*  Hidden color input (cart meta)                                      */
	/* ------------------------------------------------------------------ */

	function initColorInput() {
		document.addEventListener( 'pm:color-changed', function ( e ) {
			var slug  = e.detail && e.detail.slug ? e.detail.slug : '';
			var input = document.querySelector( '[data-pm-color-input]' );
			if ( input ) {
				input.value = slug;
			}
		} );
	}

	/* ------------------------------------------------------------------ */
	/*  Boot                                                               */
	/* ------------------------------------------------------------------ */

	function init() {
		initSwatches();
		initGallery();
		initColorInput();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
