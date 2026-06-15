<?php
/**
 * Designer modal overlay.
 *
 * Rendered once per managed-product-page request, in wp_footer, by
 * PM_Designer_Frontend::render_modal(). Hidden via the `hidden` attribute
 * until JS opens it on a "Design Now" click.
 *
 * Layout (Phase-1 inspector pivot 2026-06-02):
 *   - Header (3 slots): ← Back to Products / centered brand logo / cart icon
 *   - Body grid:
 *       LEFT  — toolbar (Side, Select All, Clear, Undo, Redo, Zoom)
 *       MID   — canvas stage + side tabs
 *       RIGHT — inspector panel (5 child views toggled via data-pm-inspector)
 *   - Bottom action bar: product thumb + Colors / Save Design + Next Step
 *
 * Variables in scope (set by PM_Designer_Frontend::render_modal):
 *   - string $product_title  Title of the current product.
 *   - int    $resolved_id    Managed product post ID.
 *   - string $logo_url       Header brand-logo image URL ('' to skip rendering).
 *   - string $logo_alt       Alt text for the brand logo.
 *   - string $home_url       Where the brand logo's <a> points (home page).
 *   - string $cart_url       Where the header cart icon points (WC cart page).
 *
 * @package PM_Designer
 */

defined( 'ABSPATH' ) || exit;
?>
<div
	class="pm-designer-modal"
	id="pm-designer-modal"
	role="dialog"
	aria-modal="true"
	aria-labelledby="pm-designer-modal-title"
	hidden
>
	<div class="pm-designer-modal__backdrop" data-pm-designer-close></div>

	<div class="pm-designer-modal__dialog" role="document" data-pm-view="design">

		<header class="pm-designer-modal__header">
			<!-- Phase-1 inspector pivot (2026-06-02). Three slots: back-link
			     (closes modal — returns customer to product page), centered
			     brand logo (clicks → home), cart icon top-right (→ cart).
			     Title kept as screen-reader-text so aria-labelledby resolves. -->
			<h2 id="pm-designer-modal-title" class="screen-reader-text">
				<?php echo esc_html( $product_title ); ?>
			</h2>

			<div class="pm-designer-modal__header-left">
				<button
					type="button"
					class="pm-designer-modal__back"
					data-pm-designer-close
				>
					<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">
						<path d="M15 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					<span><?php esc_html_e( 'Back to Products', 'pm-designer' ); ?></span>
				</button>
			</div>

			<div class="pm-designer-modal__header-center">
				<?php if ( '' !== $logo_url ) : ?>
					<a
						href="<?php echo esc_url( $home_url ); ?>"
						class="pm-designer-modal__brand"
						aria-label="<?php esc_attr_e( 'Go to home page', 'pm-designer' ); ?>"
					>
						<img
							src="<?php echo esc_url( $logo_url ); ?>"
							alt="<?php echo esc_attr( $logo_alt ); ?>"
							class="pm-designer-modal__brand-logo"
						/>
					</a>
				<?php endif; ?>
				<!--
				Phase 8 (2026-06-03) — mobile-only title block. Hidden on
				desktop; shown only at ≤768 px so the customer sees what
				they're working on at a glance. Subtitle is JS-driven —
				"Saved Xs ago" when idle / "Text selected" / "Image selected"
				/ "Art selected" — updated from selection + save events.
				-->
				<div class="pm-designer-modal__header-title">
					<div class="pm-designer-modal__header-name"><?php echo esc_html( $product_title ); ?></div>
					<div class="pm-designer-modal__header-sub" id="pm-designer-header-sub"></div>
				</div>
			</div>

			<div class="pm-designer-modal__header-right">
				<a
					href="<?php echo esc_url( $cart_url ); ?>"
					class="pm-designer-modal__cart"
					aria-label="<?php esc_attr_e( 'View cart', 'pm-designer' ); ?>"
				>
					<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false">
						<path d="M3 4h2.5l2 12.5h11l2-9H7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
						<circle cx="10" cy="20" r="1.4" fill="currentColor"/>
						<circle cx="17" cy="20" r="1.4" fill="currentColor"/>
					</svg>
				</a>
			</div>
		</header>

		<div class="pm-designer-workspace">

			<!-- LEFT TOOLBAR -->
			<aside
				class="pm-designer-tools"
				aria-label="<?php esc_attr_e( 'Design tools', 'pm-designer' ); ?>"
			>
				<button
					type="button"
					class="pm-designer-tool"
					data-pm-tool="side"
					aria-label="<?php esc_attr_e( 'Cycle side', 'pm-designer' ); ?>"
				>
					<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
						<path d="M4 9a8 8 0 0 1 14-5l2 2m0-3v3h-3" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
						<path d="M20 15a8 8 0 0 1-14 5l-2-2m0 3v-3h3" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
					</svg>
					<span><?php esc_html_e( 'SIDE', 'pm-designer' ); ?></span>
				</button>

				<button
					type="button"
					class="pm-designer-tool"
					data-pm-tool="select-all"
					aria-label="<?php esc_attr_e( 'Select all objects', 'pm-designer' ); ?>"
				>
					<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
						<rect x="4" y="4" width="16" height="16" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-dasharray="2.5 2"/>
					</svg>
					<span><?php esc_html_e( 'SELECT ALL', 'pm-designer' ); ?></span>
				</button>

				<button
					type="button"
					class="pm-designer-tool"
					data-pm-tool="clear"
					aria-label="<?php esc_attr_e( 'Clear selected (Select All first to clear everything)', 'pm-designer' ); ?>"
				>
					<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
						<path d="M5 5l14 14M19 5L5 19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
						<rect x="4" y="4" width="16" height="16" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.4" opacity="0.4"/>
					</svg>
					<span><?php esc_html_e( 'CLEAR', 'pm-designer' ); ?></span>
				</button>

				<button
					type="button"
					class="pm-designer-tool"
					data-pm-tool="undo"
					aria-label="<?php esc_attr_e( 'Undo', 'pm-designer' ); ?>"
					disabled
				>
					<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
						<path d="M9 7L4 12l5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
						<path d="M4 12h10a6 6 0 0 1 0 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
					</svg>
					<span><?php esc_html_e( 'UNDO', 'pm-designer' ); ?></span>
				</button>

				<button
					type="button"
					class="pm-designer-tool"
					data-pm-tool="redo"
					aria-label="<?php esc_attr_e( 'Redo', 'pm-designer' ); ?>"
					disabled
				>
					<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
						<path d="M15 7l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
						<path d="M20 12H10a6 6 0 0 0 0 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
					</svg>
					<span><?php esc_html_e( 'REDO', 'pm-designer' ); ?></span>
				</button>

				<button
					type="button"
					class="pm-designer-tool"
					data-pm-tool="zoom"
					aria-label="<?php esc_attr_e( 'Toggle zoom', 'pm-designer' ); ?>"
				>
					<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
						<circle cx="11" cy="11" r="6" fill="none" stroke="currentColor" stroke-width="1.8"/>
						<path d="M16 16l4 4M8 11h6M11 8v6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
					</svg>
					<span><?php esc_html_e( 'ZOOM', 'pm-designer' ); ?></span>
				</button>
			</aside>

			<!-- CENTER STAGE -->
			<section class="pm-designer-stage-wrap">

				<!--
				The old contextual top-toolbar lived here through Phase 3. Deleted
				as part of Phase 4 (2026-06-03) — its functions (font picker, text
				color palette, flip/center/delete/layer-order) all live in the
				inspector now (layers ACTIONS row + edit-text + edit-image views).
				-->

				<div class="pm-designer-stage" id="pm-designer-stage">
					<!--
					Phase 8 (2026-06-03) mobile floating tool rails. Hidden on desktop
					via the default rule (.pm-designer-mobile-rail { display:none }),
					revealed inside @media (max-width:768px). Re-use the existing
					data-pm-tool attributes so the existing click + history-state
					handlers transparently sync both desktop AND mobile copies — no
					new JS needed for these buttons themselves.
					-->
					<div class="pm-designer-mobile-rail pm-designer-mobile-rail--left" aria-hidden="true">
						<button type="button" class="pm-designer-mobile-pill" data-pm-tool="side" aria-label="<?php esc_attr_e( 'Cycle side', 'pm-designer' ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 9a8 8 0 0 1 14-5l2 2m0-3v3h-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M20 15a8 8 0 0 1-14 5l-2-2m0 3v-3h3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
						</button>
						<button type="button" class="pm-designer-mobile-pill" data-pm-tool="select-all" aria-label="<?php esc_attr_e( 'Select all objects', 'pm-designer' ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="4" y="4" width="16" height="16" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-dasharray="2.5 2"/></svg>
						</button>
						<button type="button" class="pm-designer-mobile-pill" data-pm-tool="clear" aria-label="<?php esc_attr_e( 'Clear selected', 'pm-designer' ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 5l14 14M19 5L5 19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><rect x="4" y="4" width="16" height="16" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.4" opacity="0.4"/></svg>
						</button>
						<button type="button" class="pm-designer-mobile-pill" data-pm-tool="zoom" aria-label="<?php esc_attr_e( 'Toggle zoom', 'pm-designer' ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="6" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M16 16l4 4M8 11h6M11 8v6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
						</button>
					</div>
					<div class="pm-designer-mobile-rail pm-designer-mobile-rail--right" aria-hidden="true">
						<button type="button" class="pm-designer-mobile-pill" data-pm-tool="undo" aria-label="<?php esc_attr_e( 'Undo', 'pm-designer' ); ?>" disabled>
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 7L4 12l5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 12h10a6 6 0 0 1 0 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
						</button>
						<button type="button" class="pm-designer-mobile-pill" data-pm-tool="redo" aria-label="<?php esc_attr_e( 'Redo', 'pm-designer' ); ?>" disabled>
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M15 7l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M20 12H10a6 6 0 0 0 0 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
						</button>
					</div>

					<!-- Transient status toast — JS shows it for ~2.5s with a message when
					     an action can't run (e.g. Clear pressed with nothing selected).
					     Positioned over the stage so the customer's eye is already there. -->
					<div class="pm-designer-stage__toast" id="pm-designer-toast" role="status" aria-live="polite" hidden></div>
					<!-- Drag-and-drop hint — fades in only when the .pm-designer-stage--drop-active
					     class is on the stage (JS toggles on dragenter/dragleave). Phase 5 2026-06-03. -->
					<div class="pm-designer-stage__drop-hint" aria-hidden="true">
						<?php esc_html_e( 'Drop image here', 'pm-designer' ); ?>
					</div>
					<div class="pm-designer-stage__frame" id="pm-designer-stage-frame">
						<img
							class="pm-designer-shirt"
							id="pm-designer-shirt"
							alt=""
							hidden
						/>
						<canvas
							id="pm-designer-canvas"
							class="pm-designer-canvas"
							width="600"
							height="750"
						></canvas>
						<!--
						Day 8 print-area overlay. Positioned via inline left/top/width/height
						(% of frame) by paintPrintAreaForSide on every side switch. CSS hides
						in non-design views so the cart/summary preview stays clean. Captures
						no pointer events so clicks fall through to the fabric canvas.
						-->
						<div
							class="pm-designer-print-area"
							id="pm-designer-print-area"
							aria-hidden="true"
							hidden
						>
							<span class="pm-designer-print-area__label"><?php esc_html_e( 'Print area', 'pm-designer' ); ?></span>
						</div>
						<div class="pm-designer-stage__empty" hidden>
							<?php esc_html_e( 'No shirt image set for this color. Add front/back/sleeve images in WooCommerce → Apparelizer Variants.', 'pm-designer' ); ?>
						</div>
					</div>
				</div>

				<div
					class="pm-designer-sides"
					role="tablist"
					aria-label="<?php esc_attr_e( 'Choose side to design', 'pm-designer' ); ?>"
				>
					<button type="button" class="pm-designer-side" role="tab" data-pm-side="front"       aria-selected="true"><?php  esc_html_e( 'Front', 'pm-designer' ); ?></button>
					<button type="button" class="pm-designer-side" role="tab" data-pm-side="back"        aria-selected="false"><?php esc_html_e( 'Back', 'pm-designer' ); ?></button>
					<button type="button" class="pm-designer-side" role="tab" data-pm-side="leftSleeve"  aria-selected="false"><?php esc_html_e( 'Left Sleeve', 'pm-designer' ); ?></button>
					<button type="button" class="pm-designer-side" role="tab" data-pm-side="rightSleeve" aria-selected="false"><?php esc_html_e( 'Right Sleeve', 'pm-designer' ); ?></button>
				</div>

				<!--
				Phase 8 (2026-06-03) — mobile contextual area. Two modes toggled
				via data-pm-mode by JS based on selection:
				  - "actions"    → 4-tab bar (Upload / Text / Art / Saved)
				  - "contextual" → inline toolbar carrying the most-used controls
				    for the active object type (text font / color profile /
				    art colors / delete + a "More" button that expands the
				    Inspector view as a bottom sheet for sliders + heavier UI).
				Hidden on desktop via the default `.pm-designer-mobile-context
				{ display:none }` rule above the @media block.
				-->
				<div class="pm-designer-mobile-context" id="pm-designer-mobile-context" data-pm-mode="actions">
					<!-- ACTIONS mode: 4 tabs that open the corresponding sub-flow. -->
					<div class="pm-designer-mobile-actions">
						<button type="button" class="pm-designer-mobile-act" data-pm-action="upload-image">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="16" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="8.5" cy="9.5" r="1.6" fill="currentColor"/><path d="M5 18l5-5 4 3 3-3 3 3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
							<span><?php esc_html_e( 'Upload', 'pm-designer' ); ?></span>
						</button>
						<button type="button" class="pm-designer-mobile-act" data-pm-action="add-text">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 6h14M12 6v13M9 19h6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
							<span><?php esc_html_e( 'Text', 'pm-designer' ); ?></span>
						</button>
						<button type="button" class="pm-designer-mobile-act" data-pm-action="open-art" aria-haspopup="dialog" aria-controls="pm-designer-art-popover">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="16" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M3 16l5-4 3.5 2.5L16 9l5 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9" cy="9" r="1.5" fill="currentColor"/></svg>
							<span><?php esc_html_e( 'Art', 'pm-designer' ); ?></span>
						</button>
						<button type="button" class="pm-designer-mobile-act" data-pm-action="open-saved">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 4h12v16l-6-4-6 4V4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
							<span><?php esc_html_e( 'Saved', 'pm-designer' ); ?></span>
						</button>
						<!--
						Phase 8 QA fix (2026-06-03) — 5th tab "Layers". Opens
						the Inspector panel as a bottom sheet on the layers
						view (Upload/Add Text/Add Art/Product cards + per-
						layer rows + ACTIONS row + COLORS IN USE block).
						Client called this out as missing alongside Text /
						Image / Art editors.
						-->
						<button type="button" class="pm-designer-mobile-act" data-pm-action="open-mobile-inspector" aria-label="<?php esc_attr_e( 'Open layers panel', 'pm-designer' ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3l9 5-9 5-9-5 9-5z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M3 13l9 5 9-5M3 17l9 5 9-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>
							<span><?php esc_html_e( 'Layers', 'pm-designer' ); ?></span>
						</button>
					</div>

					<!-- CONTEXTUAL mode: shown when an object is selected. JS sets
					     data-pm-active-type on this element (text / image / art)
					     so the right sub-controls reveal via CSS. -->
					<div class="pm-designer-mobile-toolbar" id="pm-designer-mobile-toolbar" data-pm-active-type="">
						<div class="pm-designer-mobile-toolbar__row">
							<!-- Text-specific: tap → opens full Edit Text sheet for font + sliders. -->
							<button
								type="button"
								class="pm-designer-mobile-toolbar__btn"
								data-pm-action="open-mobile-inspector"
								data-pm-mobile-show-for="text"
							>
								<span class="pm-designer-mobile-toolbar__btn-label" id="pm-designer-mobile-font-label">
									<?php esc_html_e( 'Font', 'pm-designer' ); ?>
								</span>
								<svg width="13" height="13" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
							</button>
							<!-- Image-specific: opens Edit Image sheet for color profile + actions. -->
							<button
								type="button"
								class="pm-designer-mobile-toolbar__btn"
								data-pm-action="open-mobile-inspector"
								data-pm-mobile-show-for="image"
							>
								<span class="pm-designer-mobile-toolbar__btn-label" id="pm-designer-mobile-profile-label">
									<?php esc_html_e( 'Color profile', 'pm-designer' ); ?>
								</span>
								<svg width="13" height="13" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
							</button>
							<!-- "More" handle: opens full Inspector for the selected layer
							     so the customer can reach sliders + multi-row recolor. -->
							<button type="button" class="pm-designer-mobile-toolbar__more" data-pm-action="open-mobile-inspector" aria-label="<?php esc_attr_e( 'More', 'pm-designer' ); ?>">
								<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1.6" fill="currentColor"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><circle cx="19" cy="12" r="1.6" fill="currentColor"/></svg>
							</button>
							<button type="button" class="pm-designer-mobile-toolbar__delete" data-pm-action="delete-object" aria-label="<?php esc_attr_e( 'Delete layer', 'pm-designer' ); ?>">
								<svg width="17" height="17" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 7h14M9 7V5h6v2M7 7l1 12h8l1-12" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>
							</button>
						</div>
						<!-- Row 2: 9-color palette for text + art. Image hides this row
						     (uses the color-profile button above instead). -->
						<div class="pm-designer-mobile-toolbar__colors" id="pm-designer-mobile-toolbar-colors" data-pm-mobile-show-for="text art">
							<!-- JS populates 9 swatches + custom chip — same 9 colors
							     used by the desktop palette helper. -->
						</div>
					</div>
				</div>
			</section>

			<!--
			RIGHT PANEL — Phase-1 inspector pivot (2026-06-02).
			Single container hosts five child views toggled via
			`data-pm-inspector="empty|layers|upload|edit-text|edit-image|edit-art"`
			on the wrapper. CSS reveals exactly one view at a time. JS owns the
			state via setInspectorView(). The top contextual toolbar still
			handles per-object editing — it stays parallel until Phase 4 fills
			the edit-* views with real UI and deletes that toolbar.
			-->
			<aside
				class="pm-designer-panel pm-designer-inspector"
				id="pm-designer-inspector"
				data-pm-inspector="empty"
				aria-label="<?php esc_attr_e( 'Create your design', 'pm-designer' ); ?>"
			>
				<!-- Phase 8 (2026-06-03) — grab handle only visible at ≤768 px when
				     the panel slides up as a bottom sheet. Hidden on desktop via
				     the default `.pm-designer-panel__grabber { display:none }` rule. -->
				<span class="pm-designer-panel__grabber" aria-hidden="true"></span>

				<!-- Phase 8 QA2 (2026-06-04) — sheet × close. Visible only at
				     ≤768px when the panel is the bottom sheet. The desktop
				     panel has no close button (it's always there). On mobile
				     the layers view doesn't have a sub-header with × like the
				     edit-* sub-views do, so this button fills that gap. -->
				<button
					type="button"
					class="pm-designer-panel__close"
					data-pm-action="close-mobile-sheet"
					aria-label="<?php esc_attr_e( 'Close layers panel', 'pm-designer' ); ?>"
				>&times;</button>

				<input
					type="file"
					id="pm-designer-image-input"
					accept="image/png,image/jpeg,image/svg+xml,image/webp"
					hidden
				/>

				<!-- EMPTY VIEW — sew-nc Img 15. Default state when canvas has no objects.
				     3 large action cards + "Returning customer?" sub-section. -->
				<div class="pm-designer-inspector__view" data-pm-view-id="empty">
					<header class="pm-designer-inspector__intro">
						<h3 class="pm-designer-panel__title"><?php esc_html_e( 'Create your design', 'pm-designer' ); ?></h3>
						<p class="pm-designer-panel__hint"><?php esc_html_e( 'Get started by choosing one of the actions below.', 'pm-designer' ); ?></p>
					</header>

					<div class="pm-designer-inspector__actions">
						<button type="button" class="pm-designer-action" data-pm-action="upload-image">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="pm-designer-action__icon">
								<path d="M12 16V5m0 0l-4 4m4-4l4 4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
								<path d="M5 16v2a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-2" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
							</svg>
							<span class="pm-designer-action__label"><?php esc_html_e( 'Upload Image', 'pm-designer' ); ?></span>
							<span class="pm-designer-action__chev" aria-hidden="true">›</span>
						</button>

						<button type="button" class="pm-designer-action" data-pm-action="add-text">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="pm-designer-action__icon">
								<path d="M4 6h16M12 6v14M8 20h8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
							</svg>
							<span class="pm-designer-action__label"><?php esc_html_e( 'Add Text', 'pm-designer' ); ?></span>
							<span class="pm-designer-action__chev" aria-hidden="true">›</span>
						</button>

						<button type="button" class="pm-designer-action" data-pm-action="open-art" aria-haspopup="dialog" aria-controls="pm-designer-art-popover">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="pm-designer-action__icon">
								<rect x="3" y="5" width="18" height="14" rx="2" fill="none" stroke="currentColor" stroke-width="1.6"/>
								<path d="M3 16l5-5 4 4 3-3 6 6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
								<circle cx="9" cy="10" r="1.4" fill="currentColor"/>
							</svg>
							<span class="pm-designer-action__label"><?php esc_html_e( 'Add Art', 'pm-designer' ); ?></span>
							<span class="pm-designer-action__chev" aria-hidden="true">›</span>
						</button>
					</div>

					<hr class="pm-designer-inspector__divider" aria-hidden="true" />

					<div class="pm-designer-inspector__returning">
						<h4 class="pm-designer-inspector__returning-title">
							<?php esc_html_e( 'Returning customer?', 'pm-designer' ); ?>
						</h4>
						<p class="pm-designer-inspector__returning-body">
							<?php esc_html_e( 'Start from one of your previous designs or uploaded images by viewing your saved art.', 'pm-designer' ); ?>
						</p>
						<button
							type="button"
							class="pm-designer-inspector__returning-cta"
							data-pm-action="open-saved"
							aria-haspopup="dialog"
							aria-controls="pm-designer-saved-popover"
						>
							<?php esc_html_e( 'MY SAVED ART', 'pm-designer' ); ?>
						</button>
					</div>

					<!--
					Empty-state paste affordance (Phase 3 QA fix 2026-06-02). Shown only
					when state.clipboard has content. Lets the customer paste from
					clipboard onto an empty side without first adding a placeholder
					layer. JS toggles `hidden` via updateActionsRowState.
					-->
					<div class="pm-designer-inspector__empty-paste" id="pm-designer-empty-paste" hidden>
						<hr class="pm-designer-inspector__divider" aria-hidden="true" />
						<p class="pm-designer-inspector__empty-paste-hint">
							<?php esc_html_e( 'You have a copied layer ready to paste here.', 'pm-designer' ); ?>
						</p>
						<button type="button" class="pm-designer-inspector__empty-paste-cta" data-pm-action="paste-object">
							<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="6" width="13" height="14" rx="1.5"/><rect x="9" y="3" width="7" height="4" rx="1"/></svg>
							<span><?php esc_html_e( 'PASTE HERE', 'pm-designer' ); ?></span>
						</button>
					</div>
				</div>

				<!--
				LAYERS VIEW (Phase 2 — ships 2026-06-02). Default state when the canvas
				has objects. Top 4-icon strip routes to the same flows as the entry
				cards. Layer-list <ul> is JS-populated (one row per fabric object on
				the active side, re-rendered on every object:added/removed/modified).
				ACTIONS row + COLORS IN USE block populated by JS too.
				-->
				<div class="pm-designer-inspector__view" data-pm-view-id="layers" hidden>
					<header class="pm-designer-inspector__intro">
						<h3 class="pm-designer-panel__title"><?php esc_html_e( 'Create your design', 'pm-designer' ); ?></h3>
					</header>

					<div class="pm-designer-inspector__quick" role="group" aria-label="<?php esc_attr_e( 'Add to design', 'pm-designer' ); ?>">
						<button type="button" class="pm-designer-quick" data-pm-action="upload-image">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="pm-designer-quick__icon">
								<path d="M12 16V5m0 0l-4 4m4-4l4 4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
								<path d="M5 16v2a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-2" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
							</svg>
							<span class="pm-designer-quick__label"><?php esc_html_e( 'Upload', 'pm-designer' ); ?></span>
						</button>

						<button type="button" class="pm-designer-quick" data-pm-action="add-text">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="pm-designer-quick__icon">
								<path d="M4 6h16M12 6v14M8 20h8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
							</svg>
							<span class="pm-designer-quick__label"><?php esc_html_e( 'Add Text', 'pm-designer' ); ?></span>
						</button>

						<button type="button" class="pm-designer-quick" data-pm-action="open-art" aria-haspopup="dialog" aria-controls="pm-designer-art-popover">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="pm-designer-quick__icon">
								<rect x="3" y="5" width="18" height="14" rx="2" fill="none" stroke="currentColor" stroke-width="1.6"/>
								<path d="M3 16l5-5 4 4 3-3 6 6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
								<circle cx="9" cy="10" r="1.4" fill="currentColor"/>
							</svg>
							<span class="pm-designer-quick__label"><?php esc_html_e( 'Add Art', 'pm-designer' ); ?></span>
						</button>

						<button type="button" class="pm-designer-quick" data-pm-action="open-product-info">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" class="pm-designer-quick__icon">
								<path d="M3 13l8-8h7a3 3 0 0 1 3 3v7l-8 8a2 2 0 0 1-2.8 0L3 15.8A2 2 0 0 1 3 13z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
								<circle cx="16" cy="8" r="1.4" fill="currentColor"/>
							</svg>
							<span class="pm-designer-quick__label"><?php esc_html_e( 'Product', 'pm-designer' ); ?></span>
						</button>
					</div>

					<ul class="pm-designer-layers" id="pm-designer-layers" role="list" aria-label="<?php esc_attr_e( 'Design layers (drag to reorder)', 'pm-designer' ); ?>">
						<!-- JS populates one .pm-designer-layer per fabric object on the active side. -->
					</ul>

					<!-- Phase 7 polish (2026-06-03). Subtle hint shown when canvas has
					     layers but none are selected — explains why the ACTIONS row
					     icons look inactive. JS toggles `hidden` from renderLayerRows. -->
					<p
						class="pm-designer-layers__hint"
						id="pm-designer-layers-hint"
						hidden
					><?php esc_html_e( 'Tap an object to edit', 'pm-designer' ); ?></p>

					<?php PM_Designer_Frontend::render_inspector_actions_row(); ?>

					<section class="pm-designer-colors-in-use" aria-label="<?php esc_attr_e( 'Colors used in this design', 'pm-designer' ); ?>" hidden>
						<h4 class="pm-designer-colors-in-use__title">
							<?php esc_html_e( 'COLORS IN USE', 'pm-designer' ); ?>
							<span class="pm-designer-colors-in-use__count">(<span id="pm-designer-colors-in-use-count">0</span>)</span>
						</h4>
						<div class="pm-designer-colors-in-use__list" id="pm-designer-colors-in-use-list" role="list">
							<!-- JS populates one .pm-designer-colors-in-use__chip per unique fill -->
						</div>
					</section>
				</div>

				<!--
				PRODUCT-INFO VIEW (Phase 2 — sew-nc Edit Product reference). Opened via
				the Product icon in the layers-view quick strip. Shows product name +
				SKU + colors + sizes + description. "Change Product" is disabled —
				MVP is single-product; placeholder for future multi-product expansion.
				-->
				<div class="pm-designer-inspector__view pm-designer-inspector__view--sub" data-pm-view-id="product-info" hidden>
					<?php PM_Designer_Frontend::render_inspector_sub_header( __( 'Edit Product', 'pm-designer' ) ); ?>

					<div class="pm-designer-product-info">
						<h2 class="pm-designer-product-info__name" id="pm-designer-product-info-name"><?php echo esc_html( $product_title ); ?></h2>
						<p class="pm-designer-product-info__model" id="pm-designer-product-info-model">&nbsp;</p>
						<button type="button" class="pm-designer-product-info__change" disabled title="<?php esc_attr_e( 'Only one product available — multi-product support coming later.', 'pm-designer' ); ?>">
							<?php esc_html_e( 'CHANGE PRODUCT', 'pm-designer' ); ?>
						</button>

						<section class="pm-designer-product-info__section">
							<h4 class="pm-designer-product-info__heading"><?php esc_html_e( 'Available Colors', 'pm-designer' ); ?></h4>
							<div class="pm-designer-product-info__colors" id="pm-designer-product-info-colors" role="list">
								<!-- JS populates one .pm-designer-product-info__color swatch per window.PMVariants entry -->
							</div>
						</section>

						<section class="pm-designer-product-info__section">
							<h4 class="pm-designer-product-info__heading"><?php esc_html_e( 'Available Sizes', 'pm-designer' ); ?></h4>
							<div class="pm-designer-product-info__sizes" id="pm-designer-product-info-sizes" role="list">
								<!-- JS populates one .pm-designer-product-info__size chip per window.PMQuote.sizes entry -->
							</div>
						</section>

						<section class="pm-designer-product-info__section">
							<h4 class="pm-designer-product-info__heading"><?php esc_html_e( 'Description', 'pm-designer' ); ?></h4>
							<div class="pm-designer-product-info__desc" id="pm-designer-product-info-desc">
								<!-- JS fills from window.PMDesigner.product.description (HTML-escaped) -->
							</div>
						</section>
					</div>
				</div>

				<!-- Phase 5 owns this — the in-panel upload UI with the Color Profile modal. -->
				<div class="pm-designer-inspector__view" data-pm-view-id="upload" hidden></div>

				<!--
				EDIT-TEXT VIEW (Phase 4 — sew-nc Img 23 + inline strips for fonts and
				colors per QA decision 2026-06-03). Active when the selected fabric
				object is an IText / Text / Textbox. Sub-header back/close clears the
				selection (closeInspectorSubView). Three liquid-glass sliders for
				charSpacing / fontSize / strokeWidth. Text Shape stays disabled per
				the §17 deferral.
				-->
				<div class="pm-designer-inspector__view pm-designer-inspector__view--sub" data-pm-view-id="edit-text" hidden>
					<?php PM_Designer_Frontend::render_inspector_sub_header( __( 'Edit Text', 'pm-designer' ) ); ?>

					<!-- 1. Text content. Multi-line so customers can type "Line 1\nLine 2".
					     Binds to fabric obj.text on input — typing live-updates the canvas. -->
					<textarea
						class="pm-designer-edit-text__content"
						id="pm-designer-edit-text-content"
						rows="2"
						placeholder="<?php esc_attr_e( 'Your text', 'pm-designer' ); ?>"
						aria-label="<?php esc_attr_e( 'Text content', 'pm-designer' ); ?>"
					></textarea>

					<!-- 2. Fonts — horizontal scrollable strip. Each card renders its
					     name in its own typeface (WYSIWYG preview). Click → setActiveFont. -->
					<div class="pm-designer-edit-text__section">
						<h4 class="pm-designer-edit-text__heading"><?php esc_html_e( 'Font', 'pm-designer' ); ?></h4>
						<div class="pm-designer-edit-text__fonts" id="pm-designer-edit-text-fonts" role="radiogroup" aria-label="<?php esc_attr_e( 'Font family', 'pm-designer' ); ?>">
							<?php
							$pm_text_fonts = array(
								array( 'family' => 'Arial',                                  'label' => 'Arial' ),
								array( 'family' => 'Helvetica, Arial, sans-serif',           'label' => 'Helvetica' ),
								array( 'family' => 'Georgia, serif',                         'label' => 'Georgia' ),
								array( 'family' => "'Times New Roman', Times, serif",        'label' => 'Times' ),
								array( 'family' => 'Impact, Charcoal, sans-serif',           'label' => 'Impact' ),
								array( 'family' => "'Courier New', Courier, monospace",      'label' => 'Courier' ),
								array( 'family' => 'Verdana, Geneva, sans-serif',            'label' => 'Verdana' ),
							);
							foreach ( $pm_text_fonts as $pm_f ) :
								?>
								<button
									type="button"
									class="pm-designer-font-card"
									role="radio"
									aria-checked="false"
									data-pm-action="set-text-font"
									data-pm-font="<?php echo esc_attr( $pm_f['family'] ); ?>"
									style="font-family: <?php echo esc_attr( $pm_f['family'] ); ?>;"
								>
									<?php echo esc_html( $pm_f['label'] ); ?>
								</button>
							<?php endforeach; ?>
						</div>
					</div>

					<!-- 3. Text color — 9-swatch inline palette + custom chip. Markup
					     extracted to PM_Designer_Frontend::render_inspector_color_palette()
					     on Phase 6 so edit-text + edit-art share the swatch list (single
					     source of truth for the 9 colors). 4th arg = custom-chip action;
					     hidden <input type=color> below opens the native OS picker. -->
					<div class="pm-designer-edit-text__section">
						<h4 class="pm-designer-edit-text__heading"><?php esc_html_e( 'Color', 'pm-designer' ); ?></h4>
						<?php PM_Designer_Frontend::render_inspector_color_palette( 'pm-designer-edit-text-colors', 'set-text-color', __( 'Text color', 'pm-designer' ), 'open-text-custom-picker' ); ?>
						<input
							type="color"
							class="pm-designer-edit-art__custom-input"
							id="pm-designer-edit-text-custom-input"
							aria-hidden="true"
							tabindex="-1"
							value="#000000"
						/>
					</div>

					<!-- 4. Letter Spacing slider (liquid glass) -->
					<div class="pm-designer-slider-row">
						<div class="pm-designer-slider-row__head">
							<label for="pm-designer-edit-text-spacing" class="pm-designer-slider-row__label">
								<?php esc_html_e( 'Letter Spacing', 'pm-designer' ); ?>
							</label>
							<input
								type="number"
								class="pm-designer-slider-row__number"
								id="pm-designer-edit-text-spacing-num"
								data-pm-bind="letter-spacing"
								min="-50"
								max="200"
								step="1"
								value="0"
								aria-label="<?php esc_attr_e( 'Letter spacing value', 'pm-designer' ); ?>"
							/>
						</div>
						<input
							type="range"
							class="pm-designer-slider"
							id="pm-designer-edit-text-spacing"
							data-pm-bind="letter-spacing"
							min="-50"
							max="200"
							step="1"
							value="0"
							style="--pm-slider-value: 20%;"
						/>
					</div>

					<!-- 5. Size slider (NEW — user request 2026-06-03, liquid glass) -->
					<div class="pm-designer-slider-row">
						<div class="pm-designer-slider-row__head">
							<label for="pm-designer-edit-text-size" class="pm-designer-slider-row__label">
								<?php esc_html_e( 'Size', 'pm-designer' ); ?>
							</label>
							<input
								type="number"
								class="pm-designer-slider-row__number"
								id="pm-designer-edit-text-size-num"
								data-pm-bind="font-size"
								min="8"
								max="200"
								step="1"
								value="48"
								aria-label="<?php esc_attr_e( 'Font size in pixels', 'pm-designer' ); ?>"
							/>
						</div>
						<input
							type="range"
							class="pm-designer-slider"
							id="pm-designer-edit-text-size"
							data-pm-bind="font-size"
							min="8"
							max="200"
							step="1"
							value="48"
							style="--pm-slider-value: 21%;"
						/>
					</div>

					<!-- 6. Text Outline slider (liquid glass) -->
					<div class="pm-designer-slider-row">
						<div class="pm-designer-slider-row__head">
							<label for="pm-designer-edit-text-outline" class="pm-designer-slider-row__label">
								<?php esc_html_e( 'Text Outline', 'pm-designer' ); ?>
							</label>
							<input
								type="number"
								class="pm-designer-slider-row__number"
								id="pm-designer-edit-text-outline-num"
								data-pm-bind="outline"
								min="0"
								max="10"
								step="0.5"
								value="0"
								aria-label="<?php esc_attr_e( 'Text outline thickness in pixels', 'pm-designer' ); ?>"
							/>
						</div>
						<input
							type="range"
							class="pm-designer-slider"
							id="pm-designer-edit-text-outline"
							data-pm-bind="outline"
							min="0"
							max="10"
							step="0.5"
							value="0"
							style="--pm-slider-value: 0%;"
						/>
					</div>

					<?php PM_Designer_Frontend::render_inspector_actions_row(); ?>
				</div>

				<!--
				EDIT-IMAGE VIEW (Phase 3 — sew-nc Img 22). Active when the selected
				fabric object is an Image. Sub-header back/close returns to layers.
				Preview <img> src is JS-populated from obj.toDataURL on entry +
				re-rendered on object:modified. ACTIONS row is the shared helper.
				-->
				<div class="pm-designer-inspector__view pm-designer-inspector__view--sub" data-pm-view-id="edit-image" hidden>
					<?php PM_Designer_Frontend::render_inspector_sub_header( __( 'Edit Layer', 'pm-designer' ) ); ?>

					<div class="pm-designer-edit-image__preview" id="pm-designer-edit-image-preview" aria-label="<?php esc_attr_e( 'Preview of selected image layer', 'pm-designer' ); ?>">
						<img class="pm-designer-edit-image__img" id="pm-designer-edit-image-img" alt="" hidden />
					</div>

					<!-- Color Profile (Phase 5 — 2026-06-03). Replaces the originally-
					     planned Color Profile modal at upload time. System auto-detects
					     the color count from pixels at upload; customer can override
					     here if they disagree (typically downward to claim a lower
					     price for a clean design saved as a noisy JPEG). The "Auto"
					     option re-runs detection on every render. -->
					<div class="pm-designer-edit-image__profile">
						<label for="pm-designer-edit-image-profile" class="pm-designer-edit-image__profile-label">
							<?php esc_html_e( 'Print Color Profile', 'pm-designer' ); ?>
						</label>
						<select
							class="pm-designer-edit-image__profile-select"
							id="pm-designer-edit-image-profile"
							aria-label="<?php esc_attr_e( 'Override the auto-detected color count for this image', 'pm-designer' ); ?>"
						>
							<option value="auto" data-pm-auto><?php esc_html_e( 'Auto-detect', 'pm-designer' ); ?></option>
							<option value="bw"><?php esc_html_e( 'Black & White', 'pm-designer' ); ?></option>
							<option value="1"><?php esc_html_e( '1 Color', 'pm-designer' ); ?></option>
							<option value="2"><?php esc_html_e( '2 Color', 'pm-designer' ); ?></option>
							<option value="3"><?php esc_html_e( '3 Color', 'pm-designer' ); ?></option>
							<option value="4"><?php esc_html_e( '4 Color', 'pm-designer' ); ?></option>
							<option value="5"><?php esc_html_e( '5 Color', 'pm-designer' ); ?></option>
							<option value="6"><?php esc_html_e( '6 Color', 'pm-designer' ); ?></option>
							<option value="full"><?php esc_html_e( 'Full Color', 'pm-designer' ); ?></option>
						</select>
						<p class="pm-designer-edit-image__profile-hint" id="pm-designer-edit-image-profile-hint">
							<?php esc_html_e( 'Fewer colors = lower print cost. Override if the auto value looks wrong.', 'pm-designer' ); ?>
						</p>
					</div>

					<hr class="pm-designer-inspector__divider" aria-hidden="true" />

					<?php PM_Designer_Frontend::render_inspector_actions_row(); ?>
				</div>

				<!--
				EDIT-ART VIEW (Phase 6 — 2026-06-03; multi-color recolor update
				same day). Active when the selected fabric object is a bundled-
				clipart object (tagged `__pmIsArt` at add time — may be Path or
				Group depending on SVG source). Structure: sub-header + preview
				slot + dynamic per-color swap rows + ACTIONS.

				JS builds one row per distinct color detected at add time
				(`__pmDistinctColors`). Each row = current chip + 9-swatch
				palette + a "custom" chip that triggers the hidden native
				color picker shared by all rows.
				-->
				<div class="pm-designer-inspector__view pm-designer-inspector__view--sub" data-pm-view-id="edit-art" hidden>
					<?php PM_Designer_Frontend::render_inspector_sub_header( __( 'Edit Art', 'pm-designer' ) ); ?>

					<div class="pm-designer-edit-image__preview" id="pm-designer-edit-art-preview" aria-label="<?php esc_attr_e( 'Preview of selected clipart layer', 'pm-designer' ); ?>">
						<img class="pm-designer-edit-image__img" id="pm-designer-edit-art-img" alt="" hidden />
					</div>

					<div class="pm-designer-edit-text__section">
						<h4 class="pm-designer-edit-text__heading"><?php esc_html_e( 'Edit Colors', 'pm-designer' ); ?></h4>
						<div
							class="pm-designer-edit-art__rows"
							id="pm-designer-edit-art-rows"
							role="group"
							aria-label="<?php esc_attr_e( 'Recolor each part of the clipart', 'pm-designer' ); ?>"
						></div>
					</div>

					<!-- Hidden native color picker shared by every row. Clicking a
					     row's "custom" chip stashes the row's original color on
					     this input's dataset (data-pm-orig) and triggers a click;
					     the native picker opens; the input's change handler reads
					     the dataset back and calls swapArtColor(orig, picked). -->
					<input
						type="color"
						class="pm-designer-edit-art__custom-input"
						id="pm-designer-edit-art-custom-input"
						aria-hidden="true"
						tabindex="-1"
						value="#000000"
					/>

					<hr class="pm-designer-inspector__divider" aria-hidden="true" />

					<?php PM_Designer_Frontend::render_inspector_actions_row(); ?>
				</div>
			</aside>

			<!--
			Layer-row template (Phase 2 consolidation 2026-06-02). JS clones the
			content for each fabric object and fills the body slot (text input
			for IText, image thumb for everything else). SVG icons live in HTML
			where they belong instead of inline JS strings. The single
			data-pm-object-id on the <li> is read via closest() by the action
			delegate — buttons don't need their own copy of the id.
			-->
			<template id="pm-designer-layer-row-tmpl">
				<li class="pm-designer-layer">
					<span class="pm-designer-layer__handle" draggable="true" aria-label="<?php esc_attr_e( 'Drag to reorder', 'pm-designer' ); ?>">
						<svg viewBox="0 0 14 14" aria-hidden="true" focusable="false">
							<circle cx="4" cy="3" r="1.2" fill="currentColor"/>
							<circle cx="10" cy="3" r="1.2" fill="currentColor"/>
							<circle cx="4" cy="7" r="1.2" fill="currentColor"/>
							<circle cx="10" cy="7" r="1.2" fill="currentColor"/>
							<circle cx="4" cy="11" r="1.2" fill="currentColor"/>
							<circle cx="10" cy="11" r="1.2" fill="currentColor"/>
						</svg>
					</span>
					<div class="pm-designer-layer__body">
						<img class="pm-designer-layer__thumb" alt="" data-pm-layer-thumb hidden />
						<input class="pm-designer-layer__text-input" type="text" data-pm-layer-text aria-label="<?php esc_attr_e( 'Edit text content', 'pm-designer' ); ?>" hidden />
					</div>
					<button type="button" class="pm-designer-layer__btn pm-designer-layer__btn--edit" data-pm-action="edit-layer" aria-label="<?php esc_attr_e( 'Edit layer', 'pm-designer' ); ?>">
						<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true">
							<path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34a.996.996 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>
						</svg>
					</button>
					<button type="button" class="pm-designer-layer__btn pm-designer-layer__btn--danger" data-pm-action="delete-layer" aria-label="<?php esc_attr_e( 'Delete layer', 'pm-designer' ); ?>">
						<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true">
							<path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/>
						</svg>
					</button>
				</li>
			</template>

			<!-- ADD ART POPOVER (Day 6 — clip-art picker; closes on Esc, JS hooks the open trigger above) -->
			<div
				class="pm-designer-art-popover"
				id="pm-designer-art-popover"
				role="dialog"
				aria-label="<?php esc_attr_e( 'Pick clip art to add', 'pm-designer' ); ?>"
				hidden
			>
				<div class="pm-designer-art-popover__header">
					<h3 class="pm-designer-art-popover__title"><?php esc_html_e( 'Add art', 'pm-designer' ); ?></h3>
					<button type="button" class="pm-designer-art-popover__close" data-pm-action="close-art" aria-label="<?php esc_attr_e( 'Close art picker', 'pm-designer' ); ?>">&times;</button>
				</div>
				<div class="pm-designer-art-popover__grid" id="pm-designer-art-grid">
					<!-- JS populates one .pm-designer-art-popover__item per artCatalog entry -->
				</div>
			</div>

			<!-- MY SAVED ART POPOVER (Day 6 — list of the caller's saved designs; reuses .pm-designer-art-popover styling) -->
			<div
				class="pm-designer-art-popover pm-designer-art-popover--saved"
				id="pm-designer-saved-popover"
				role="dialog"
				aria-label="<?php esc_attr_e( 'Your saved designs', 'pm-designer' ); ?>"
				hidden
			>
				<div class="pm-designer-art-popover__header">
					<h3 class="pm-designer-art-popover__title"><?php esc_html_e( 'My saved art', 'pm-designer' ); ?></h3>
					<button type="button" class="pm-designer-art-popover__close" data-pm-action="close-saved" aria-label="<?php esc_attr_e( 'Close saved-art panel', 'pm-designer' ); ?>">&times;</button>
				</div>
				<div class="pm-designer-saved-popover__body" id="pm-designer-saved-body">
					<!-- JS fills with .pm-designer-saved-popover__item cards, empty state, or loading spinner -->
				</div>
			</div>

			<!-- SIZES PANEL (Quantity view only — JS reveals via data-pm-view on dialog) -->
			<aside class="pm-designer-sizes" aria-label="<?php esc_attr_e( 'Choose quantities per color and size', 'pm-designer' ); ?>">
				<header class="pm-designer-sizes__header">
					<div class="pm-designer-sizes__head-left">
						<h3 class="pm-designer-sizes__title"><?php esc_html_e( 'Enter Quantity', 'pm-designer' ); ?></h3>
						<p class="pm-designer-sizes__subtitle">
							<?php esc_html_e( 'Choose the sizes and quantities for each color below.', 'pm-designer' ); ?>
						</p>
					</div>
					<span class="pm-designer-sizes__counter" aria-live="polite">
						<?php esc_html_e( 'Items', 'pm-designer' ); ?>:
						<strong id="pm-designer-items-count">0</strong>
					</span>
				</header>
				<p class="pm-designer-sizes__moq pm-designer-sizes__moq--info" id="pm-designer-sizes-moq" hidden>
					<strong>
						<?php esc_html_e( 'Product Minimum:', 'pm-designer' ); ?>
					</strong>
					<?php
					printf(
						/* translators: %s: minimum order quantity placeholder */
						esc_html__( 'To purchase this item, your order must include at least %s items with this design (colors and sizes can vary).', 'pm-designer' ),
						'<strong id="pm-designer-moq-value">0</strong>'
					);
					?>
				</p>
				<ul class="pm-designer-sizes__list" id="pm-designer-colors-list">
					<!-- JS populates one .pm-designer-color-card per state.selectedColors entry -->
				</ul>
			</aside>

			<!-- SUMMARY PANEL (Summary view only — JS populates after GET PRICE) -->
			<aside class="pm-designer-summary" aria-label="<?php esc_attr_e( 'Estimated price summary', 'pm-designer' ); ?>">
				<header class="pm-designer-summary__header">
					<h3 class="pm-designer-summary__title"><?php esc_html_e( 'Estimated Price', 'pm-designer' ); ?></h3>
					<p class="pm-designer-summary__hint"><?php esc_html_e( 'Not including taxes and shipping.', 'pm-designer' ); ?></p>
				</header>

				<div class="pm-designer-summary__loading" aria-live="polite" aria-atomic="true" hidden>
					<?php esc_html_e( 'Calculating…', 'pm-designer' ); ?>
				</div>

				<div class="pm-designer-summary__error" role="alert" aria-live="assertive" aria-atomic="true" hidden></div>

				<div class="pm-designer-summary__body" hidden>
					<!-- Hero counter — grand total pieces × unit price = order total. -->
					<div class="pm-designer-summary__hero">
						<div class="pm-designer-summary__hero-line pm-designer-summary__hero-line--pieces">
							<span class="pm-designer-summary__hero-key"><?php esc_html_e( 'Total', 'pm-designer' ); ?></span>
							<span class="pm-designer-summary__hero-pieces">
								<strong id="pm-designer-summary-total-qty">0</strong>
								<span><?php esc_html_e( 'pieces', 'pm-designer' ); ?></span>
							</span>
						</div>
						<div class="pm-designer-summary__hero-line pm-designer-summary__hero-line--money">
							<span class="pm-designer-summary__hero-each">
								&times; <span id="pm-designer-summary-unit">&mdash;</span> <?php esc_html_e( 'ea', 'pm-designer' ); ?>
							</span>
							<span class="pm-designer-summary__hero-total" id="pm-designer-summary-total">&mdash;</span>
						</div>
					</div>

					<!-- Per-color breakdown — one block per color in state.selectedColors -->
					<div class="pm-designer-summary__breakdown" id="pm-designer-summary-breakdown">
						<!-- JS populates one .pm-designer-summary__color block per selected color -->
					</div>

					<!-- Print-side surcharges (read-only — Full Color is the default for
					     any side with design content; per-side picker hidden for MVP. Admin
					     reviews actual color count before printing. Day 8 may revive a picker
					     once print-area masks let us auto-detect. -->
					<ul class="pm-designer-summary__side-charges" id="pm-designer-summary-side-charges" hidden>
						<!-- JS populates one row per side with charge > 0 -->
					</ul>

					<!-- Savings upsell — next 3 tier breakpoints. -->
					<div class="pm-designer-summary__upsell" hidden>
						<h4 class="pm-designer-summary__upsell-title"><?php esc_html_e( 'Buy more, save more', 'pm-designer' ); ?></h4>
						<ul class="pm-designer-summary__upsell-list" id="pm-designer-summary-upsell">
							<!-- JS populates up to 3 next-tier suggestions -->
						</ul>
					</div>
				</div>
			</aside>
		</div>

		<!-- DESIGN-VIEW FOOTER -->
		<footer class="pm-designer-modal__footer pm-designer-modal__footer--design">
			<div class="pm-designer-modal__footer-left">
				<span class="pm-designer-modal__product-name">
					<?php echo esc_html( $product_title ); ?>
				</span>
				<!--
				QA round 6 (2026-06-04) — color strip wrapper. Caps the strip
				to a fixed-thumbs viewport (3 on desktop, ~2 on mobile) so the
				strip can't push NEXT STEP off the right edge of the footer.
				Arrow buttons scroll one viewport at a time on desktop; mobile
				hides them (CSS) and relies on touch scroll + a peek of the
				next thumb to signal scrollability.
				-->
				<div class="pm-designer-modal__color-strip-wrap">
					<button
						type="button"
						class="pm-designer-modal__color-strip-arrow pm-designer-modal__color-strip-arrow--prev"
						data-pm-action="color-strip-scroll"
						data-pm-dir="prev"
						aria-label="<?php esc_attr_e( 'Scroll colors left', 'pm-designer' ); ?>"
						aria-controls="pm-designer-color-strip"
					>
						<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path d="M15 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</button>
					<div
						class="pm-designer-modal__color-strip"
						id="pm-designer-color-strip"
						role="group"
						aria-label="<?php esc_attr_e( 'Colors in this order — click to preview the design on each', 'pm-designer' ); ?>"
					>
						<!-- JS populates one .pm-designer-modal__color-thumb per state.selectedColors entry -->
					</div>
					<button
						type="button"
						class="pm-designer-modal__color-strip-arrow pm-designer-modal__color-strip-arrow--next"
						data-pm-action="color-strip-scroll"
						data-pm-dir="next"
						aria-label="<?php esc_attr_e( 'Scroll colors right', 'pm-designer' ); ?>"
						aria-controls="pm-designer-color-strip"
					>
						<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</button>
				</div>
				<button type="button" class="pm-designer-modal__btn pm-designer-modal__btn--ghost" data-pm-action="open-colors" aria-haspopup="dialog" aria-controls="pm-designer-colors-popover">
					+ <?php esc_html_e( 'COLORS', 'pm-designer' ); ?>
						<span class="pm-designer-modal__btn-badge" data-pm-colors-count hidden>0</span>
				</button>
			</div>
			<div class="pm-designer-modal__footer-right">
				<span
					class="pm-designer-modal__save-status"
					id="pm-designer-save-status"
					aria-live="polite"
					hidden
				></span>
				<button
					type="button"
					class="pm-designer-modal__btn pm-designer-modal__btn--ghost"
					data-pm-action="save-design"
					id="pm-designer-save-design"
					disabled
					title="<?php esc_attr_e( 'Save the current design — add at least one element first.', 'pm-designer' ); ?>"
				>
					<?php esc_html_e( 'SAVE DESIGN', 'pm-designer' ); ?>
				</button>
				<button
					type="button"
					class="pm-designer-modal__btn pm-designer-modal__btn--primary"
					data-pm-action="next-step"
					id="pm-designer-next-step"
					disabled
					title="<?php esc_attr_e( 'Add a design first, then choose sizes.', 'pm-designer' ); ?>"
				>
					<?php esc_html_e( 'NEXT STEP', 'pm-designer' ); ?>
				</button>
			</div>
		</footer>

		<!-- QUANTITY-VIEW FOOTER -->
		<footer class="pm-designer-modal__footer pm-designer-modal__footer--quantity">
			<div class="pm-designer-modal__footer-left">
				<button type="button" class="pm-designer-modal__btn pm-designer-modal__btn--ghost" data-pm-designer-close>
					<?php esc_html_e( 'Back', 'pm-designer' ); ?>
				</button>
				<button type="button" class="pm-designer-modal__btn pm-designer-modal__btn--ghost" data-pm-action="open-colors" aria-haspopup="dialog" aria-controls="pm-designer-colors-popover">
					+ <?php esc_html_e( 'COLORS', 'pm-designer' ); ?>
						<span class="pm-designer-modal__btn-badge" data-pm-colors-count hidden>0</span>
				</button>
				<button type="button" class="pm-designer-modal__btn pm-designer-modal__btn--ghost" data-pm-action="edit-design">
					<?php esc_html_e( 'EDIT DESIGN', 'pm-designer' ); ?>
				</button>
			</div>
			<div class="pm-designer-modal__footer-right">
				<button
					type="button"
					class="pm-designer-modal__btn pm-designer-modal__btn--primary"
					data-pm-action="get-price"
					id="pm-designer-get-price"
					disabled
					title="<?php esc_attr_e( 'Enter quantities that meet the minimum order to continue.', 'pm-designer' ); ?>"
				>
					<?php esc_html_e( 'GET PRICE', 'pm-designer' ); ?>
				</button>
			</div>
		</footer>

		<!-- SUMMARY-VIEW FOOTER -->
		<footer class="pm-designer-modal__footer pm-designer-modal__footer--summary">
			<div class="pm-designer-modal__footer-left">
				<button type="button" class="pm-designer-modal__btn pm-designer-modal__btn--ghost" data-pm-action="back-to-quantity">
					<?php esc_html_e( 'EDIT QUANTITIES', 'pm-designer' ); ?>
				</button>
				<button type="button" class="pm-designer-modal__btn pm-designer-modal__btn--ghost" data-pm-action="edit-design">
					<?php esc_html_e( 'EDIT DESIGN', 'pm-designer' ); ?>
				</button>
			</div>
			<div class="pm-designer-modal__footer-right">
				<button
					type="button"
					class="pm-designer-modal__btn pm-designer-modal__btn--primary"
					data-pm-action="buy-now"
					id="pm-designer-buy-now"
					disabled
					title="<?php esc_attr_e( 'Cart write lands on Day 3.', 'pm-designer' ); ?>"
				>
					<?php esc_html_e( 'BUY NOW', 'pm-designer' ); ?>
				</button>
			</div>
		</footer>

		<!-- COLORS POPOVER (overlays the workspace; multi-select for this order) -->
		<div
			class="pm-designer-colors-popover"
			id="pm-designer-colors-popover"
			role="dialog"
			aria-modal="false"
			aria-labelledby="pm-designer-colors-popover-title"
			hidden
		>
			<div class="pm-designer-colors-popover__backdrop" data-pm-action="close-colors"></div>
			<div class="pm-designer-colors-popover__panel" role="document">
				<header class="pm-designer-colors-popover__header">
					<h3 id="pm-designer-colors-popover-title" class="pm-designer-colors-popover__title">
						<span id="pm-designer-colors-popover-count">0</span>
						<?php esc_html_e( 'of', 'pm-designer' ); ?>
						<span id="pm-designer-colors-popover-total">0</span>
						<?php esc_html_e( 'colors selected', 'pm-designer' ); ?>
					</h3>
					<button
						type="button"
						class="pm-designer-colors-popover__close"
						data-pm-action="close-colors"
						aria-label="<?php esc_attr_e( 'Close color picker', 'pm-designer' ); ?>"
					>&times;</button>
				</header>
				<p class="pm-designer-colors-popover__hint">
					<?php esc_html_e( 'Select every color you want this design printed on. Each color gets its own size grid on the next step.', 'pm-designer' ); ?>
				</p>
				<div class="pm-designer-colors-popover__grid" id="pm-designer-colors-popover-grid" role="group">
					<!-- JS populates one swatch per window.PMVariants.variants entry -->
				</div>
			</div>

			<!-- Phase 8 (2026-06-03) — mobile scrim. Visible behind any open
			     bottom sheet at ≤768 px. Tap to close. Hidden on desktop via
			     the default `.pm-designer-mobile-scrim { display:none }` rule. -->
			<div
				class="pm-designer-mobile-scrim"
				id="pm-designer-mobile-scrim"
				data-pm-action="close-mobile-sheet"
				aria-hidden="true"
			></div>
		</div>
	</div>
</div>
