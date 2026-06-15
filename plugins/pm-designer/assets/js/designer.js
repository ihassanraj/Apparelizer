/*
 * Plugin B — designer modal controller + Fabric.js canvas.
 *
 * Responsibilities:
 *   - Open/close the modal (focus trap, Esc, backdrop, body-scroll lock).
 *   - Lazily instantiate one fabric.Canvas on first open.
 *   - Per-side state machine (front / back / leftSleeve / rightSleeve).
 *     The active side's objects live on the canvas; the other three sides
 *     keep serialized JSON in `state.sides[side].objects` plus a `bgUrl`.
 *   - Subscribe to `pm:color-changed` and re-skin every side's bgUrl. User
 *     artwork is preserved across color changes.
 *   - Left-toolbar actions: Side (cycle), Select All, Clear, Undo/Redo
 *     (capped at 10 per §13), Zoom (toggle 1× / 1.5×).
 *   - Right panel actions: Upload Image (file → fabric.Image), Add Text
 *     (fabric.IText).
 *   - Responsive canvas sizing: internal coords stay 600×750 for stable
 *     serialization; CSS-only scale fits the stage on resize.
 */
(function () {
    'use strict';

    var modal = document.getElementById('pm-designer-modal');
    if (!modal) {
        return;
    }

    var SIDES = ['front', 'back', 'leftSleeve', 'rightSleeve'];
    var HISTORY_CAP = 10;

    /*
     * Canonical size + MOQ contract — owned by Plugin C, read here. PMQuote
     * is localized on every managed product page, so we trust it exists.
     * Falls back defensively if Plugin C is ever deactivated.
     *
     * PMQuote.sizes is an array of { slug, label } from pm_quote_sizes() —
     * `slug` is the AJAX + cart-meta key, `label` is what the user sees.
     * Normalize anything else (legacy plain-string array, empty option) into
     * the same shape so renderColorCards + totalItems can ignore the variance.
     */
    var quoteDict = window.PMQuote || {};
    var SIZES = normalizeSizes(quoteDict.sizes);
    var MIN_ORDER_QTY = parseInt(quoteDict.minOrderQty, 10) || 1;

    function normalizeSizes(input) {
        var fallback = [
            { slug: 'xs',  label: 'XS' },
            { slug: 's',   label: 'S' },
            { slug: 'm',   label: 'M' },
            { slug: 'l',   label: 'L' },
            { slug: 'xl',  label: 'XL' },
            { slug: '2xl', label: '2XL' },
            { slug: '3xl', label: '3XL' },
            { slug: '4xl', label: '4XL' }
        ];
        if (!Array.isArray(input) || input.length === 0) {
            return fallback;
        }
        return input.map(function (entry) {
            if (entry && typeof entry === 'object' && (entry.slug || entry.label)) {
                var label = String(entry.label || entry.slug);
                var slug  = String(entry.slug || entry.label).toLowerCase();
                return { slug: slug, label: label };
            }
            var s = String(entry || '');
            return { slug: s.toLowerCase(), label: s };
        });
    }

    var dict = window.PMDesigner || {};
    var dialog = modal.querySelector('.pm-designer-modal__dialog');
    var canvasEl = modal.querySelector('#pm-designer-canvas');
    var stageEl = modal.querySelector('#pm-designer-stage');
    var stageFrameEl = modal.querySelector('#pm-designer-stage-frame');
    var shirtImg = modal.querySelector('#pm-designer-shirt');
    var emptyEl = modal.querySelector('.pm-designer-stage__empty');
    var colorsListEl = modal.querySelector('#pm-designer-colors-list');
    var itemsCountEl = modal.querySelector('#pm-designer-items-count');
    var moqRowEl = modal.querySelector('#pm-designer-sizes-moq');
    var moqValueEl = modal.querySelector('#pm-designer-moq-value');
    var nextStepBtn = modal.querySelector('#pm-designer-next-step');
    var getPriceBtn = modal.querySelector('#pm-designer-get-price');
    var summaryEl = modal.querySelector('.pm-designer-summary');
    var summaryBodyEl = modal.querySelector('.pm-designer-summary__body');
    var summaryLoadingEl = modal.querySelector('.pm-designer-summary__loading');
    var summaryErrorEl = modal.querySelector('.pm-designer-summary__error');
    var summaryBreakdownEl = modal.querySelector('#pm-designer-summary-breakdown');
    var summaryTotalQtyEl = modal.querySelector('#pm-designer-summary-total-qty');
    var summaryUnitEl = modal.querySelector('#pm-designer-summary-unit');
    var summaryTotalEl = modal.querySelector('#pm-designer-summary-total');
    var summaryUpsellEl = modal.querySelector('.pm-designer-summary__upsell');
    var summaryUpsellListEl = modal.querySelector('#pm-designer-summary-upsell');
    var buyNowBtn = modal.querySelector('#pm-designer-buy-now');
    var popoverEl = modal.querySelector('#pm-designer-colors-popover');
    var popoverGridEl = modal.querySelector('#pm-designer-colors-popover-grid');
    var popoverCountEl = modal.querySelector('#pm-designer-colors-popover-count');
    var popoverTotalEl = modal.querySelector('#pm-designer-colors-popover-total');
    var colorsCountBadges = modal.querySelectorAll('[data-pm-colors-count]');
    var triggers = document.querySelectorAll('[data-pm-designer-open]');
    var closers = modal.querySelectorAll('[data-pm-designer-close]');
    var sideTabs = modal.querySelectorAll('[data-pm-side]');
    var toolButtons = modal.querySelectorAll('[data-pm-tool]');
    var imageInput = modal.querySelector('#pm-designer-image-input');
    var colorStripEl = modal.querySelector('#pm-designer-color-strip');
    // Phase-1 inspector pivot — header rebuilt; the old × close button is
    // replaced by the "Back to Products" link, which still carries
    // data-pm-designer-close so the closer-array click handler keeps working.
    // The reference here is used as the post-open focus target.
    var closeBtn = modal.querySelector('.pm-designer-modal__back')
        || modal.querySelector('.pm-designer-modal__close');

    var canvasW = (dict.canvas && dict.canvas.width) || 600;
    var canvasH = (dict.canvas && dict.canvas.height) || 750;

    /* ============================================================
       Phase 8 (2026-06-03) — mobile DOM refs + breakpoint detection.
       ============================================================
       Mobile mode swaps the right-side inspector for a bottom-sheet pattern
       + adds a mobile-only contextual area below the canvas (4-tab action
       bar OR contextual toolbar based on selection state). Same markup
       used at all viewports — CSS hides mobile-only elements above 768 px,
       JS skips mobile sync when matchMedia reports desktop. */
    var mobileMQ            = (typeof window.matchMedia === 'function')
        ? window.matchMedia('(max-width: 768px)')
        : { matches: false, addEventListener: function () {}, addListener: function () {} };
    function isMobile() { return !!mobileMQ.matches; }
    var mobileContextEl     = modal.querySelector('#pm-designer-mobile-context');
    var mobileToolbarEl     = modal.querySelector('#pm-designer-mobile-toolbar');
    var mobileToolbarColors = modal.querySelector('#pm-designer-mobile-toolbar-colors');
    var mobileFontLabelEl   = modal.querySelector('#pm-designer-mobile-font-label');
    var mobileProfileLabel  = modal.querySelector('#pm-designer-mobile-profile-label');
    var mobileScrimEl       = modal.querySelector('#pm-designer-mobile-scrim');
    var headerSubEl         = modal.querySelector('#pm-designer-header-sub');

    // Re-sync mobile UI when the viewport crosses the breakpoint. Closing
    // any open sheet defensively prevents a desktop-resize from leaving a
    // sheet pinned behind the inspector panel. matchMedia's `change` event
    // covers both `resize` and orientation flips.
    var onMobileMQChange = function () {
        if (!mobileMQ.matches) {
            // Left mobile: drop scrim + any sheet flags so the desktop
            // panel renders cleanly.
            if (inspectorEl) {
                inspectorEl.removeAttribute('data-pm-mobile-open');
                inspectorEl.removeAttribute('data-pm-mobile-inspector-open');
            }
            hideMobileScrim();
        }
        // syncMobileContext + syncHeaderSubtitle run inside syncInspectorView
        // which is harmless on desktop (CSS hides the mobile-only refs).
        if (typeof syncMobileContext === 'function')  { syncMobileContext(); }
        if (typeof syncHeaderSubtitle === 'function') { syncHeaderSubtitle(); }
    };
    if (typeof mobileMQ.addEventListener === 'function') {
        mobileMQ.addEventListener('change', onMobileMQChange);
    } else if (typeof mobileMQ.addListener === 'function') {
        mobileMQ.addListener(onMobileMQChange); // Safari < 14
    }

    // Day-5 save UI refs — IDs added in templates/modal.php.
    var saveBtn = modal.querySelector('#pm-designer-save-design');
    var saveStatusEl = modal.querySelector('#pm-designer-save-status');

    // Day-8 print-area overlay ref.
    var printAreaEl = modal.querySelector('#pm-designer-print-area');

    // (The contextual top-toolbar refs were removed in Phase 4 2026-06-03 —
    // its features moved into the inspector. Per-object edit happens in the
    // edit-text / edit-image sub-views; flip/center/copy/paste/delete live
    // in the layers-view ACTIONS row; layer-order (bring/send) is now a
    // drag-reorder gesture on the layer rows.)
    var toastEl = modal.querySelector('#pm-designer-toast');
    var toastHideTimer = null;

    // Phase-1 inspector pivot (2026-06-02) — right-panel state machine. The
    // panel hosts 5 child views toggled via data-pm-inspector. setInspectorView
    // is the single entry point; resolveInspectorState() decides what to show
    // based on canvas content + active selection. In Phase 1, only the `empty`
    // view has real content, so resolve never returns edit-* states yet — that
    // unlocks as Phases 3-6 fill those views. Top contextual toolbar still
    // owns edit UI in parallel until Phase 4 deletes it.
    // Properties fabric should preserve when serializing per-side state and
    // history snapshots. Adding to this list = the property survives save +
    // reload + undo/redo. `selectable` and `name` are legacy; the rest were
    // added per phase as our custom metadata grew. `__pmColorProfile` /
    // `__pmColorProfileOverride` ride along here from Phase 5 (2026-06-03)
    // so the customer's color-profile override survives a session.
    var PM_TO_JSON_PROPS = [
        'selectable',
        'name',
        '__pmColorProfile',
        '__pmColorProfileOverride',
        // Phase 6 (2026-06-03) — bundled clipart tag. Defends resolveInspectorState
        // against treating an incidental fabric.Group (future selection-group)
        // as recolorable clipart, and survives save/load so the Edit Art view
        // still resolves on rehydrate.
        '__pmIsArt',
        // Phase 6 multi-color (2026-06-03) — clipart starts with N distinct
        // colors detected at add time; __pmDistinctColors anchors the swap
        // rows in Edit Art (one row per ORIGINAL color, never mutates).
        // __pmColorMap records {original → current} so save/load round-trips
        // the customer's swaps and the row chips can reflect current state.
        '__pmDistinctColors',
        '__pmColorMap'
    ];

    var inspectorEl = modal.querySelector('#pm-designer-inspector');
    // Phase guard — bumps with each phase as views come online.
    //   1 = empty only (Phase 1 — shipped 2026-06-02)
    //   2 = empty + layers + product-info (Phase 2 — shipped 2026-06-02)
    //   3 = + edit-image (Phase 3 — shipped 2026-06-02)
    //   4 = + edit-text (Phase 4 — shipped 2026-06-03)
    //   5 = auto color detection (Phase 5 — shipped 2026-06-03)
    //   6 = + edit-art (Phase 6 — shipped 2026-06-03)
    var INSPECTOR_PHASE = 6;
    // Auto-increment id used to pair fabric objects with their cached thumbs.
    var pmObjectIdSeq = 0;

    /** Authoritative state for the lifetime of the page. */
    var state = {
        isOpen: false,
        lastTrigger: null,
        fabricCanvas: null,
        canvasReady: false,
        activeSide: dict.defaultSide || 'front',
        // The color currently painted on the canvas (page swatches drive this).
        activeColor: '',
        zoomed: false,
        // view: 'design' | 'quantity' | 'summary'. Drives layout via data-pm-view.
        view: 'design',
        // Ordered list of color slugs in this order. The active color is always
        // present; user can add/remove others via the in-modal popover.
        selectedColors: [],
        // { slug: { label, hex, views, thumbnail } } — lazily filled from
        // window.PMVariants. Lookup cache so we don't iterate the variants
        // array on every render.
        colorsMeta: {},
        // { colorSlug: { sizeSlug: qty } } — per-color qty grids.
        sizeQtyByColor: {},
        colorsPopoverOpen: false,
        // sides[sideId] = { objects: <fabric serialization or null>, bgUrl: '' }
        sides: {},
        // Per-side history. Each side has its own undo/redo stacks.
        history: {},
        // Suspend history capture while we programmatically mutate the canvas.
        suspendHistory: false,
        // Composite cache keyed by `{colorSlug}_{sideId}` — shared by the
        // summary view's per-color thumbnails and submitBuyNow so we only
        // build each composite once per design state. Invalidated whenever
        // any fabric object is added / modified / removed.
        compositeCache: {},
        imagePreloadCache: {},
        // Day-5 save state. `savedDesignId` is null until the first save
        // succeeds; subsequent saves UPDATE the same post. `dirtySinceLastSave`
        // gates the auto-save timer so we don't fire wasted requests when
        // nothing's changed. `autoSaveTimer` holds the pending setTimeout id.
        savedDesignId: null,
        dirtySinceLastSave: false,
        allowIntentionalNavigation: false,
        saveInFlight: false,
        lastSavedAt: 0,
        autoSaveTimer: null,
        // Phase-2 inspector pivot (2026-06-02): cross-side clipboard for the
        // layers-view copy/paste pair. Holds the most recent fabric.Object
        // clone — survives side switches so customers can design once on the
        // front and paste onto the back without rebuilding.
        clipboard: null,
        // Per-row layer thumb cache. Keyed by `__pmObjectId` set lazily the
        // first time we see an object. Re-rendered on object:modified.
        layerThumbCache: {}
    };

    SIDES.forEach(function (id) {
        var bg = (dict.defaultViews && dict.defaultViews[id]) || '';
        state.sides[id] = { objects: null, bgUrl: bg };
        state.history[id] = { undo: [], redo: [] };
    });

    /* ============================================================
       Colors registry — built lazily from window.PMVariants
       ============================================================ */

    /**
     * Look up or cache the full metadata for a color slug. Falls back to a
     * synthetic entry if the slug isn't in PMVariants — keeps the UI from
     * hard-failing on unexpected slugs.
     */
    function getColorMeta(slug) {
        if (!slug) { return null; }
        if (state.colorsMeta[slug]) { return state.colorsMeta[slug]; }
        var variants = (window.PMVariants && window.PMVariants.variants) || [];
        for (var i = 0; i < variants.length; i++) {
            var v = variants[i];
            if (v && (v.id === slug || v.slug === slug)) {
                state.colorsMeta[slug] = {
                    slug: slug,
                    label: v.label || slug,
                    hex: v.hex || '#cccccc',
                    views: v.images || {},
                    thumbnail: v.thumbnail || (v.images && v.images.front) || ''
                };
                return state.colorsMeta[slug];
            }
        }
        state.colorsMeta[slug] = {
            slug: slug,
            label: slug,
            hex: '#cccccc',
            views: {},
            thumbnail: ''
        };
        return state.colorsMeta[slug];
    }

    function preloadImage(url) {
        if (!url) { return Promise.resolve(null); }
        if (state.imagePreloadCache[url]) {
            return state.imagePreloadCache[url];
        }
        state.imagePreloadCache[url] = new Promise(function (resolve, reject) {
            var img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = function () { resolve(img); };
            img.onerror = function () {
                delete state.imagePreloadCache[url];
                reject(new Error('shirt image failed to load'));
            };
            img.src = url;
        });
        return state.imagePreloadCache[url];
    }

    function primeColorImages(slug) {
        var meta = getColorMeta(slug);
        var views = (meta && meta.views) || {};
        SIDES.forEach(function (sideId) {
            if (views[sideId]) {
                preloadImage(views[sideId]).catch(function () {});
            }
        });
    }

    function ensureColorState(slug) {
        if (!slug) { return; }
        if (!state.sizeQtyByColor[slug]) {
            state.sizeQtyByColor[slug] = {};
            SIZES.forEach(function (size) {
                state.sizeQtyByColor[slug][size.slug] = 0;
            });
        }
        if (state.selectedColors.indexOf(slug) === -1) {
            state.selectedColors.push(slug);
        }
        getColorMeta(slug);
        primeColorImages(slug);
    }

    // Seed `state.activeColor` with the page default so the modal has a
    // shirt to render on first open even if the customer hasn't clicked any
    // swatch yet. Deliberately do NOT call ensureColorState here — adding to
    // `selectedColors` is committed by open() (audit 2026-05-29). Before
    // that, swatch previews just update activeColor; opening the designer
    // commits whatever's active at that moment.
    (function seedActiveColor() {
        var seed = String(dict.defaultColor || '');
        if (!seed && window.PMVariants && window.PMVariants.defaultColor) {
            seed = String(window.PMVariants.defaultColor);
        }
        if (!seed && window.PMVariants && window.PMVariants.variants && window.PMVariants.variants[0]) {
            seed = String(window.PMVariants.variants[0].id || '');
        }
        if (seed) {
            state.activeColor = seed;
        }
    }());

    /* ============================================================
       Focus trap helpers
       ============================================================ */

    function focusable(container) {
        var selector = [
            'a[href]',
            'button:not([disabled])',
            'input:not([disabled]):not([type="hidden"])',
            'select:not([disabled])',
            'textarea:not([disabled])',
            '[tabindex]:not([tabindex="-1"])'
        ].join(',');
        return Array.from(container.querySelectorAll(selector))
            .filter(function (el) { return !el.hasAttribute('hidden'); });
    }

    /* ============================================================
       Modal open / close
       ============================================================ */

    /**
     * Promise that resolves once fabric.js is loaded into `window.fabric`.
     * Set on first `ensureFabricLoaded()` call; subsequent calls return the
     * same promise so we never inject the script twice (cheaper than checking
     * `window.fabric` because lazy callers all share one loading state).
     * @type {Promise<void>|null}
     */
    var fabricLoadPromise = null;

    /**
     * Lazy-load fabric.js. Per §17 2026-05-29 perf pass — fabric is ~300 KB
     * and most product-page visits never open the designer, so the PHP
     * enqueue stopped shipping it on every page load. We inject the script
     * tag on first open() call and cache the resulting Promise.
     *
     * @returns {Promise<void>} Resolves when `window.fabric` is available.
     */
    function ensureFabricLoaded() {
        if (window.fabric) { return Promise.resolve(); }
        if (fabricLoadPromise) { return fabricLoadPromise; }
        var src = (window.PMDesigner && window.PMDesigner.fabricSrc) || '';
        if (!src) {
            // No URL localised — log and fail open so subsequent code paths
            // don't hang forever waiting for a never-arriving fabric.
            if (window.console && window.console.warn) {
                window.console.warn('PMDesigner: fabricSrc not localised; canvas init will fail.');
            }
            return Promise.reject(new Error('fabric src missing'));
        }
        fabricLoadPromise = new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = function () { resolve(); };
            script.onerror = function () { reject(new Error('fabric load failed')); };
            document.head.appendChild(script);
        });
        return fabricLoadPromise;
    }

    function open(trigger) {
        if (state.isOpen) {
            return;
        }
        state.isOpen = true;
        state.lastTrigger = trigger || document.activeElement;

        // Reset the order to just the currently-active color on every open
        // (audit 2026-05-29). Previewing colors on the homepage swatch grid
        // shouldn't accumulate into the cart — only the color the customer
        // had when they clicked Design Now should be in the order. Skipped
        // when hydrating from `?pm-design-id=N` because the saved design
        // already has its own color committed.
        var hydrating = !!(window.PMDesigner && window.PMDesigner.preloadedDesign);
        if (!hydrating) {
            state.selectedColors = [];
            state.sizeQtyByColor = {};
            if (state.activeColor) {
                ensureColorState(state.activeColor);
            }
        }

        // Pre-paint the shirt before the modal becomes visible so the very
        // first paint shows the user's currently-selected color, not the
        // leftover src from a previous open (which was the Aqua-flash bug
        // when picking any non-default color on the page swatch grid). If
        // the shirt URL hasn't changed since last open the browser will
        // just keep showing the cached image — no extra fetch.
        paintShirtForSide(state.activeSide);

        modal.hidden = false;
        document.documentElement.classList.add('pm-designer-locked');

        // Phase 8 — initial sync so the mobile contextual area + header
        // subtitle reflect "no selection" before any fabric events fire.
        // Cheap on desktop (CSS hides the affected nodes anyway).
        syncMobileContext();
        syncHeaderSubtitle();

        // Lazy-load fabric.js (typical 100-300 ms on a warm connection,
        // instant on subsequent opens after the cache hit). Canvas init
        // waits for fabric to be available — without this gate the
        // `typeof window.fabric === 'undefined'` early return in initCanvas
        // would silently fire and leave the modal with no canvas.
        //
        // QA 2026-05-30 — show a loading hint in the stage's empty slot
        // while fabric is in flight so the modal isn't blank for the
        // ~100-500 ms (sometimes more on slow networks) before init can
        // run. Hidden again when initCanvas paints the shirt.
        if (!window.fabric && emptyEl) {
            emptyEl.textContent = (window.PMDesigner && window.PMDesigner.i18n && window.PMDesigner.i18n.loadingDesigner) || 'Loading designer…';
            emptyEl.hidden = false;
        }
        ensureFabricLoaded().then(function () {
            if (closeBtn) {
                closeBtn.focus();
            }
            initCanvas();
            fitCanvasToStage();
        }).catch(function () {
            // Failed to load fabric — show a minimal error so the customer
            // isn't staring at an empty modal. Falls back to closing on
            // next user action since the rest of the UI is non-functional.
            if (emptyEl) {
                emptyEl.textContent = (window.PMDesigner && window.PMDesigner.i18n && window.PMDesigner.i18n.cartError)
                    || 'Designer failed to load. Please refresh.';
                emptyEl.hidden = false;
            }
        });
    }

    /**
     * Pre-fetch fabric.js on Design Now hover/focus so the first open feels
     * instant. No-op if fabric already loading or loaded. Idempotent.
     */
    function prefetchFabric() {
        // ensureFabricLoaded caches its own Promise, so calling here is safe
        // even if open() is in flight or has already fired.
        ensureFabricLoaded().catch(function () { /* swallow — open() will retry */ });
    }

    function close() {
        if (!state.isOpen) {
            return;
        }
        if (state.canvasReady) {
            captureActiveSide();
        }

        // Flush any pending auto-save so the customer doesn't lose unsaved
        // edits when closing the modal early. Skipped if nothing's changed
        // since the last save or the canvas is empty.
        if (state.dirtySinceLastSave && state.fabricCanvas
            && state.fabricCanvas.getObjects().length > 0
            && !state.saveInFlight) {
            saveDesign({ trigger: 'close' });
        }
        if (state.autoSaveTimer) {
            clearTimeout(state.autoSaveTimer);
            state.autoSaveTimer = null;
        }

        state.isOpen = false;
        modal.hidden = true;
        document.documentElement.classList.remove('pm-designer-locked');

        if (state.lastTrigger && typeof state.lastTrigger.focus === 'function') {
            state.lastTrigger.focus();
        }
        state.lastTrigger = null;
    }

    /* ============================================================
       Fabric init + per-side state machine
       ============================================================ */

    function initCanvas() {
        if (state.canvasReady || !canvasEl) {
            return;
        }
        if (typeof window.fabric === 'undefined') {
            if (window.console && window.console.warn) {
                window.console.warn('PMDesigner: fabric.js not loaded — canvas init skipped.');
            }
            return;
        }
        state.canvasReady = true;

        state.fabricCanvas = new window.fabric.Canvas(canvasEl, {
            width: canvasW,
            height: canvasH,
            backgroundColor: null,
            preserveObjectStacking: true,
            selection: true
        });

        // History capture — runs on add / modify / remove. Skipped during
        // hydrate / loadFromJSON / undo / redo via state.suspendHistory.
        state.fabricCanvas.on('object:added', captureHistory);
        state.fabricCanvas.on('object:modified', captureHistory);
        state.fabricCanvas.on('object:removed', captureHistory);

        // NEXT STEP gating — only enabled once the user has added something.
        state.fabricCanvas.on('object:added', refreshNextStep);
        state.fabricCanvas.on('object:removed', refreshNextStep);

        // Side-tab indicator dots reflect "this side has design content".
        state.fabricCanvas.on('object:added', refreshSideTabIndicators);
        state.fabricCanvas.on('object:removed', refreshSideTabIndicators);

        // Composite cache is per-design-state — any mutation to fabric
        // objects invalidates it so the summary thumbs + cart preview
        // composites always reflect the user's current design.
        state.fabricCanvas.on('object:added',    invalidateCompositeCache);
        state.fabricCanvas.on('object:modified', invalidateCompositeCache);
        state.fabricCanvas.on('object:removed',  invalidateCompositeCache);

        // Day-5 auto-save: every mutation marks the design dirty and resets
        // the 30s debounce window. Save fires when the customer stops editing
        // long enough for the timer to elapse without further changes.
        state.fabricCanvas.on('object:added',    markDirtyAndScheduleSave);
        state.fabricCanvas.on('object:modified', markDirtyAndScheduleSave);
        state.fabricCanvas.on('object:removed',  markDirtyAndScheduleSave);

        // Day-8 clip mode: every move/scale interaction is clamped to the
        // active side's print area. Listening on the live `object:moving` /
        // `object:scaling` events (not just `object:modified` after release)
        // gives real-time bounds rather than a snap-back at mouseup, which
        // feels more directly-manipulable to the customer. `object:added`
        // also clamps so freshly-uploaded images / placed clip-art / text
        // can't start out partially outside the printable zone (e.g. when
        // sleeves get a default-sized 30%-of-canvas art element that's
        // larger than the small sleeve print area).
        state.fabricCanvas.on('object:added',    constrainToPrintArea);
        state.fabricCanvas.on('object:moving',   constrainToPrintArea);
        state.fabricCanvas.on('object:scaling',  constrainToPrintArea);
        state.fabricCanvas.on('object:rotating', constrainToPrintArea);
        // Phase 4 polish 2026-06-03: also clamp on modified so slider-driven
        // changes (Size / Letter Spacing / Outline) can't push the object
        // past the print-area edges. Drag/scale/rotate handle their own
        // tracking via the events above; modified is the catch-all for
        // post-commit mutations.
        state.fabricCanvas.on('object:modified', constrainToPrintArea);

        // (Phase 4 — the old `refreshObjectToolbar` / `hideObjectToolbar`
        // selection hooks were removed alongside the contextual top toolbar.
        // The inspector state machine below owns selection-driven UI now.)

        // Phase-1/2 inspector pivot — right-panel state machine runs in
        // parallel with the top toolbar. Phase 2 (2026-06-02) extends to:
        // refresh layer rows on every object change, invalidate the per-row
        // thumb cache on modify so the next render redraws the affected tile.
        state.fabricCanvas.on('selection:created', syncInspectorView);
        state.fabricCanvas.on('selection:updated', syncInspectorView);
        state.fabricCanvas.on('selection:cleared', syncInspectorView);
        state.fabricCanvas.on('object:added',      syncInspectorView);
        state.fabricCanvas.on('object:removed',    syncInspectorView);
        state.fabricCanvas.on('object:modified',   onObjectModifiedForInspector);

        paintShirtForSide(state.activeSide);
        setActiveSideTab(state.activeSide);
        refreshHistoryButtons();
        refreshNextStep();
        renderColorStrip();

        // Day 7: hydrate the canvas from `window.PMDesigner.preloadedDesign`
        // if PHP loaded a design for `?pm-design-id=N`. Runs after fabric
        // init so loadFromJSON has a ready canvas to write into. One-shot —
        // we null the preloaded reference after consuming so a second
        // open() (e.g. after close+reopen) doesn't re-hydrate over user edits.
        hydrateFromPreloaded();
    }

    /**
     * Hydrate the canvas from `window.PMDesigner.preloadedDesign`.
     *
     * The payload comes from PM_Designer_Storage::load() — `designJson` is
     * the full state from `buildDesignPayload()` (per-side object lists,
     * canvas dims, active side, active color). We walk every side, write
     * objects into `state.sides[].objects`, then call `hydrateSide()` for
     * the active side to load fabric. Color is set last so paintShirtForSide
     * picks up the saved color, not whatever the page default was.
     *
     * Skipped silently if no preload exists (typical product-page open).
     */
    function hydrateFromPreloaded() {
        var dictRef = window.PMDesigner || {};
        if (!dictRef.preloadedDesign) { return; }
        hydrateDesign(dictRef.preloadedDesign);
        // One-shot — clear so a second open() doesn't replay the hydration
        // (and overwrite anything the user has done in this session).
        dictRef.preloadedDesign = null;
    }

    /**
     * Hydrate the canvas from a design payload. Shared between:
     *   - `?pm-design-id=N` URL-deep-link path (called via hydrateFromPreloaded
     *     on first canvas init).
     *   - "My Saved Art" panel pick (Day 6 — called when the customer clicks
     *     a saved design card to swap it onto the canvas).
     *
     * Payload shape matches PM_Designer_Storage::load() output:
     * `{ designId, productId, color, designJson, previewUrl }`.
     */
    function hydrateDesign(payload) {
        if (!payload || !payload.designJson || !state.fabricCanvas) { return; }

        var data;
        try { data = JSON.parse(payload.designJson); }
        catch (e) { return; }
        if (!data || typeof data !== 'object') { return; }

        // Remember the design ID so subsequent auto-saves UPDATE rather than
        // create a new pm_design every 30s.
        if (payload.designId) {
            state.savedDesignId = parseInt(payload.designId, 10) || null;
        }

        // Walk every side and stash its object list — hydrateSide reads
        // these on switch and on the active-side load below. Reset sides
        // not present in the payload so loading a different design doesn't
        // leave orphan objects from the prior one on untouched sides.
        SIDES.forEach(function (sideId) {
            state.sides[sideId].objects = (data.sides && data.sides[sideId]) ? data.sides[sideId] : null;
            state.history[sideId] = { undo: [], redo: [] };
        });

        // Restore active side preference if the saved one is valid.
        if (data.activeSide && SIDES.indexOf(data.activeSide) !== -1) {
            state.activeSide = data.activeSide;
            setActiveSideTab(state.activeSide);
        }

        // Restore color — triggers paintShirtForSide so the canvas backdrop
        // shows the right shirt photo + the in-modal color strip updates.
        var savedColor = payload.color || data.activeColor || '';
        if (savedColor) {
            ensureColorState(savedColor);
            setActiveColor(savedColor);
        }

        // Composite cache is now stale (new design objects); drop it so
        // summary thumbnails + cart composites rebuild on first request.
        invalidateCompositeCache();

        // Finally, load fabric objects for the active side.
        hydrateSide(state.activeSide);
        refreshSideTabIndicators();
        refreshHistoryButtons();
        refreshNextStep();

        // Auto-save state: this design is loaded clean, no need to fire a
        // save until the user actually modifies something.
        state.dirtySinceLastSave = false;
        state.lastSavedAt = Date.now();
        renderSaveStatus({});
    }

    function captureActiveSide() {
        if (!state.fabricCanvas) {
            return;
        }
        var json = state.fabricCanvas.toJSON(PM_TO_JSON_PROPS);
        delete json.backgroundImage;
        state.sides[state.activeSide].objects = json;
    }

    function hydrateSide(sideId) {
        if (!state.fabricCanvas || SIDES.indexOf(sideId) === -1) {
            return;
        }
        state.suspendHistory = true;
        state.fabricCanvas.clear();
        paintShirtForSide(sideId);

        var slot = state.sides[sideId];
        if (slot.objects && slot.objects.objects && slot.objects.objects.length) {
            state.fabricCanvas.loadFromJSON(slot.objects, function () {
                state.fabricCanvas.renderAll();
                state.suspendHistory = false;
            });
        } else {
            state.fabricCanvas.renderAll();
            state.suspendHistory = false;
        }
    }

    /*
     * Shirt rendering — the shirt mockup is a plain <img> behind the fabric
     * canvas, not a fabric backgroundImage. Reasons (2026-05-21):
     *   1. The fabric canvas stays untainted, so toDataURL() works for the
     *      Day 9 print-file export pipeline regardless of where the shirt
     *      image is hosted (inksoft CDN, media library, S3, anywhere).
     *   2. The exported PNG is the design *only* — which is what the printer
     *      needs. Composite preview (shirt + design) is generated separately
     *      via drawImage at cart-preview / order-email time.
     *   3. Color changes are an attribute swap, not an async image load into
     *      a canvas object — eliminates the render race that left the modal
     *      blank with text/uploads invisible.
     */
    function paintShirtForSide(sideId) {
        if (!shirtImg) {
            return;
        }
        var slot = state.sides[sideId];
        if (slot && slot.bgUrl) {
            // Wire onerror BEFORE assigning src so a broken back/sleeve URL
            // doesn't leave the previous side's image visible (audit 2026-
            // 05-29 — if the customer only ran the "front only" sync, back/
            // sleeve URLs may still be the demo inksoft URLs that may fail
            // to load; without onerror the browser keeps the prior frame).
            shirtImg.onerror = function () {
                shirtImg.hidden = true;
                setEmpty(true);
                paintPrintAreaForSide(sideId); // recompute (will hide since shirt is hidden)
            };
            shirtImg.onload = function () {
                shirtImg.hidden = false;
                setEmpty(false);
                paintPrintAreaForSide(sideId);
            };
            shirtImg.src = slot.bgUrl;
            shirtImg.hidden = false;
            setEmpty(false);
        } else {
            shirtImg.removeAttribute('src');
            shirtImg.hidden = true;
            setEmpty(true);
        }
        paintPrintAreaForSide(sideId);
    }

    function setEmpty(on) {
        if (emptyEl) {
            emptyEl.hidden = !on;
        }
    }

    /**
     * Day 8 — position the dashed print-area overlay on the stage frame to
     * match the current side. Reads `PMDesigner.printAreas[sideId].pct`
     * (left/top/width/height as % of frame) so the math is done once in PHP
     * and just dropped into inline styles — no per-frame layout calc.
     * Hidden if no print area is defined for the side or the shirt photo
     * itself is hidden (no point in showing a print outline floating in
     * empty space).
     */
    function paintPrintAreaForSide(sideId) {
        if (!printAreaEl) { return; }
        var areas = (window.PMDesigner && window.PMDesigner.printAreas) || {};
        var area = areas[sideId];
        if (!area || !area.pct || !shirtImg || shirtImg.hidden) {
            printAreaEl.hidden = true;
            return;
        }
        printAreaEl.style.left   = area.pct.left   + '%';
        printAreaEl.style.top    = area.pct.top    + '%';
        printAreaEl.style.width  = area.pct.width  + '%';
        printAreaEl.style.height = area.pct.height + '%';
        printAreaEl.hidden = false;
    }

    /**
     * Day 8 — clip mode. Constrains an object's bounding rect to the active
     * side's print area (fabric internal coords). Re-runs on every
     * `object:moving` and `object:scaling` event so the customer can't drag
     * a text/upload off the printable zone. Snaps to the nearest valid
     * edge rather than reverting to the prior position — feels less janky.
     *
     * Skipped when there's no print area defined for the side, when the
     * object is the canvas itself, or when `state.suspendHistory` is true
     * (programmatic mutations from hydrate / undo shouldn't be clamped —
     * they restore exactly-as-saved state which by definition was already
     * inside the print area when saved).
     */
    function constrainToPrintArea(e) {
        if (state.suspendHistory) { return; }
        var obj = e && e.target;
        if (!obj || !state.fabricCanvas) { return; }
        var areas = (window.PMDesigner && window.PMDesigner.printAreas) || {};
        var area = areas[state.activeSide];
        if (!area) { return; }

        var bb = obj.getBoundingRect(true, true);
        // Which control the user grabbed (only set during scale drags). Edge
        // handles (ml/mr/mt/mb) scale a single axis; corner handles (tl/tr/
        // bl/br) scale both. Without this distinction, an edge drag past the
        // print-area limit kept multiplying *both* scaleX and scaleY by the
        // limit factor — squashing the non-dragged axis into a thin strip as
        // the user continued the drag. Edge drags now clamp only the dragged
        // axis; corner drags keep proportional clamp so aspect ratio survives.
        var corner = (e && e.transform && e.transform.corner) || '';
        var isEdgeX = corner === 'ml' || corner === 'mr';
        var isEdgeY = corner === 'mt' || corner === 'mb';

        if (isEdgeX) {
            if (bb.width > area.width) {
                obj.scaleX = (obj.scaleX || 1) * (area.width / bb.width);
                obj.setCoords();
                bb = obj.getBoundingRect(true, true);
            }
        } else if (isEdgeY) {
            if (bb.height > area.height) {
                obj.scaleY = (obj.scaleY || 1) * (area.height / bb.height);
                obj.setCoords();
                bb = obj.getBoundingRect(true, true);
            }
        } else if (bb.width > area.width || bb.height > area.height) {
            // Corner scale / rotate / move / object:added — preserve aspect ratio.
            var scale = Math.min(area.width / bb.width, area.height / bb.height);
            obj.scaleX = (obj.scaleX || 1) * scale;
            obj.scaleY = (obj.scaleY || 1) * scale;
            obj.setCoords();
            bb = obj.getBoundingRect(true, true);
        }

        var nudgeX = 0;
        var nudgeY = 0;
        if (bb.left < area.x)                          { nudgeX = area.x - bb.left; }
        if (bb.top  < area.y)                          { nudgeY = area.y - bb.top; }
        if (bb.left + bb.width  > area.x + area.width) { nudgeX = (area.x + area.width)  - (bb.left + bb.width); }
        if (bb.top  + bb.height > area.y + area.height){ nudgeY = (area.y + area.height) - (bb.top  + bb.height); }
        if (nudgeX || nudgeY) {
            obj.left += nudgeX;
            obj.top  += nudgeY;
            obj.setCoords();
        }
    }

    /**
     * Place a freshly-created object inside the active side's print area —
     * centered, scaled to fit within 80% of the print area's shorter
     * dimension. Bounded scale (≤1) so small assets don't get upscaled and
     * pixelated; large assets scale down to fit.
     *
     * Called by every add path (addText, addArtById, handleImageInput)
     * BEFORE canvas.add() so the initial render lands in the right spot.
     * Per-side: reads window.PMDesigner.printAreas[state.activeSide], so
     * adding to the back side gets the back side's print-area defaults.
     *
     * Falls back to canvas-center if no print-area data exists for the side
     * (shouldn't happen in normal flow, defensive).
     */
    function placeNewObjectInPrintArea(obj) {
        if (!obj || !state.fabricCanvas) { return; }
        var areas = (window.PMDesigner && window.PMDesigner.printAreas) || {};
        var area = areas[state.activeSide];
        var cx, cy, targetW, targetH;
        if (area) {
            cx = area.x + area.width  / 2;
            cy = area.y + area.height / 2;
            targetW = area.width  * 0.8;
            targetH = area.height * 0.8;
        } else {
            cx = state.fabricCanvas.getWidth()  / 2;
            cy = state.fabricCanvas.getHeight() / 2;
            targetW = state.fabricCanvas.getWidth()  * 0.6;
            targetH = state.fabricCanvas.getHeight() * 0.6;
        }
        obj.set({
            originX: 'center',
            originY: 'center',
            left: cx,
            top:  cy
        });
        obj.setCoords();
        // Measure the object at its current intrinsic size to compute the scale.
        var bb = obj.getBoundingRect(true, true);
        if (bb.width > 0 && bb.height > 0) {
            // Scale to fit, capped at 1 so small natural sizes don't upscale
            // (would pixelate raster images / look weird for small text).
            var fit = Math.min(targetW / bb.width, targetH / bb.height, 1);
            if (fit > 0 && fit !== 1) {
                obj.scaleX = (obj.scaleX || 1) * fit;
                obj.scaleY = (obj.scaleY || 1) * fit;
                obj.setCoords();
            }
        }
    }

    /* ============================================================
       Object contextual toolbar (QA 2026-05-30)
       — Shows above the stage when a fabric object is selected.
       Text-row (font dropdown + 9-color palette) visible only for
       IText / Text / Textbox; actions row (flip H/V, center, delete)
       always visible.
       ============================================================ */

    /**
     * Is this fabric object a text type that should expose the font/color row?
     */
    function isTextObject(obj) {
        if (!obj || !obj.type) { return false; }
        return obj.type === 'i-text' || obj.type === 'text' || obj.type === 'textbox';
    }

    // (refreshObjectToolbar + hideObjectToolbar deleted in Phase 4 2026-06-03.
    // Selection-driven UI now lives in the inspector state machine below.)

    /**
     * Set the inspector panel's active view by attribute. Single entry point
     * for the right-panel state machine — CSS rule
     * `.pm-designer-panel[data-pm-inspector="X"] .pm-designer-inspector__view[data-pm-view-id="X"]`
     * reveals exactly one child view. Unknown names are coerced to `empty` so
     * a typo never strands the panel in an invisible state.
     *
     * @param {string} name One of: empty | layers | upload | edit-text | edit-image | edit-art
     */
    function setInspectorView(name) {
        if (!inspectorEl) { return; }
        var allowed = ['empty', 'layers', 'upload', 'edit-text', 'edit-image', 'edit-art', 'product-info'];
        if (allowed.indexOf(name) === -1) { name = 'empty'; }
        // Don't fight a user-driven nav. If the user explicitly opened
        // product-info (or any sub-view in later phases), syncInspectorView
        // shouldn't yank them back to `layers` just because a selection
        // changed. The `data-pm-inspector-pinned` flag is the opt-out — set
        // by openInspectorView() and cleared by closeInspectorSubView().
        if (inspectorEl.getAttribute('data-pm-inspector-pinned') === 'true' && name !== inspectorEl.getAttribute('data-pm-inspector')) {
            return;
        }
        inspectorEl.setAttribute('data-pm-inspector', name);
    }

    /**
     * Open a user-navigated sub-view (e.g. product-info via the Product icon).
     * Pins the inspector so fabric selection events don't yank the panel back
     * to `layers`/`empty` while the customer is reading product details. The
     * back/close handler clears the pin.
     */
    function openInspectorView(name) {
        if (!inspectorEl) { return; }
        inspectorEl.setAttribute('data-pm-inspector-pinned', 'true');
        setInspectorView(name);
    }

    /**
     * Close a pinned sub-view and return to whatever the resolver decides
     * (typically `layers` if the canvas has content, else `empty`).
     *
     * Edit-* sub-views (edit-image / edit-text / edit-art) are resolver-driven
     * by the active selection — so just clearing the pin isn't enough. The
     * resolver would immediately re-route back to the same view because the
     * object is still selected. We deselect first so the natural return path
     * works. Pinned-only views (product-info) don't depend on selection so
     * the deselect is skipped (preserves whatever was selected before).
     * QA fix 2026-06-02 — without this, × on Edit Layer felt broken.
     */
    function closeInspectorSubView() {
        if (!inspectorEl) { return; }
        var leavingView = inspectorEl.getAttribute('data-pm-inspector') || '';
        inspectorEl.removeAttribute('data-pm-inspector-pinned');
        // Phase 8 — on mobile, × in the sub-view header should close the
        // bottom sheet entirely (matches "I'm done editing this layer"
        // intent), not just pop back to layers behind a still-visible sheet.
        var wasMobileOpen = inspectorEl.getAttribute('data-pm-mobile-open') === 'true';
        if (leavingView.indexOf('edit-') === 0 && state.fabricCanvas) {
            state.fabricCanvas.discardActiveObject();
            state.fabricCanvas.requestRenderAll();
            // selection:cleared fires syncInspectorView automatically; no need
            // to call it a second time below for this branch.
            if (wasMobileOpen) { closeMobileSheet(); }
            return;
        }
        syncInspectorView();
        if (wasMobileOpen) { closeMobileSheet(); }
    }

    /**
     * Compute what inspector state the panel should show, given the current
     * canvas content + active selection. Phase-gated so only views with real
     * content can be returned:
     *   - Phase 1 (now): always `empty`. The state machine is wired but no
     *     selection or canvas-content change moves the panel away from the
     *     entry cards — that keeps the experience identical to today while
     *     the plumbing ships. Top contextual toolbar handles edit UI.
     *   - Phase 2 will unlock `layers` when objects exist on canvas.
     *   - Phase 3-6 will unlock the edit-* / upload views.
     */
    function resolveInspectorState() {
        if (!state.fabricCanvas) { return 'empty'; }
        if (INSPECTOR_PHASE < 2) { return 'empty'; }
        // Phase 2+ branches land here. Kept as documented stubs so future
        // phases extend in one place instead of hunting through fabric hooks.
        var hasObjects = state.fabricCanvas.getObjects().length > 0;
        var active     = state.fabricCanvas.getActiveObject();
        if (!hasObjects) { return 'empty'; }
        if (active) {
            // Each edit-* sub-view gates on its own phase since views ship in
            // different phases (3 = image, 4 = text, 6 = art). Selecting a
            // text object before Phase 4 ships keeps the panel on `layers`
            // (top contextual toolbar still handles edit in the meantime).
            if (INSPECTOR_PHASE >= 3 && active.type === 'image') {
                return 'edit-image';
            }
            if (INSPECTOR_PHASE >= 4 && (active.type === 'i-text' || active.type === 'text' || active.type === 'textbox')) {
                return 'edit-text';
            }
            // Phase 6 — bundled-clipart objects (path OR group depending on
            // how many paths the SVG had: fabric.util.groupSVGElements returns
            // a single fabric.Path for one-element SVGs, a fabric.Group
            // otherwise). The `__pmIsArt` tag is set in addArtById regardless
            // of the resulting type and survives save/load via PM_TO_JSON_PROPS.
            if (INSPECTOR_PHASE >= 6 && active.__pmIsArt) {
                return 'edit-art';
            }
        }
        // Phase 2 default — canvas has objects, panel shows the layers list
        // (even when one is selected; pencil-click switches to edit-* in
        // Phase 3-6, top contextual toolbar still handles edit in Phase 2).
        return 'layers';
    }

    /**
     * Sync the inspector to whatever resolveInspectorState() decides. Cheap
     * enough to call on every fabric event that could change the answer:
     * selection:created/updated/cleared + object:added/removed.
     */
    function syncInspectorView() {
        var nextState = resolveInspectorState();
        setInspectorView(nextState);
        // Layers view depends on canvas content + selection — re-render
        // whenever the inspector might switch states.
        renderLayerRows();
        renderColorsInUse();
        updateActionsRowState();
        // Edit-image sub-view (Phase 3): refresh the preview whenever the
        // panel lands here. Cheap — skipped silently when the elements aren't
        // present (defensive against older modal HTML on cache misses).
        if (nextState === 'edit-image') {
            renderEditImagePreview();
        }
        // Edit-text sub-view (Phase 4): same pattern — fill every field + the
        // liquid-glass slider tracks from the active text object.
        if (nextState === 'edit-text') {
            renderEditTextView();
        }
        // Edit-art sub-view (Phase 6): refresh the preview + mark the active
        // swatch from the group's current child fill.
        if (nextState === 'edit-art') {
            renderEditArtView();
        }
        // Phase 8 — the mobile contextual area lives parallel to the inspector
        // panel; it has its own state machine but answers the same questions
        // (what's selected, what type, what color). Sync it on every event
        // that could change the answer.
        syncMobileContext();
        syncHeaderSubtitle();
    }

    /* ============================================================
       Phase 8 (2026-06-03) — mobile contextual area + bottom-sheet wiring.
       ============================================================ */

    /**
     * Sync the mobile contextual area (below canvas, ≤768 px) based on the
     * current selection. Two modes:
     *   - "actions"    : no selection → 4-tab action bar
     *   - "contextual" : selection present → inline toolbar carrying the
     *     most-used controls for the active object's type (text font →
     *     opens font sheet, image profile, art colors). "More" button
     *     opens the full Inspector view as a bottom sheet.
     *
     * Cheap to call on every selection event. Skipped silently on desktop
     * (CSS hides the markup; the toggles still run but cost ~nothing).
     */
    function syncMobileContext() {
        if (!mobileContextEl) { return; }
        var active = state.fabricCanvas ? state.fabricCanvas.getActiveObject() : null;

        if (!active) {
            mobileContextEl.setAttribute('data-pm-mode', 'actions');
            if (mobileToolbarEl) { mobileToolbarEl.setAttribute('data-pm-active-type', ''); }
            return;
        }

        var kind = '';
        if (active.type === 'image')                                                   { kind = 'image'; }
        else if (active.type === 'i-text' || active.type === 'text' || active.type === 'textbox') { kind = 'text'; }
        else if (active.__pmIsArt)                                                     { kind = 'art';   }
        else                                                                            { kind = '';      }

        mobileContextEl.setAttribute('data-pm-mode', kind ? 'contextual' : 'actions');
        if (!mobileToolbarEl) { return; }
        mobileToolbarEl.setAttribute('data-pm-active-type', kind);

        // Type-specific label + palette population.
        if (kind === 'text') {
            if (mobileFontLabelEl) {
                mobileFontLabelEl.textContent = String(active.fontFamily || 'Font');
            }
            renderMobileToolbarPalette('text', normalizeColor(active.fill) || '#000000');
        } else if (kind === 'image') {
            if (mobileProfileLabel) {
                mobileProfileLabel.textContent = prettyProfile(active.__pmColorProfile, active.__pmColorProfileOverride);
            }
        } else if (kind === 'art') {
            // Multi-color art (>1 distinct fill) skips the inline palette
            // since one row can't represent N swap targets. The customer
            // taps "More" to reach the per-color rows in the full sheet.
            var distinct = Array.isArray(active.__pmDistinctColors) ? active.__pmDistinctColors : [];
            if (distinct.length === 1) {
                renderMobileToolbarPalette('art', normalizeColor(active.__pmColorMap && active.__pmColorMap[distinct[0]]) || distinct[0]);
            } else if (mobileToolbarColors) {
                mobileToolbarColors.innerHTML = '';
            }
        }
    }

    /**
     * Pretty-print the color-profile string from an image object for the
     * mobile toolbar label.  "1" → "1 Color", "bw" → "Black & White", etc.
     * Same vocabulary the desktop Edit Image dropdown uses.
     */
    function prettyProfile(profile, overridden) {
        var lookup = { '1':'1 Color','2':'2 Color','3':'3 Color','4':'4 Color','5':'5 Color','6':'6 Color','full':'Full Color','bw':'Black & White' };
        var label  = lookup[profile] || 'Auto';
        if (!overridden) { label = 'Auto · ' + label; }
        return label;
    }

    /**
     * Populate the mobile contextual toolbar's color row. Single source of
     * truth for the 9 colors lives in the JS `PM_ART_PALETTE` constant
     * (mirrors the PHP helper). Each swatch dispatches `set-mobile-color`
     * which the click delegate routes to the right setter based on the
     * toolbar's data-pm-active-type.
     */
    function renderMobileToolbarPalette(activeType, currentHex) {
        if (!mobileToolbarColors) { return; }
        mobileToolbarColors.innerHTML = '';
        var target = String(currentHex || '').toLowerCase();
        PM_ART_PALETTE.forEach(function (p) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pm-designer-color-swatch' + (p.hex === '#ffffff' ? ' pm-designer-color-swatch--light' : '');
            btn.setAttribute('role', 'radio');
            btn.setAttribute('aria-checked', p.hex.toLowerCase() === target ? 'true' : 'false');
            btn.setAttribute('data-pm-action', 'set-mobile-color');
            btn.setAttribute('data-pm-color', p.hex);
            btn.style.background = p.hex;
            btn.setAttribute('aria-label', p.name);
            btn.title = p.name;
            mobileToolbarColors.appendChild(btn);
        });
        // Custom (rainbow) chip — opens the native OS color picker.
        var custom = document.createElement('button');
        custom.type = 'button';
        custom.className = 'pm-designer-color-swatch pm-designer-color-swatch--custom';
        custom.setAttribute('data-pm-action', 'open-mobile-custom-color');
        custom.setAttribute('aria-label', 'Custom color');
        custom.title = 'Custom color';
        mobileToolbarColors.appendChild(custom);
    }

    /**
     * Dispatch a mobile-toolbar color pick to the right setter based on the
     * toolbar's active-type attribute. Re-uses the existing setters so cart
     * meta / dirty flag / composite cache all invalidate the same way as
     * the desktop palette.
     */
    function applyMobileColor(hex) {
        if (!mobileToolbarEl || !hex) { return; }
        var kind = mobileToolbarEl.getAttribute('data-pm-active-type') || '';
        if (kind === 'text') {
            setActiveTextColor(hex);
        } else if (kind === 'art') {
            var active = state.fabricCanvas && state.fabricCanvas.getActiveObject();
            var distinct = active && Array.isArray(active.__pmDistinctColors) ? active.__pmDistinctColors : [];
            if (distinct.length === 1) { swapArtColor(distinct[0], hex); }
        }
    }

    /**
     * Open the Inspector panel as a bottom sheet (≤768 px). The inspector's
     * existing `data-pm-inspector` state machine already routes to the
     * right sub-view based on selection — we just expose the panel by
     * setting data-pm-mobile-open + showing the scrim. Auto-pins so a
     * tap on canvas (which clears selection) doesn't yank the panel away
     * mid-edit.
     */
    function openMobileInspector() {
        if (!inspectorEl) { return; }
        // Resolve the natural state for the current selection so the panel
        // opens on the right sub-view (edit-image / edit-text / edit-art /
        // layers) — same logic the desktop sync uses.
        syncInspectorView();
        inspectorEl.setAttribute('data-pm-mobile-open', 'true');
        inspectorEl.setAttribute('data-pm-mobile-inspector-open', 'true');
        showMobileScrim();
    }

    /**
     * Close any open mobile bottom sheet — inspector, art popover, saved-
     * art popover, or colors popover — and hide the scrim. Tapping the
     * scrim or the close-mobile-sheet action both route here.
     */
    function closeMobileSheet() {
        if (inspectorEl) {
            inspectorEl.removeAttribute('data-pm-mobile-open');
            inspectorEl.removeAttribute('data-pm-mobile-inspector-open');
        }
        if (state.artPopoverOpen)    { closeArtPopover();    }
        if (state.savedPopoverOpen)  { closeSavedPopover();  }
        if (state.colorsPopoverOpen) { closeColorsPopover(); }
        hideMobileScrim();
    }

    function showMobileScrim(opts) {
        if (!mobileScrimEl || !isMobile()) { return; }
        mobileScrimEl.setAttribute('data-pm-open', 'true');
        mobileScrimEl.setAttribute('aria-hidden', 'false');
        // QA round 4 (2026-06-04) — transparent-scrim mode for the colors
        // picker. The popover live-previews the picked color on the canvas
        // (see toggleColor → setActiveColor), but the default 34% black
        // scrim hides that preview behind a dim overlay. When opts.transparent
        // is set, the scrim still captures tap-outside-to-close but no longer
        // dims the canvas — customer sees the shirt color change in real
        // time as they tap swatches.
        if (opts && opts.transparent) {
            mobileScrimEl.setAttribute('data-pm-transparent', 'true');
        } else {
            mobileScrimEl.removeAttribute('data-pm-transparent');
        }
        // QA fix 2026-06-03 — flag the dialog so CSS can hide the floating
        // rails while a sheet is open (avoids rails-on-top-of-sheet z-index
        // bug observed on iPhone 13 Pro where the rails punched through the
        // colors popover even at z-index 26).
        if (dialog) { dialog.setAttribute('data-pm-sheet-open', 'true'); }
    }

    function hideMobileScrim() {
        if (!mobileScrimEl) { return; }
        mobileScrimEl.removeAttribute('data-pm-open');
        mobileScrimEl.removeAttribute('data-pm-transparent');
        mobileScrimEl.setAttribute('aria-hidden', 'true');
        if (dialog) { dialog.removeAttribute('data-pm-sheet-open'); }
    }

    /**
     * QA4 (2026-06-04) — swipe-down-to-close on mobile bottom sheets.
     * Native iOS pattern. Touch listeners on the grab/header areas of
     * each sheet track delta-y; when the user drags down ≥ 80 px (or
     * flicks down with high velocity), the matching close fn fires.
     *
     * Why only attached to the grab/header (not the full sheet body):
     * the body usually scrolls (colors grid, layer list, saved-art grid).
     * If the whole sheet captured touchmove we'd fight the native scroll.
     * The visible grab-bar pill / header is the discoverable drag handle.
     *
     * `passive: true` on touchstart/touchend so iOS doesn't warn about
     * blocking scroll. We don't call preventDefault — we just translate
     * the sheet via inline transform while dragging.
     */
    function attachSwipeDownToClose(sheetEl, handleEl, closeFn) {
        if (!sheetEl || !handleEl || typeof closeFn !== 'function') { return; }
        var startY = 0, currentY = 0, startedAt = 0, dragging = false;

        handleEl.addEventListener('touchstart', function (e) {
            if (!isMobile() || e.touches.length !== 1) { return; }
            startY = e.touches[0].clientY;
            currentY = startY;
            startedAt = Date.now();
            dragging = true;
            sheetEl.style.transition = 'none';
        }, { passive: true });

        handleEl.addEventListener('touchmove', function (e) {
            if (!dragging || e.touches.length !== 1) { return; }
            currentY = e.touches[0].clientY;
            var delta = currentY - startY;
            if (delta > 0) {
                // Only drag down; cap at a generous max so the customer
                // sees the gesture is happening.
                sheetEl.style.transform = 'translateY(' + Math.min(delta, 600) + 'px)';
            }
        }, { passive: true });

        handleEl.addEventListener('touchend', function () {
            if (!dragging) { return; }
            dragging = false;
            var delta = currentY - startY;
            var elapsed = Math.max(1, Date.now() - startedAt);
            var velocity = delta / elapsed; // px/ms
            sheetEl.style.transition = '';
            sheetEl.style.transform = '';
            // Close if dragged far enough OR flicked fast enough downward.
            if (delta > 80 || (delta > 30 && velocity > 0.6)) {
                closeFn();
            }
        }, { passive: true });
    }

    /**
     * Phase 8 (2026-06-03) — header subtitle. "Text selected" / "Image
     * selected" / "Art selected" when a layer is active; "Saved Xs ago"
     * when idle (and the design has been saved at least once); empty
     * otherwise. Called on every selection event + once when a save
     * completes. The 30s save-ago label tick is handled by the existing
     * auto-save timer that fires saveDesign every 30s; whenever it
     * succeeds, lastSaveTimestamp updates and this fn re-renders.
     */
    function syncHeaderSubtitle() {
        if (!headerSubEl) { return; }
        var active = state.fabricCanvas ? state.fabricCanvas.getActiveObject() : null;
        if (active) {
            var label = '';
            if (active.type === 'image')                                                              { label = 'Image selected'; }
            else if (active.type === 'i-text' || active.type === 'text' || active.type === 'textbox') { label = 'Text selected'; }
            else if (active.__pmIsArt)                                                                { label = 'Art selected'; }
            else                                                                                       { label = 'Layer selected'; }
            headerSubEl.textContent = label;
            return;
        }
        if (state.lastSavedAt) {
            var seconds = Math.max(1, Math.round((Date.now() - state.lastSavedAt) / 1000));
            var ago;
            if (seconds < 60)        { ago = seconds + 's ago'; }
            else if (seconds < 3600) { ago = Math.round(seconds / 60) + 'm ago'; }
            else                     { ago = Math.round(seconds / 3600) + 'h ago'; }
            headerSubEl.textContent = 'Saved ' + ago;
            return;
        }
        headerSubEl.textContent = '';
    }

    /**
     * Hide the scrim only if NO sheet is still open. Called from each
     * popover's close fn so closing one of several open sheets doesn't
     * yank the scrim away from the remaining one.
     */
    function maybeHideMobileScrim() {
        if (state.artPopoverOpen)    { return; }
        if (state.savedPopoverOpen)  { return; }
        if (state.colorsPopoverOpen) { return; }
        if (inspectorEl && inspectorEl.getAttribute('data-pm-mobile-open') === 'true') { return; }
        hideMobileScrim();
    }

    /**
     * Render a sharper preview of the active fabric.Image into the edit-image
     * view's <img> slot. Multiplier=2 so the preview reads cleanly even on
     * retina without redrawing the canvas. Called on view enter + after every
     * object:modified on the active image (auto-runs via syncInspectorView).
     */
    function renderEditImagePreview() {
        if (!editImageImgEl || !state.fabricCanvas) { return; }
        var active = state.fabricCanvas.getActiveObject();
        if (!active || active.type !== 'image' || typeof active.toDataURL !== 'function') {
            editImageImgEl.hidden = true;
            editImageImgEl.removeAttribute('src');
            return;
        }
        try {
            var url = active.toDataURL({ format: 'png', multiplier: 2, withoutShadow: true });
            editImageImgEl.src = url;
            editImageImgEl.hidden = false;
        } catch (e) {
            // CORS-tainted source images can throw on toDataURL. Hide the slot
            // so the user gets a checkered placeholder instead of broken-image.
            editImageImgEl.hidden = true;
            editImageImgEl.removeAttribute('src');
        }
        // Phase 5 — sync the color-profile dropdown to whatever the active
        // image's `__pmColorProfile` reads. Re-runs every time edit-image
        // becomes the visible inspector state (auto-syncs after side change,
        // selection change, etc.) so the dropdown can't drift from data.
        renderEditImageColorProfile(active);
    }

    /**
     * Repopulate the Color Profile select for the active image. The "Auto"
     * option's label includes the auto-detected count so the customer can
     * see what the system thinks WITHOUT having to commit to it. Selecting
     * a specific value writes through to `__pmColorProfile`; selecting Auto
     * removes the override and re-runs detection on next render.
     */
    function renderEditImageColorProfile(img) {
        if (!editImageProfileEl) { return; }
        var auto = autoDetectColorProfile(img);
        var override = img.__pmColorProfile;
        var isAuto = !img.__pmColorProfileOverride;

        // Update the Auto option's label to surface the detected value.
        var autoOpt = editImageProfileEl.querySelector('option[data-pm-auto]');
        if (autoOpt) {
            autoOpt.textContent = 'Auto-detect — ' + colorProfileLabel(auto);
        }
        // Select the right value. If no override, "auto" is selected.
        editImageProfileEl.value = isAuto ? 'auto' : (override || 'full');

        if (editImageProfileHintEl) {
            editImageProfileHintEl.textContent = isAuto
                ? 'Auto: ' + colorProfileLabel(auto) + '. Override only if this looks wrong — pay less if your design has fewer colors.'
                : 'Override active. Switch to Auto-detect to use the system value.';
        }
    }

    function colorProfileLabel(profile) {
        switch (profile) {
            case 'bw':   return 'Black & White';
            case '1':    return '1 Color';
            case '2':    return '2 Color';
            case '3':    return '3 Color';
            case '4':    return '4 Color';
            case '5':    return '5 Color';
            case '6':    return '6 Color';
            case 'full': return 'Full Color';
            default:     return String(profile);
        }
    }

    /**
     * Get the EFFECTIVE color profile for a fabric object. Returns the
     * customer's override if set, otherwise the auto-detected value (for
     * images) or the type-default ('1' for text + monochrome clipart).
     * Used by the per-side aggregation at BUY NOW time.
     */
    function effectiveColorProfile(obj) {
        if (!obj) { return '1'; }
        if (obj.__pmColorProfileOverride && obj.__pmColorProfile) {
            return obj.__pmColorProfile;
        }
        if (obj.type === 'image') {
            // Cache the auto value + dominant colors on the object so we
            // don't re-scan pixels on every aggregation / colors-in-use
            // walk. Invalidated only if the image source changes (which
            // replaces the fabric object entirely).
            if (!obj.__pmAutoColors) {
                obj.__pmAutoColors = autoDetectImageColors(obj);
            }
            return obj.__pmAutoColors.profile;
        }
        // Text + clipart default to single-color regardless of fill choice.
        return obj.__pmColorProfile || '1';
    }

    /**
     * Get the cached or freshly-detected dominant colors of an image
     * fabric object. Returns array of { r, g, b, count }. Empty for
     * non-image types — callers handle text/clipart via obj.fill.
     */
    function getImageDominantColors(obj) {
        if (!obj || obj.type !== 'image') { return []; }
        if (!obj.__pmAutoColors) {
            obj.__pmAutoColors = autoDetectImageColors(obj);
        }
        return obj.__pmAutoColors.colors || [];
    }

    /* ============================================================
       Edit-text view — sew-nc Img 23 (Phase 4 — shipped 2026-06-03)
       ============================================================ */

    /**
     * Update a slider's --pm-slider-value CSS variable so the "filled"
     * portion of the liquid-glass track tracks the current value. Browsers
     * don't have a native filled-track pseudo, so we paint it via a
     * gradient with a CSS variable that JS keeps in sync.
     */
    function updateSliderFill(sliderEl) {
        if (!sliderEl) { return; }
        var min = Number(sliderEl.min || 0);
        var max = Number(sliderEl.max || 100);
        var val = Number(sliderEl.value);
        if (!isFinite(min) || !isFinite(max) || max === min) { return; }
        var pct = Math.max(0, Math.min(100, ((val - min) / (max - min)) * 100));
        sliderEl.style.setProperty('--pm-slider-value', pct + '%');
    }

    /**
     * Text-specific mutation primitives. Each fires `object:modified` so
     * dirty/save tracking + composite cache + colors-in-use all invalidate
     * (matches setActiveFont / setActiveTextColor pattern).
     */
    function setActiveFontSize(size) {
        var obj = getActiveTarget();
        if (!obj || !isTextObject(obj)) { return; }
        var n = Number(size);
        if (!isFinite(n) || n < 1) { return; }
        obj.set('fontSize', n);
        state.fabricCanvas.requestRenderAll();
        state.fabricCanvas.fire('object:modified', { target: obj });
    }

    function setActiveCharSpacing(value) {
        var obj = getActiveTarget();
        if (!obj || !isTextObject(obj)) { return; }
        var n = Number(value);
        if (!isFinite(n)) { return; }
        obj.set('charSpacing', n);
        state.fabricCanvas.requestRenderAll();
        state.fabricCanvas.fire('object:modified', { target: obj });
    }

    /**
     * Outline = fabric stroke + strokeWidth. Color matches fill so the
     * outline reads as a heavier version of the same letterform (matches
     * sew-nc behavior and avoids a second color picker). Width 0 → no stroke.
     */
    function setActiveTextOutline(width) {
        var obj = getActiveTarget();
        if (!obj || !isTextObject(obj)) { return; }
        var n = Number(width);
        if (!isFinite(n) || n < 0) { n = 0; }
        obj.set('strokeWidth', n);
        obj.set('stroke', n > 0 ? (obj.fill || '#000000') : null);
        state.fabricCanvas.requestRenderAll();
        state.fabricCanvas.fire('object:modified', { target: obj });
    }

    /**
     * Populate every edit-text field from the active fabric object. Called
     * when the inspector enters edit-text state + on every object:modified
     * while the view is open so the fields stay in sync (e.g. user resized
     * the text on canvas via corner handles → font-size slider should
     * reflect the new size).
     *
     * Skips the textarea sync when its own input is focused — same focus-
     * preservation pattern as the layer-row text input.
     */
    function renderEditTextView() {
        if (!state.fabricCanvas) { return; }
        var active = state.fabricCanvas.getActiveObject();
        if (!active || !isTextObject(active)) { return; }

        var focused = typeof document !== 'undefined' ? document.activeElement : null;
        var typingInTextarea = !!(focused && focused === editTextContentEl);

        // 1. Textarea (skip while user is typing — keeps focus + caret)
        if (editTextContentEl && !typingInTextarea) {
            editTextContentEl.value = String(active.text || '');
        }

        // 2. Font cards — mark the active one
        if (editTextFontsEl) {
            var fontBtns = editTextFontsEl.querySelectorAll('.pm-designer-font-card');
            var activeFont = String(active.fontFamily || 'Arial');
            for (var i = 0; i < fontBtns.length; i++) {
                var btn = fontBtns[i];
                var match = btn.getAttribute('data-pm-font') === activeFont;
                btn.setAttribute('aria-checked', match ? 'true' : 'false');
            }
        }

        // 3. Color swatches — mark the active one (palette class renamed to
        // the shared `.pm-designer-color-swatch` on Phase 6).
        syncActivePaletteSwatch(editTextColorsEl, String(active.fill || '#000000'));

        // 4-6. Slider + number-input pairs. Two-way bound — both reflect the
        // current value; JS handles cross-update via the bindings registered
        // below in the input listener.
        syncSliderPair('letter-spacing', Number(active.charSpacing || 0));
        syncSliderPair('font-size',      Number(active.fontSize    || 48));
        syncSliderPair('outline',        Number(active.strokeWidth || 0));
    }

    /**
     * Mark the matching swatch in a `.pm-designer-color-palette` container as
     * aria-checked, clearing the rest. Shared by edit-text + edit-art views.
     * Comparison is case-insensitive — `#FFFFFF` and `#ffffff` are the same
     * swatch even though fabric may return either form.
     */
    function syncActivePaletteSwatch(containerEl, color) {
        if (!containerEl) { return; }
        var btns = containerEl.querySelectorAll('.pm-designer-color-swatch');
        var target = String(color || '').toLowerCase();
        for (var i = 0; i < btns.length; i++) {
            var btn = btns[i];
            // Custom chip has no data-pm-color (it opens the OS picker instead
            // of selecting a fixed swatch) — skip it so .toLowerCase() doesn't
            // throw on null and aria-checked stays absent on a non-radio btn.
            var data = btn.getAttribute('data-pm-color');
            if (data === null) { continue; }
            var match = data.toLowerCase() === target;
            btn.setAttribute('aria-checked', match ? 'true' : 'false');
        }
    }

    /**
     * Phase 6 (2026-06-03) — is `obj` a bundled-clipart object? True for
     * both single-path SVGs (fabric.Path) and multi-element SVGs
     * (fabric.Group), since `groupSVGElements` returns a Path directly when
     * the SVG has one element. The `__pmIsArt` tag is set in addArtById
     * regardless of resulting type and rides save/load via PM_TO_JSON_PROPS.
     */
    function isArtObject(obj) {
        return !!(obj && obj.__pmIsArt);
    }

    /**
     * Phase 6 — fill/stroke value is "painted" if it's a non-empty real
     * color (not null, not 'none', not 'transparent', not inherit/initial).
     * Used to scope recolor to properties the SVG originally had — adding a
     * stroke where there was none would draw an unwanted outline, and adding
     * a fill where there was none would fill an open path.
     */
    function isPaintedValue(v) {
        if (!v || typeof v !== 'string') { return false; }
        var t = v.trim().toLowerCase();
        return t !== '' && t !== 'none' && t !== 'transparent' && t !== 'inherit' && t !== 'initial';
    }

    /**
     * Phase 6 multi-color (2026-06-03) — normalize a CSS color string to
     * lowercase 6-digit hex (#rrggbb) for stable comparison. Handles every
     * form fabric / browsers return: #rgb, #rrggbb, #rrggbbaa (alpha dropped),
     * rgb(...), rgba(...). Returns '' for empty / unpainted values so callers
     * can filter without a separate isPaintedValue() check.
     */
    function normalizeColor(v) {
        if (!isPaintedValue(v)) { return ''; }
        var s = String(v).trim().toLowerCase();
        // Backward-compat (2026-06-03 hotfix): old saved designs added before
        // class-art.php pre-substituted `currentColor → DEFAULT_FILL` carry
        // the literal string on rehydrate. Resolve it to the same default ink
        // PHP uses so __pmDistinctColors detection + swap matching work.
        // New designs never hit this branch since the SVG is clean at parse.
        if (s === 'currentcolor') { return '#1a1a1a'; }
        var m = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/.exec(s);
        if (m) { return '#' + m[1] + m[1] + m[2] + m[2] + m[3] + m[3]; }
        m = /^#([0-9a-f]{6})(?:[0-9a-f]{2})?$/.exec(s);
        if (m) { return '#' + m[1]; }
        m = /^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/.exec(s);
        if (m) {
            function hex2(n) {
                n = Math.max(0, Math.min(255, parseInt(n, 10) || 0));
                var h = n.toString(16);
                return h.length === 1 ? '0' + h : h;
            }
            return '#' + hex2(m[1]) + hex2(m[2]) + hex2(m[3]);
        }
        return ''; // unknown format — caller decides what to do
    }

    /**
     * Phase 6 multi-color — walk a bundled-clipart object recursively, return
     * unique normalized hex fills + strokes in insertion order. Called once
     * at add time (addArtById) and lazily on rehydrate (renderEditArtView)
     * for older saved designs that pre-date __pmDistinctColors persistence.
     */
    function collectDistinctArtColors(obj) {
        var seen = {};
        var out = [];
        function visit(node) {
            if (!node) { return; }
            if (typeof node.getObjects === 'function') {
                node.getObjects().forEach(visit);
            }
            var f = normalizeColor(node.fill);
            if (f && !seen[f]) { seen[f] = true; out.push(f); }
            var s = normalizeColor(node.stroke);
            if (s && !seen[s]) { seen[s] = true; out.push(s); }
        }
        visit(obj);
        return out;
    }

    /**
     * Phase 6 multi-color — clip-art unit price is now derived from the count
     * of distinct print colors, not a hardcoded '1'. Caps at 'full' past 6
     * since pm_pricing_rules.print_colors only goes to '6' + 'full'.
     */
    function colorCountToProfile(n) {
        if (n <= 1) { return '1'; }
        if (n === 2) { return '2'; }
        if (n === 3) { return '3'; }
        if (n === 4) { return '4'; }
        if (n === 5) { return '5'; }
        if (n === 6) { return '6'; }
        return 'full';
    }

    /**
     * Phase 6 — fill every field of the edit-art view from the active art
     * object: preview thumbnail (toDataURL at multiplier=2 for retina) +
     * one swap row per distinct color. Skipped silently if the inspector
     * landed here without an active art object (defensive against stale).
     *
     * Backward compat: older saved designs (pre-multi-color, 2026-06-03)
     * don't have __pmDistinctColors persisted. Lazy-init from the live
     * fabric state so they still get the new UX without losing fills.
     */
    function renderEditArtView() {
        if (!state.fabricCanvas) { return; }
        var active = state.fabricCanvas.getActiveObject();
        if (!isArtObject(active)) { return; }

        if (editArtImgEl && typeof active.toDataURL === 'function') {
            try {
                editArtImgEl.src = active.toDataURL({ format: 'png', multiplier: 2, withoutShadow: true });
                editArtImgEl.hidden = false;
            } catch (e) {
                editArtImgEl.hidden = true;
                editArtImgEl.removeAttribute('src');
            }
        }

        if (!Array.isArray(active.__pmDistinctColors) || !active.__pmDistinctColors.length) {
            active.__pmDistinctColors = collectDistinctArtColors(active);
        }
        if (!active.__pmColorMap || typeof active.__pmColorMap !== 'object') {
            active.__pmColorMap = {};
        }
        renderEditArtColorRows(active);
    }

    /**
     * Phase 6 multi-color (2026-06-03) — populate the swap-rows container
     * from the active object's __pmDistinctColors + __pmColorMap. One row
     * per ORIGINAL color (rows never re-order or re-key — keeps the UI
     * stable while the customer experiments). Each row =
     *   current chip + 9-swatch palette + "custom" chip
     * The 9 palette colors come from the same source-of-truth list used
     * by the PHP render_inspector_color_palette() helper. Keep them in
     * sync if either side ever changes.
     */
    var PM_ART_PALETTE = [
        { hex: '#000000', name: 'Black' },
        { hex: '#ffffff', name: 'White' },
        { hex: '#e53935', name: 'Red' },
        { hex: '#fb8c00', name: 'Orange' },
        { hex: '#fdd835', name: 'Yellow' },
        { hex: '#43a047', name: 'Green' },
        { hex: '#1e63d0', name: 'Blue' },
        { hex: '#8e24aa', name: 'Purple' },
        { hex: '#ec407a', name: 'Pink' }
    ];

    function renderEditArtColorRows(active) {
        if (!editArtRowsEl) { return; }
        editArtRowsEl.innerHTML = '';
        var origs = active.__pmDistinctColors || [];
        var map   = active.__pmColorMap || {};
        if (!origs.length) {
            var empty = document.createElement('p');
            empty.className = 'pm-designer-edit-art__empty';
            empty.textContent = 'No colors detected for this clipart.';
            editArtRowsEl.appendChild(empty);
            return;
        }

        origs.forEach(function (orig) {
            var current = normalizeColor(map[orig]) || orig;
            var row = document.createElement('div');
            row.className = 'pm-designer-edit-art__row';
            row.setAttribute('data-pm-orig-color', orig);

            // Header: current color chip + arrow + "Swap to" label.
            var head = document.createElement('div');
            head.className = 'pm-designer-edit-art__row-head';
            var currentChip = document.createElement('span');
            currentChip.className = 'pm-designer-edit-art__row-current';
            currentChip.style.background = current;
            currentChip.setAttribute('aria-label', 'Current color ' + current);
            currentChip.title = current;
            var label = document.createElement('span');
            label.className = 'pm-designer-edit-art__row-label';
            label.textContent = 'Swap to:';
            head.appendChild(currentChip);
            head.appendChild(label);
            row.appendChild(head);

            // Palette body: 9 swatches + custom chip (10 total).
            var palette = document.createElement('div');
            palette.className = 'pm-designer-color-palette pm-designer-edit-art__row-palette';
            palette.setAttribute('role', 'radiogroup');
            palette.setAttribute('aria-label', 'Replace ' + orig + ' with');
            PM_ART_PALETTE.forEach(function (p) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'pm-designer-color-swatch' + (p.hex === '#ffffff' ? ' pm-designer-color-swatch--light' : '');
                btn.setAttribute('role', 'radio');
                btn.setAttribute('aria-checked', normalizeColor(p.hex) === current ? 'true' : 'false');
                btn.setAttribute('data-pm-action', 'swap-art-color');
                btn.setAttribute('data-pm-orig', orig);
                btn.setAttribute('data-pm-new', p.hex);
                btn.setAttribute('data-pm-color', p.hex); // syncActivePaletteSwatch reads this
                btn.style.background = p.hex;
                btn.setAttribute('aria-label', p.name);
                btn.title = p.name;
                palette.appendChild(btn);
            });
            // Custom chip — rainbow conic gradient signals "pick any color".
            // Clicking dispatches the row's original color via dataset so the
            // shared <input type=color> change handler knows which row to swap.
            var customBtn = document.createElement('button');
            customBtn.type = 'button';
            customBtn.className = 'pm-designer-color-swatch pm-designer-color-swatch--custom';
            customBtn.setAttribute('data-pm-action', 'open-art-custom-picker');
            customBtn.setAttribute('data-pm-orig', orig);
            customBtn.setAttribute('aria-label', 'Custom color');
            customBtn.title = 'Custom color';
            palette.appendChild(customBtn);
            row.appendChild(palette);

            editArtRowsEl.appendChild(row);
        });
    }

    /**
     * Phase 6 multi-color — swap a single distinct color on the active art
     * object. Walks recursively, matching fill / stroke against `oldColor`
     * (normalized) and rewriting to `newColor`. Records the swap in
     * `__pmColorMap[origColor] = newColor` so save/load round-trips and
     * subsequent swaps of the same row find the current value through the
     * map even though the underlying paths have moved on.
     *
     * @param {string} origColor  The ORIGINAL detected color (row identity).
     * @param {string} newColor   The new color picked from palette or custom.
     */
    function swapArtColor(origColor, newColor) {
        var obj = getActiveTarget();
        if (!isArtObject(obj) || !origColor || !newColor) { return; }
        var origNorm = normalizeColor(origColor);
        var newNorm  = normalizeColor(newColor) || newColor;
        if (!origNorm) { return; }

        if (!obj.__pmColorMap || typeof obj.__pmColorMap !== 'object') {
            obj.__pmColorMap = {};
        }
        // "Current" value for this row = whatever we previously mapped origColor
        // to, defaulting back to the original. That's the value the paths
        // ACTUALLY hold right now — what we need to match for the swap.
        var currentNorm = normalizeColor(obj.__pmColorMap[origNorm]) || origNorm;
        if (currentNorm === newNorm) { return; } // no-op

        function repaint(node) {
            if (!node) { return; }
            if (typeof node.getObjects === 'function') {
                node.getObjects().forEach(repaint);
            }
            if (typeof node.set !== 'function') { return; }
            if (normalizeColor(node.fill)   === currentNorm) { node.set('fill', newNorm); }
            if (normalizeColor(node.stroke) === currentNorm) { node.set('stroke', newNorm); }
        }
        repaint(obj);

        obj.__pmColorMap[origNorm] = newNorm;

        state.fabricCanvas.requestRenderAll();
        state.fabricCanvas.fire('object:modified', { target: obj });
    }

    /**
     * Sync both the slider and its number-input twin to a given value, plus
     * the --pm-slider-value CSS variable for the liquid-glass fill.
     * Idempotent — safe to call on every render.
     */
    function syncSliderPair(bindKey, value) {
        if (!editTextSliders || !editTextSliders.length) { return; }
        for (var i = 0; i < editTextSliders.length; i++) {
            var el = editTextSliders[i];
            if (el.getAttribute('data-pm-bind') !== bindKey) { continue; }
            // Don't fight the input the user is currently dragging / typing in.
            if (el === document.activeElement) {
                if (el.type === 'range') { updateSliderFill(el); }
                continue;
            }
            el.value = String(value);
            if (el.type === 'range') { updateSliderFill(el); }
        }
    }

    /**
     * Object-modified hook for the inspector. Invalidates the row's cached
     * thumbnail so the next render picks up the change (scale, rotate, fill
     * swap), then re-renders the layer list + colors-in-use.
     *
     * Skips the full layer-list rerender when the focused element is a
     * layer-row text input — typing fires object:modified on every keystroke,
     * and rebuilding the DOM mid-keystroke would steal focus and break the
     * customer's rename flow. The input value is already correct; only the
     * thumb cache (irrelevant for text) and colors-in-use need updating.
     */
    function onObjectModifiedForInspector(e) {
        var obj = e && e.target;
        if (obj && obj.__pmObjectId) {
            delete state.layerThumbCache[obj.__pmObjectId];
        }
        var focused = typeof document !== 'undefined' ? document.activeElement : null;
        var typingInLayerRow = !!(focused && focused.matches && focused.matches('[data-pm-layer-text]'));
        if (!typingInLayerRow) {
            renderLayerRows();
        }
        renderColorsInUse();
        // Phase 3 — if the edit-image view is currently visible, refresh the
        // preview so post-drag/scale/rotate state reads correctly.
        if (inspectorEl && inspectorEl.getAttribute('data-pm-inspector') === 'edit-image') {
            renderEditImagePreview();
        }
        // Phase 4 — same idea for edit-text. Canvas-side scaling via corner
        // handles changes fontSize → the slider should reflect that.
        if (inspectorEl && inspectorEl.getAttribute('data-pm-inspector') === 'edit-text') {
            renderEditTextView();
        }
        // Phase 6 — same for edit-art so the preview refreshes after recolor
        // / scale / rotate, and the active swatch tracks the current fill.
        if (inspectorEl && inspectorEl.getAttribute('data-pm-inspector') === 'edit-art') {
            renderEditArtView();
        }
    }

    /* ============================================================
       Layers view — sew-nc Img 18 / Img 21 (Phase 2)
       ============================================================ */

    var layersListEl       = modal.querySelector('#pm-designer-layers');
    var layersHintEl       = modal.querySelector('#pm-designer-layers-hint');
    var colorsInUseEl      = modal.querySelector('.pm-designer-colors-in-use');
    var colorsInUseListEl  = modal.querySelector('#pm-designer-colors-in-use-list');
    var colorsInUseCountEl = modal.querySelector('#pm-designer-colors-in-use-count');
    // After Phase 3 the ACTIONS row appears in TWO places — the layers view
    // and the edit-image sub-view (and edit-text / edit-art in Phases 4 + 6).
    // Walk every instance so disabled state syncs across all visible rows.
    var actionsRowEls      = modal.querySelectorAll('.pm-designer-layers-actions__row');
    var editImagePreviewEl = modal.querySelector('#pm-designer-edit-image-preview');
    var editImageImgEl     = modal.querySelector('#pm-designer-edit-image-img');
    var editImageProfileEl     = modal.querySelector('#pm-designer-edit-image-profile');
    var editImageProfileHintEl = modal.querySelector('#pm-designer-edit-image-profile-hint');

    // Phase-4 edit-text refs. Textarea + horizontal font / color strips +
    // 3 liquid-glass sliders (letter-spacing / size / outline). All bound
    // to fabric properties on input — typing or dragging updates canvas live.
    var editTextContentEl     = modal.querySelector('#pm-designer-edit-text-content');
    var editTextFontsEl       = modal.querySelector('#pm-designer-edit-text-fonts');
    var editTextColorsEl      = modal.querySelector('#pm-designer-edit-text-colors');
    var editTextCustomInputEl = modal.querySelector('#pm-designer-edit-text-custom-input');
    var editTextSliders       = modal.querySelectorAll('[data-pm-bind]');

    // Phase-6 edit-art refs (2026-06-03). Preview <img> mirrors edit-image's
    // toDataURL approach; rows container is JS-populated (one swap row per
    // detected color); hidden native <input type=color> handles the "custom"
    // chip on each row.
    var editArtImgEl         = modal.querySelector('#pm-designer-edit-art-img');
    var editArtRowsEl        = modal.querySelector('#pm-designer-edit-art-rows');
    var editArtCustomInputEl = modal.querySelector('#pm-designer-edit-art-custom-input');

    /**
     * Tag a fabric object with a stable id so we can pair it with its layer
     * row + cached thumb across re-renders. Assigned lazily — the moment we
     * first see an object that doesn't have one yet.
     */
    function getOrAssignObjectId(obj) {
        if (!obj) { return ''; }
        if (!obj.__pmObjectId) {
            pmObjectIdSeq += 1;
            obj.__pmObjectId = 'pm-obj-' + pmObjectIdSeq;
        }
        return obj.__pmObjectId;
    }

    /**
     * Categorize a fabric object for layer-row treatment.
     *
     *   - text  → inline-editable input in the row (text content IS the name)
     *   - image → thumbnail in the row
     *   - art   → thumbnail in the row (bundled SVGs land as fabric.Group)
     *
     * Anything else falls through to 'image' for the thumb path so we never
     * render a row with neither input nor preview.
     */
    function layerTypeFor(obj) {
        if (!obj) { return 'image'; }
        if (isTextObject(obj)) { return 'text'; }
        if (obj.type === 'group') { return 'art'; }
        return 'image';
    }

    /**
     * Build a small thumbnail of a single fabric object on an offscreen canvas.
     * Cached per-object so re-renders don't redraw every layer's thumb every
     * fabric event — invalidated when the object is mutated (object:modified).
     */
    function buildLayerThumb(obj) {
        if (!obj || !window.fabric || typeof obj.toDataURL !== 'function') { return ''; }
        var id = getOrAssignObjectId(obj);
        if (state.layerThumbCache[id]) { return state.layerThumbCache[id]; }
        try {
            // multiplier sized so the resulting bitmap is roughly the CSS slot
            // (40×50) on a 2× display — fabric scales from object bounds.
            var url = obj.toDataURL({ format: 'png', multiplier: 1, withoutShadow: true });
            state.layerThumbCache[id] = url;
            return url;
        } catch (e) {
            // CORS-tainted images can throw; fall back to a clear pixel.
            return '';
        }
    }

    /**
     * Re-render the entire layers list for the active side. Cheap enough to
     * call on every fabric add/remove/modify — the list is rarely more than a
     * handful of rows and the DOM swap is contained to this <ul>.
     *
     * Display order is top-of-canvas first (matches Photoshop conventions),
     * which is the reverse of fabric's getObjects() bottom-to-top order.
     */
    function renderLayerRows() {
        if (!layersListEl || !state.fabricCanvas) { return; }
        var objects = state.fabricCanvas.getObjects();
        // Top of stack at top of list — reverse from fabric's bottom-to-top order.
        var ordered = objects.slice().reverse();
        var active  = state.fabricCanvas.getActiveObject();
        layersListEl.innerHTML = '';
        ordered.forEach(function (obj) {
            var row = buildLayerRow(obj, obj === active);
            if (row) { layersListEl.appendChild(row); }
        });
        // Phase 7 polish (2026-06-03) — show "Tap an object to edit" hint when
        // layers exist but nothing is selected, so the inactive ACTIONS row
        // makes sense. Hidden when a layer is active (ACTIONS lights up) or
        // when the canvas is empty (the empty-view takes over the inspector).
        if (layersHintEl) {
            layersHintEl.hidden = !objects.length || !!active;
        }
    }

    /**
     * Layer-row template reference. Cached once at module load — the template
     * markup (including SVG icons) lives in modal.php where it's easier to
     * read + maintain than a 25-line document.createElement chain in JS.
     */
    var layerRowTmpl = modal.querySelector('#pm-designer-layer-row-tmpl');

    /**
     * Build one layer-list row by cloning the <template>. Fills the body slot
     * with either the text input (for IText/Text/Textbox) or the thumbnail
     * (image/art). The single data-pm-object-id on the <li> is enough — the
     * action delegate walks up via closest() to find it.
     */
    function buildLayerRow(obj, isActive) {
        if (!layerRowTmpl) { return null; }
        var li = layerRowTmpl.content.firstElementChild.cloneNode(true);
        var id = getOrAssignObjectId(obj);
        var kind = layerTypeFor(obj);
        li.classList.add('pm-designer-layer--' + kind);
        if (isActive) { li.classList.add('pm-designer-layer--active'); }
        li.setAttribute('data-pm-object-id', id);

        var thumb = li.querySelector('[data-pm-layer-thumb]');
        var input = li.querySelector('[data-pm-layer-text]');
        if ('text' === kind) {
            input.value = String(obj.text || '');
            input.setAttribute('data-pm-layer-text', id);
            input.hidden = false;
        } else {
            thumb.src = buildLayerThumb(obj);
            thumb.hidden = false;
        }
        return li;
    }

    /**
     * Find a fabric object on the active canvas by its __pmObjectId. Used by
     * layer-row click delegates that only know the id from the DOM.
     */
    function findObjectById(id) {
        if (!id || !state.fabricCanvas) { return null; }
        var all = state.fabricCanvas.getObjects();
        for (var i = 0; i < all.length; i++) {
            if (all[i].__pmObjectId === id) { return all[i]; }
        }
        return null;
    }

    /**
     * Walk up from a clicked element to find the layer-row's object id. Used
     * by the click delegate so the action buttons inside a row don't need
     * their own copies of data-pm-object-id.
     */
    function getLayerIdFor(el) {
        var row = el && el.closest && el.closest('[data-pm-object-id]');
        return row ? row.getAttribute('data-pm-object-id') : '';
    }

    /**
     * Pencil-icon click on a layer row. Phase 2 just makes that layer the
     * active object so the top contextual toolbar can edit it; Phase 3-6
     * will reroute this to the matching edit-* inspector sub-view.
     */
    function selectLayerForEdit(id) {
        var obj = findObjectById(id);
        if (!obj || !state.fabricCanvas) { return; }
        state.fabricCanvas.setActiveObject(obj);
        state.fabricCanvas.requestRenderAll();
    }

    /**
     * Trash-icon click on a layer row. Removes that specific object (NOT
     * "active selection") so customers can prune layers without selecting
     * them first.
     */
    function deleteLayerById(id) {
        var obj = findObjectById(id);
        if (!obj || !state.fabricCanvas) { return; }
        state.fabricCanvas.remove(obj);
        // If the deleted row was active, drop the selection so the ACTIONS
        // row + top toolbar disable themselves.
        if (state.fabricCanvas.getActiveObject() === obj) {
            state.fabricCanvas.discardActiveObject();
        }
        state.fabricCanvas.requestRenderAll();
    }

    /**
     * Drag-reorder. Native HTML5 drag-and-drop (no SortableJS dep). The drag
     * handle is the only draggable region; row hover during drag draws an
     * accent top-border so the customer can see where the drop will land.
     * On drop, walk the new DOM order and re-emit fabric canvas.moveTo for
     * each row so fabric's internal z-order matches.
     */
    var dragSourceId = null;

    function onLayerDragStart(event) {
        var handle = event.target.closest('.pm-designer-layer__handle');
        if (!handle) { return; }
        var row = handle.closest('.pm-designer-layer');
        if (!row) { return; }
        dragSourceId = row.getAttribute('data-pm-object-id');
        row.classList.add('pm-designer-layer--dragging');
        if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', dragSourceId); // some browsers require a payload
        }
    }

    function onLayerDragOver(event) {
        var row = event.target.closest('.pm-designer-layer');
        if (!row || !dragSourceId || row.getAttribute('data-pm-object-id') === dragSourceId) { return; }
        event.preventDefault();
        if (event.dataTransfer) { event.dataTransfer.dropEffect = 'move'; }
        clearDragOverClasses();
        row.classList.add('pm-designer-layer--drag-over');
    }

    function onLayerDragLeave(event) {
        var row = event.target.closest('.pm-designer-layer');
        if (!row) { return; }
        row.classList.remove('pm-designer-layer--drag-over');
    }

    function onLayerDrop(event) {
        var row = event.target.closest('.pm-designer-layer');
        if (!row || !dragSourceId) { return; }
        event.preventDefault();
        var dropTargetId = row.getAttribute('data-pm-object-id');
        clearDragOverClasses();
        if (dropTargetId !== dragSourceId) {
            applyLayerDrop(dragSourceId, dropTargetId);
        }
        dragSourceId = null;
    }

    function onLayerDragEnd() {
        clearDragOverClasses();
        var rows = layersListEl ? layersListEl.querySelectorAll('.pm-designer-layer--dragging') : [];
        for (var i = 0; i < rows.length; i++) { rows[i].classList.remove('pm-designer-layer--dragging'); }
        dragSourceId = null;
    }

    function clearDragOverClasses() {
        if (!layersListEl) { return; }
        var rows = layersListEl.querySelectorAll('.pm-designer-layer--drag-over');
        for (var i = 0; i < rows.length; i++) { rows[i].classList.remove('pm-designer-layer--drag-over'); }
    }

    /**
     * Apply a drag-drop reorder. The dropped-on row is the new target; we
     * insert the source above it in the visual list (Photoshop convention).
     * Fabric's z-order is bottom-to-top so we have to flip when calling
     * canvas.moveTo: visual-top index 0 = fabric index (length - 1).
     */
    function applyLayerDrop(sourceId, targetId) {
        if (!state.fabricCanvas) { return; }
        var sourceObj = findObjectById(sourceId);
        if (!sourceObj) { return; }
        // Compute the new visual order based on the DOM after the drop.
        var rows = layersListEl ? layersListEl.querySelectorAll('.pm-designer-layer') : [];
        var newVisualOrder = [];
        for (var i = 0; i < rows.length; i++) {
            var id = rows[i].getAttribute('data-pm-object-id');
            if (id === sourceId) { continue; } // skip source — we re-insert below
            if (id === targetId) {
                newVisualOrder.push(sourceId);
            }
            newVisualOrder.push(id);
        }
        // Apply the new order to fabric (flipping to bottom-to-top).
        state.suspendHistory = true;
        try {
            var total = newVisualOrder.length;
            for (var j = 0; j < total; j++) {
                var obj = findObjectById(newVisualOrder[j]);
                if (obj) {
                    // Visual j (top→bottom) maps to fabric index (total - 1 - j).
                    state.fabricCanvas.moveTo(obj, total - 1 - j);
                }
            }
        } finally {
            state.suspendHistory = false;
        }
        state.fabricCanvas.requestRenderAll();
        state.fabricCanvas.fire('object:modified', { target: sourceObj });
        renderLayerRows();
    }

    /* ---------- COLORS IN USE block ---------- */

    /**
     * Walk every object on canvas and collect unique fills (and image strokes
     * if present). Lowercase-normalized so #FFF / #ffffff / rgb(255,255,255)
     * don't show up as three different chips. Hides the section when empty.
     */
    function renderColorsInUse() {
        if (!colorsInUseEl || !colorsInUseListEl || !state.fabricCanvas) { return; }

        // Build a list of CHIP descriptors per object. Three chip types:
        //   { kind: 'solid',   color: '#rrggbb' }    — single color circle
        //   { kind: 'multi',   colors: [...]    }    — conic gradient (image w/ many colors)
        //   (text + clipart contribute solid chips via obj.fill / strokes)
        // QA 2026-06-03 round 4: previously only walked obj.fill — for
        // images that returned nothing useful. Now images contribute their
        // pixel-detected dominant colors, and full-color images get a
        // single multi-color gradient chip instead of cluttering the panel.
        var seen = {};
        var chips = [];

        function addSolid(value) {
            if (!value || typeof value !== 'string') { return; }
            if (value === 'transparent' || value === 'inherit' || value === 'currentColor') { return; }
            var key = value.toLowerCase().replace(/\s+/g, '');
            if (seen[key]) { return; }
            seen[key] = true;
            chips.push({ kind: 'solid', color: value });
        }

        state.fabricCanvas.getObjects().forEach(function (obj) {
            if (obj.type === 'image') {
                if (!obj.__pmAutoColors) {
                    obj.__pmAutoColors = autoDetectImageColors(obj);
                }
                var dom = obj.__pmAutoColors.colors || [];
                // Full Color images get ONE chip — a conic gradient built
                // from their actual dominant colors. Cleaner than listing
                // 6+ tiny dots and visually signals "multicolor image".
                if (obj.__pmAutoColors.profile === 'full' && dom.length >= 4) {
                    chips.push({ kind: 'multi', colors: dom });
                    return;
                }
                // Few-color images: list each detected color as a chip,
                // deduped against text/clipart fills.
                dom.forEach(function (c) {
                    addSolid('rgb(' + c.r + ',' + c.g + ',' + c.b + ')');
                });
                return;
            }
            addSolid(obj.fill);
            addSolid(obj.stroke);
            // Bundled SVGs come in as groups — walk their children for fills.
            if (obj.type === 'group' && typeof obj.getObjects === 'function') {
                obj.getObjects().forEach(function (child) {
                    addSolid(child.fill);
                    addSolid(child.stroke);
                });
            }
        });

        colorsInUseListEl.innerHTML = '';
        if (!chips.length) {
            colorsInUseEl.hidden = true;
            if (colorsInUseCountEl) { colorsInUseCountEl.textContent = '0'; }
            return;
        }
        colorsInUseEl.hidden = false;
        if (colorsInUseCountEl) { colorsInUseCountEl.textContent = String(chips.length); }
        chips.forEach(function (chip) {
            var el = document.createElement('span');
            el.setAttribute('role', 'listitem');
            if (chip.kind === 'multi') {
                el.className = 'pm-designer-colors-in-use__chip pm-designer-colors-in-use__chip--multi';
                el.setAttribute('title', 'Multicolor image — ' + chip.colors.length + ' detected colors');
                // Conic gradient built from the image's actual dominant
                // colors. Repeat the first color at the end so the wheel
                // closes smoothly without a hard seam.
                var stops = chip.colors.map(function (c) {
                    return 'rgb(' + c.r + ',' + c.g + ',' + c.b + ')';
                });
                stops.push(stops[0]);
                el.style.background = 'conic-gradient(from 0deg, ' + stops.join(', ') + ')';
            } else {
                el.className = 'pm-designer-colors-in-use__chip';
                el.setAttribute('title', chip.color);
                el.style.background = chip.color;
            }
            colorsInUseListEl.appendChild(el);
        });
    }

    /* ---------- ACTIONS row state + clipboard ---------- */

    /**
     * Enable / disable every ACTIONS button based on selection + clipboard.
     * Called on every selection event + after copy/paste so the disabled
     * styling reflects what's actually doable right now.
     */
    function updateActionsRowState() {
        var hasSelection = !!(state.fabricCanvas && state.fabricCanvas.getActiveObject());
        var hasClipboard = !!state.clipboard;
        if (actionsRowEls && actionsRowEls.length) {
            for (var r = 0; r < actionsRowEls.length; r++) {
                var btns = actionsRowEls[r].querySelectorAll('[data-pm-action]');
                for (var i = 0; i < btns.length; i++) {
                    var btn = btns[i];
                    var action = btn.getAttribute('data-pm-action');
                    if (action === 'paste-object') {
                        btn.disabled = !hasClipboard;
                    } else {
                        btn.disabled = !hasSelection;
                    }
                }
            }
        }
        // Phase 3 QA fix — empty-state paste affordance. Shown when clipboard
        // has content so the customer can paste onto a side that doesn't yet
        // have any layers, without first adding a placeholder.
        var emptyPasteEl = modal.querySelector('#pm-designer-empty-paste');
        if (emptyPasteEl) {
            emptyPasteEl.hidden = !hasClipboard;
        }
    }

    /**
     * Copy the active object into state.clipboard. We use fabric's async
     * obj.clone so images / groups serialize their contents correctly. The
     * clone holds raw fabric object data (not just a reference) — that way
     * deleting the original after copy still leaves a valid paste target.
     */
    function copyActiveObject() {
        if (!state.fabricCanvas) { return; }
        var active = state.fabricCanvas.getActiveObject();
        if (!active) { return; }
        active.clone(function (cloned) {
            state.clipboard = cloned;
            updateActionsRowState();
            showToast((dict.i18n && dict.i18n.copiedToast) || 'Copied');
        });
    }

    /**
     * Add the clipboard contents to the active side. Cloned again so each
     * paste is independent — the customer can keep pasting after a copy
     * without sharing object references. Offset slightly so the new layer
     * doesn't perfectly overlap the source.
     */
    function pasteFromClipboard() {
        if (!state.fabricCanvas || !state.clipboard) { return; }
        state.clipboard.clone(function (cloned) {
            cloned.set({
                left: (cloned.left || 0) + 20,
                top:  (cloned.top  || 0) + 20,
                evented: true
            });
            // Reset the id so getOrAssignObjectId gives it a fresh one.
            delete cloned.__pmObjectId;
            state.fabricCanvas.add(cloned);
            state.fabricCanvas.setActiveObject(cloned);
            state.fabricCanvas.requestRenderAll();
            // object:added fires automatically and re-runs renderLayerRows.
        });
    }

    /* ---------- product-info view population ---------- */

    /**
     * One-shot render of the product-info sub-view (Edit Product reference).
     * Reads name / SKU / manufacturer / description from PMDesigner.product,
     * colors from window.PMVariants, sizes from window.PMQuote. Static — only
     * needs to be called once per modal lifetime since the product can't
     * change in this single-product MVP.
     */
    var productInfoRendered = false;

    function renderProductInfo() {
        if (productInfoRendered) { return; }
        var product = (dict && dict.product) || {};
        var nameEl  = modal.querySelector('#pm-designer-product-info-name');
        var modelEl = modal.querySelector('#pm-designer-product-info-model');
        var descEl  = modal.querySelector('#pm-designer-product-info-desc');
        var colorsContainer = modal.querySelector('#pm-designer-product-info-colors');
        var sizesContainer  = modal.querySelector('#pm-designer-product-info-sizes');

        if (nameEl && product.name) { nameEl.textContent = String(product.name); }
        if (modelEl) {
            var bits = [];
            if (product.manufacturer) { bits.push(String(product.manufacturer)); }
            if (product.sku)          { bits.push(String(product.sku)); }
            modelEl.textContent = bits.join(' | ');
        }
        if (descEl && product.description) {
            // PHP already wp_kses_post-cleaned this string; safe for innerHTML.
            descEl.innerHTML = String(product.description);
        }

        if (colorsContainer) {
            colorsContainer.innerHTML = '';
            var variants = (window.PMVariants && window.PMVariants.variants) || [];
            variants.forEach(function (v) {
                var swatch = document.createElement('span');
                swatch.className = 'pm-designer-product-info__color';
                swatch.setAttribute('role', 'listitem');
                swatch.setAttribute('title', String(v.label || v.id || v.slug || ''));
                swatch.style.background = String(v.hex || '#cccccc');
                colorsContainer.appendChild(swatch);
            });
        }

        if (sizesContainer) {
            sizesContainer.innerHTML = '';
            var sizes = normalizeSizes((window.PMQuote && window.PMQuote.sizes) || []);
            sizes.forEach(function (s) {
                var chip = document.createElement('span');
                chip.className = 'pm-designer-product-info__size';
                chip.setAttribute('role', 'listitem');
                chip.textContent = String(s.label || s.slug || '');
                sizesContainer.appendChild(chip);
            });
        }

        productInfoRendered = true;
    }

    /* ---------- inline text rename for layer rows ---------- */

    /**
     * Bind input events on the layer text fields. Delegated from the <ul>
     * so dynamically-added rows pick the handler up automatically.
     */
    if (layersListEl) {
        layersListEl.addEventListener('input', function (event) {
            var input = event.target.closest('[data-pm-layer-text]');
            if (!input) { return; }
            var id = input.getAttribute('data-pm-layer-text');
            var obj = findObjectById(id);
            if (!obj || !isTextObject(obj)) { return; }
            obj.set('text', input.value);
            // Invalidate the thumb (none for text, but keeps the cache honest)
            // and fire modified so dirty/save tracking + composite cache update.
            delete state.layerThumbCache[id];
            state.fabricCanvas.requestRenderAll();
            state.fabricCanvas.fire('object:modified', { target: obj });
        });

        // Row-body click → select that object on canvas. Excludes interactive
        // children (text input, drag-handle, pencil, trash) so they keep their
        // own behavior. Matches Photoshop / Figma layer-panel conventions.
        layersListEl.addEventListener('click', function (event) {
            if (event.target.closest('[data-pm-action]')) { return; }
            if (event.target.closest('input, .pm-designer-layer__handle')) { return; }
            var row = event.target.closest('.pm-designer-layer');
            if (!row) { return; }
            selectLayerForEdit(row.getAttribute('data-pm-object-id'));
        });

        // Drag-reorder wiring (HTML5 native).
        layersListEl.addEventListener('dragstart', onLayerDragStart);
        layersListEl.addEventListener('dragover',  onLayerDragOver);
        layersListEl.addEventListener('dragleave', onLayerDragLeave);
        layersListEl.addEventListener('drop',      onLayerDrop);
        layersListEl.addEventListener('dragend',   onLayerDragEnd);
    }

    /* ============================================================
       Edit-text view live input wiring (Phase 4)
       ============================================================ */

    // Textarea → obj.text. Live binding so the canvas updates per keystroke.
    if (editTextContentEl) {
        editTextContentEl.addEventListener('input', function () {
            var obj = getActiveTarget();
            if (!obj || !isTextObject(obj)) { return; }
            obj.set('text', editTextContentEl.value);
            state.fabricCanvas.requestRenderAll();
            state.fabricCanvas.fire('object:modified', { target: obj });
        });
    }

    // Phase 5 — Edit Image color-profile dropdown. Auto = clear the
    // override and re-run detection on next render. Specific value = save
    // as override on the object. Fires object:modified so dirty/save
    // tracking + the BUY NOW aggregation see the change.
    if (editImageProfileEl) {
        editImageProfileEl.addEventListener('change', function () {
            var obj = getActiveTarget();
            if (!obj || obj.type !== 'image') { return; }
            var val = editImageProfileEl.value;
            if (val === 'auto') {
                obj.__pmColorProfileOverride = false;
                obj.__pmColorProfile = autoDetectColorProfile(obj);
            } else {
                obj.__pmColorProfileOverride = true;
                obj.__pmColorProfile = val;
            }
            state.fabricCanvas.fire('object:modified', { target: obj });
            renderEditImageColorProfile(obj);
        });
    }

    // Phase 6 multi-color (2026-06-03) — native color picker shared by every
    // Edit Art row's "custom" chip. The chip click handler stashes the row's
    // original color on the input's dataset + opens the picker; on change we
    // read the dataset back to know which row to swap.
    if (editArtCustomInputEl) {
        editArtCustomInputEl.addEventListener('change', function () {
            var orig = editArtCustomInputEl.dataset.pmOrig || '';
            var picked = editArtCustomInputEl.value || '';
            if (!orig || !picked) { return; }
            swapArtColor(orig, picked);
        });
    }

    // Edit Text custom-color chip (2026-06-03 hotfix) — same pattern as
    // Edit Art but simpler: only one current text color, so no per-row
    // dataset bookkeeping. Pre-seeds the picker with the active object's
    // current fill so the OS picker opens on what's already there.
    if (editTextCustomInputEl) {
        editTextCustomInputEl.addEventListener('change', function () {
            var picked = editTextCustomInputEl.value || '';
            if (!picked) { return; }
            setActiveTextColor(picked);
        });
    }

    // Sliders + number inputs → fabric properties. Both inputs in a slider-row
    // share the same `data-pm-bind` key, so dragging one auto-syncs the other
    // via syncSliderPair() inside renderEditTextView (called from the
    // object:modified hook).
    if (editTextSliders && editTextSliders.length) {
        for (var i = 0; i < editTextSliders.length; i++) {
            (function (el) {
                el.addEventListener('input', function () {
                    var key = el.getAttribute('data-pm-bind');
                    var val = el.value;
                    if (el.type === 'range') { updateSliderFill(el); }
                    if (key === 'letter-spacing')  { setActiveCharSpacing(val); }
                    else if (key === 'font-size')  { setActiveFontSize(val); }
                    else if (key === 'outline')    { setActiveTextOutline(val); }
                });
            })(editTextSliders[i]);
        }
    }

    /**
     * Helper — fetch active object OR the first object in an active multi-
     * selection. Returns null if nothing selected.
     */
    function getActiveTarget() {
        if (!state.fabricCanvas) { return null; }
        return state.fabricCanvas.getActiveObject() || null;
    }

    function flipActiveObject(axis) {
        var obj = getActiveTarget();
        if (!obj) { return; }
        if ('h' === axis) { obj.set('flipX', !obj.flipX); }
        else              { obj.set('flipY', !obj.flipY); }
        obj.setCoords();
        state.fabricCanvas.requestRenderAll();
        // Trigger a modified event so dirty/save tracking + composite cache
        // invalidate, otherwise the next auto-save won't include the flip.
        state.fabricCanvas.fire('object:modified', { target: obj });
    }

    /**
     * Center the active object on the current side's print area (not the
     * canvas itself) — the print area is where prints actually go, so
     * "center" should be where the design ends up centered on the shirt,
     * not centered in dead canvas space.
     */
    function centerActiveObject(axis) {
        var obj = getActiveTarget();
        if (!obj) { return; }
        var areas = (window.PMDesigner && window.PMDesigner.printAreas) || {};
        var area = areas[state.activeSide];
        if (!area) {
            // No print area for this side — fall back to canvas center.
            area = { x: 0, y: 0, width: state.fabricCanvas.getWidth(), height: state.fabricCanvas.getHeight() };
        }
        var cx = area.x + (area.width / 2);
        var cy = area.y + (area.height / 2);
        // Use originX/Y center so the object's bounding-box center matches
        // the print-area center regardless of the object's anchor.
        obj.set({ originX: 'center', originY: 'center' });
        if ('h' === axis || 'both' === axis) { obj.set('left', cx); }
        if ('v' === axis || 'both' === axis) { obj.set('top',  cy); }
        obj.setCoords();
        // Re-run print-area clamp in case centering pushed any edge past the
        // zone (shouldn't, but defensive).
        constrainToPrintArea({ target: obj });
        state.fabricCanvas.requestRenderAll();
        state.fabricCanvas.fire('object:modified', { target: obj });
    }

    /**
     * Phase 7 polish (2026-06-03) — keyboard z-order. `[` sends the active
     * object one step toward the bottom of the stack; `]` brings it one step
     * toward the top. Matches Photoshop convention. Drag-reorder is still
     * the primary surface; this is just the keyboard counterpart.
     *
     * Fires `object:modified` so the composite cache / dirty flag track the
     * change, and re-renders the layers list since visual order changed.
     */
    function shiftActiveObjectZ(direction) {
        if (!state.fabricCanvas) { return; }
        var active = state.fabricCanvas.getActiveObject();
        if (!active) { return; }
        if (direction === 'forward') {
            state.fabricCanvas.bringForward(active);
        } else {
            state.fabricCanvas.sendBackwards(active);
        }
        state.fabricCanvas.requestRenderAll();
        state.fabricCanvas.fire('object:modified', { target: active });
        renderLayerRows();
    }

    /**
     * Phase 7 polish (2026-06-03) — Cmd/Ctrl-D duplicate. Clones the active
     * object inline (no clipboard write) and adds it offset by 20/20 so the
     * customer sees the copy as a distinct layer. Independent of the copy /
     * paste clipboard so duplicating doesn't clobber a pending paste.
     */
    function duplicateActiveObject() {
        if (!state.fabricCanvas) { return; }
        var active = state.fabricCanvas.getActiveObject();
        if (!active || typeof active.clone !== 'function') { return; }
        active.clone(function (cloned) {
            cloned.set({
                left: (cloned.left || 0) + 20,
                top:  (cloned.top  || 0) + 20,
                evented: true
            });
            delete cloned.__pmObjectId;
            state.fabricCanvas.add(cloned);
            state.fabricCanvas.setActiveObject(cloned);
            state.fabricCanvas.requestRenderAll();
        });
    }


    function deleteActiveObject() {
        if (!state.fabricCanvas) { return; }
        var active = state.fabricCanvas.getActiveObject();
        if (!active) { return; }
        // Multi-selection — fabric's `activeSelection` wraps the picks in a
        // group; `getObjects()` returns each underlying object so we remove
        // them individually rather than the (transient) group wrapper.
        if (active.type === 'activeSelection' && typeof active.getObjects === 'function') {
            active.getObjects().slice().forEach(function (o) { state.fabricCanvas.remove(o); });
            state.fabricCanvas.discardActiveObject();
        } else {
            state.fabricCanvas.remove(active);
        }
        state.fabricCanvas.requestRenderAll();
    }

    function setActiveFont(family) {
        var obj = getActiveTarget();
        if (!obj || !isTextObject(obj) || !family) { return; }
        obj.set('fontFamily', family);
        state.fabricCanvas.requestRenderAll();
        state.fabricCanvas.fire('object:modified', { target: obj });
    }

    function setActiveTextColor(color) {
        var obj = getActiveTarget();
        if (!obj || !isTextObject(obj) || !color) { return; }
        obj.set('fill', color);
        state.fabricCanvas.requestRenderAll();
        state.fabricCanvas.fire('object:modified', { target: obj });
    }

    /* ============================================================
       Side switching
       ============================================================ */

    function switchSide(nextSide) {
        if (!state.canvasReady || nextSide === state.activeSide) {
            setActiveSideTab(nextSide);
            return;
        }
        if (SIDES.indexOf(nextSide) === -1) {
            return;
        }
        captureActiveSide();
        state.activeSide = nextSide;
        setActiveSideTab(nextSide);
        hydrateSide(nextSide);
        refreshHistoryButtons();
        // If zoom is on, re-anchor on the new side's print-area center so
        // switching sides keeps the focal point on the printable zone.
        if (state.zoomed) { applyZoom(); }
    }

    function setActiveSideTab(sideId) {
        sideTabs.forEach(function (tab) {
            var isActive = tab.getAttribute('data-pm-side') === sideId;
            tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
    }

    /**
     * Toggle the has-content indicator dot on each side tab. The dot tells
     * the user "you designed on these sides" at a glance in Quantity /
     * Summary, where the canvas only shows the active side.
     */
    function refreshSideTabIndicators() {
        sideTabs.forEach(function (tab) {
            var sideId = tab.getAttribute('data-pm-side');
            tab.classList.toggle('pm-designer-side--has-content', sideHasContent(sideId));
        });
    }

    function cycleSide() {
        var idx = SIDES.indexOf(state.activeSide);
        var next = SIDES[(idx + 1) % SIDES.length];
        switchSide(next);
    }

    /* ============================================================
       Color sync (Plugin A → here)
       ============================================================ */

    function handleColorChanged(event) {
        var detail = event && event.detail;
        if (!detail || !detail.slug) {
            return;
        }
        // Cache metadata so popover + summary render fast without re-walking
        // window.PMVariants.
        state.colorsMeta[detail.slug] = {
            slug: detail.slug,
            label: detail.label || (getColorMeta(detail.slug) || {}).label || detail.slug,
            hex: detail.hex || (getColorMeta(detail.slug) || {}).hex || '#cccccc',
            views: detail.views || {},
            thumbnail: (detail.views && detail.views.front)
                || (getColorMeta(detail.slug) || {}).thumbnail
                || ''
        };
        primeColorImages(detail.slug);
        // Update activeColor + bgUrls so the canvas backdrop reskins, but DO
        // NOT auto-add to selectedColors (audit 2026-05-29 — previewing
        // colors on the homepage swatch grid was silently building up the
        // order with every color the customer hovered through). The active
        // color is moved into selectedColors when the customer commits via
        // open()/Design Now; additional colors come via the in-modal popover.
        setActiveColor(detail.slug);
        // If the designer is already open and this is the first color
        // selection, seed selectedColors so the strip/popover have something
        // to show. Subsequent previews just swap activeColor.
        if (state.isOpen && state.selectedColors.length === 0) {
            ensureColorState(detail.slug);
        }
        if (state.view === 'quantity' && colorsListEl) {
            renderColorCards();
        }
        if (state.colorsPopoverOpen) {
            renderColorsPopover();
        }
    }

    /**
     * Switch the canvas to a specific color. Updates each side's bgUrl from
     * the color's view-image map (if known), repaints the active side, and
     * keeps the product thumb in the footer in sync. Safe to call before
     * canvas init.
     */
    function setActiveColor(slug) {
        if (!slug) { return; }
        state.activeColor = slug;
        var meta = getColorMeta(slug);
        var views = (meta && meta.views) || {};
        SIDES.forEach(function (id) {
            if (views[id]) {
                state.sides[id].bgUrl = views[id];
            }
        });
        if (state.canvasReady) {
            if (views[state.activeSide]) {
                preloadImage(views[state.activeSide]).catch(function () {});
            }
            paintShirtForSide(state.activeSide);
        }
        renderColorStrip();
        refreshColorsBadges();
    }

    /**
     * Render the selected-colors strip in the design footer. Each color is a
     * small clickable shirt thumbnail; click swaps the canvas to that color
     * without re-opening the popover. Faster than the popover for a quick
     * "what does my design look like on Maroon" comparison.
     */
    function renderColorStrip() {
        if (!colorStripEl) { return; }
        colorStripEl.innerHTML = '';
        state.selectedColors.forEach(function (slug) {
            var meta = getColorMeta(slug) || { label: slug, hex: '#cccccc', thumbnail: '' };
            var isActive = (slug === state.activeColor);

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pm-designer-modal__color-thumb'
                + (isActive ? ' pm-designer-modal__color-thumb--active' : '');
            btn.setAttribute('data-pm-action', 'preview-color');
            btn.setAttribute('data-pm-color', slug);
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            btn.setAttribute('aria-label', 'Preview design on ' + meta.label);
            btn.title = meta.label;

            if (meta.thumbnail) {
                var img = document.createElement('img');
                img.src = meta.thumbnail;
                img.alt = '';
                btn.appendChild(img);
            } else {
                var fill = document.createElement('span');
                fill.className = 'pm-designer-modal__color-thumb-fill';
                fill.style.background = meta.hex;
                btn.appendChild(fill);
            }

            colorStripEl.appendChild(btn);
        });
        syncColorStripArrows();
    }

    /* QA round 6 (2026-06-04) — color-strip prev/next arrow helpers.
       Strip viewport is fixed-width (132 px desktop, 78 px mobile) so the
       strip overflows as soon as state.selectedColors gets long. Arrows
       scroll by one viewport's worth; mobile hides them via CSS but the
       sync still runs harmlessly. */
    function scrollColorStrip(direction) {
        if (!colorStripEl) { return; }
        var step = colorStripEl.clientWidth || 132;
        colorStripEl.scrollLeft += direction * step;
    }

    function syncColorStripArrows() {
        if (!colorStripEl) { return; }
        var prev = modal.querySelector('.pm-designer-modal__color-strip-arrow--prev');
        var next = modal.querySelector('.pm-designer-modal__color-strip-arrow--next');
        if (!prev || !next) { return; }
        // Use rAF so we measure after the freshly-appended thumbs lay out.
        requestAnimationFrame(function () {
            // QA round 7 (2026-06-04): hide arrows entirely (not just
            // disable) when the strip isn't overflowing — empty arrow
            // chrome next to a single thumb looks broken. Mobile keeps
            // them hidden via CSS regardless of state.
            var overflowing = colorStripEl.scrollWidth > colorStripEl.clientWidth + 1;
            prev.hidden = !overflowing;
            next.hidden = !overflowing;
            if (!overflowing) { return; }
            var atStart = colorStripEl.scrollLeft <= 1;
            var atEnd   = colorStripEl.scrollLeft + colorStripEl.clientWidth >= colorStripEl.scrollWidth - 1;
            prev.disabled = atStart;
            next.disabled = atEnd;
        });
    }

    /* ============================================================
       Toolbar — Select All, Clear, Undo, Redo, Zoom
       ============================================================ */

    function selectAll() {
        if (!state.fabricCanvas) { return; }
        var objs = state.fabricCanvas.getObjects();
        if (!objs.length) { return; }
        state.fabricCanvas.discardActiveObject();
        var sel = new window.fabric.ActiveSelection(objs, {
            canvas: state.fabricCanvas
        });
        state.fabricCanvas.setActiveObject(sel);
        state.fabricCanvas.requestRenderAll();
    }

    /**
     * Brief inline toast over the stage. Auto-hides after ~2.5s. Used for
     * feedback when an action can't run (e.g. Clear with nothing selected).
     * Re-showing while a previous toast is still visible just updates the
     * text + resets the hide timer.
     */
    function showToast(message) {
        if (!toastEl || !message) { return; }
        toastEl.textContent = message;
        toastEl.hidden = false;
        // Defer the visible-class toggle so the browser sees the opacity 0
        // state before the transition target — otherwise the fade-in is
        // skipped on the first call.
        window.requestAnimationFrame(function () {
            toastEl.classList.add('pm-designer-stage__toast--visible');
        });
        if (toastHideTimer) { window.clearTimeout(toastHideTimer); }
        toastHideTimer = window.setTimeout(function () {
            toastEl.classList.remove('pm-designer-stage__toast--visible');
            // Hide after the fade completes so screen readers don't keep
            // re-announcing the message on subsequent DOM updates.
            window.setTimeout(function () {
                if (!toastEl.classList.contains('pm-designer-stage__toast--visible')) {
                    toastEl.hidden = true;
                }
            }, 200);
        }, 2500);
    }

    /**
     * Clear acts on the current selection, not the whole canvas:
     *   - Nothing selected → toast "Select something to clear first."
     *   - Single object   → remove just that object
     *   - activeSelection → remove every object in the multi-pick
     *     (Select All + Clear is the path to clear everything)
     * Wraps the removal in `suspendHistory` + a single `captureHistory`
     * so undo restores the whole group in one step (same pattern as the
     * old wipe-everything behavior).
     */
    function clearSide() {
        if (!state.fabricCanvas) { return; }
        var active = state.fabricCanvas.getActiveObject();
        if (!active) {
            var i18n = (window.PMDesigner && window.PMDesigner.i18n) || {};
            showToast(i18n.clearNoSelection || 'Select something to clear first.');
            return;
        }
        var targets;
        if (active.type === 'activeSelection' && typeof active.getObjects === 'function') {
            targets = active.getObjects().slice();
        } else {
            targets = [active];
        }
        state.suspendHistory = true;
        state.fabricCanvas.discardActiveObject();
        targets.forEach(function (o) { state.fabricCanvas.remove(o); });
        state.suspendHistory = false;
        captureHistory();
        state.fabricCanvas.requestRenderAll();
    }

    function snapshotForHistory() {
        if (!state.fabricCanvas) { return null; }
        var json = state.fabricCanvas.toJSON(PM_TO_JSON_PROPS);
        delete json.backgroundImage;
        return JSON.stringify(json);
    }

    function captureHistory() {
        if (state.suspendHistory || !state.fabricCanvas) {
            return;
        }
        var snap = snapshotForHistory();
        if (snap === null) { return; }
        var h = state.history[state.activeSide];
        // Avoid pushing duplicates of the immediate top of the stack.
        if (h.undo.length && h.undo[h.undo.length - 1] === snap) {
            return;
        }
        h.undo.push(snap);
        if (h.undo.length > HISTORY_CAP) {
            h.undo.shift();
        }
        h.redo.length = 0;
        refreshHistoryButtons();
    }

    function restoreFromSnapshot(snap) {
        if (!state.fabricCanvas || !snap) { return; }
        state.suspendHistory = true;
        state.fabricCanvas.loadFromJSON(snap, function () {
            state.fabricCanvas.renderAll();
            state.suspendHistory = false;
        });
    }

    function undo() {
        var h = state.history[state.activeSide];
        if (h.undo.length === 0) { return; }
        var current = snapshotForHistory();
        var prev = h.undo.pop();
        if (current) {
            h.redo.push(current);
            if (h.redo.length > HISTORY_CAP) {
                h.redo.shift();
            }
        }
        restoreFromSnapshot(prev);
        refreshHistoryButtons();
    }

    function redo() {
        var h = state.history[state.activeSide];
        if (h.redo.length === 0) { return; }
        var current = snapshotForHistory();
        var next = h.redo.pop();
        if (current) {
            h.undo.push(current);
            if (h.undo.length > HISTORY_CAP) {
                h.undo.shift();
            }
        }
        restoreFromSnapshot(next);
        refreshHistoryButtons();
    }

    function refreshHistoryButtons() {
        var h = state.history[state.activeSide] || { undo: [], redo: [] };
        toolButtons.forEach(function (btn) {
            var tool = btn.getAttribute('data-pm-tool');
            if (tool === 'undo') { btn.disabled = h.undo.length === 0; }
            if (tool === 'redo') { btn.disabled = h.redo.length === 0; }
            if (tool === 'zoom') { btn.setAttribute('aria-pressed', state.zoomed ? 'true' : 'false'); }
        });
    }

    /**
     * Zoom level chosen so the active side's print area fills ~85% of the
     * visible stage with ~7-8% margin around it. Floor at 1.5x and cap at
     * 3.5x — sleeves have a 10% print area which would otherwise compute
     * to 8.5x and feel claustrophobic.
     */
    function computeZoomForActiveSide() {
        var areas = (window.PMDesigner && window.PMDesigner.printAreas) || {};
        var area = areas[state.activeSide];
        if (!area || !area.pct || !area.pct.width || !area.pct.height) { return 1.75; }
        var fit = Math.min(100 / area.pct.width, 100 / area.pct.height) * 0.85;
        return Math.max(1.5, Math.min(3.5, fit));
    }

    /**
     * Apply (or clear) zoom by CSS-transforming the stage frame. Anchored on
     * the active side's print-area center so the shirt + design layer + print
     * mask all scale together with the print area as the focal point. The
     * stage parent has `overflow: hidden` so anything outside the visible box
     * clips cleanly.
     *
     * Re-runs on side change so the focus follows whichever print area is
     * active. Fabric pointer hit-testing handles CSS transforms via
     * `getBoundingClientRect`, so dragging still works at any zoom level.
     */
    function applyZoom() {
        if (!stageFrameEl) { return; }
        // Quantity / summary views render a clean full-frame preview — never
        // zoom in those, even if the toggle is on. The toggle state persists
        // so returning to the design view re-applies it.
        if (!state.zoomed || state.view !== 'design') {
            stageFrameEl.style.transform = '';
            stageFrameEl.style.transformOrigin = '';
            return;
        }
        var areas = (window.PMDesigner && window.PMDesigner.printAreas) || {};
        var area = areas[state.activeSide];
        var originX = 50;
        var originY = 50;
        if (area && area.pct) {
            originX = area.pct.left + area.pct.width  / 2;
            originY = area.pct.top  + area.pct.height / 2;
        }
        var zoom = computeZoomForActiveSide();
        stageFrameEl.style.transformOrigin = originX + '% ' + originY + '%';
        stageFrameEl.style.transform = 'scale(' + zoom + ')';
    }

    function toggleZoom() {
        state.zoomed = !state.zoomed;
        applyZoom();
        refreshHistoryButtons();
    }

    /* ============================================================
       Right panel — Upload Image, Add Text
       ============================================================ */

    function triggerImageUpload() {
        if (imageInput) {
            imageInput.value = '';
            imageInput.click();
        }
    }

    function handleImageInput(event) {
        var file = event.target.files && event.target.files[0];
        loadImageFromFile(file);
    }

    /* ============================================================
       Auto color-profile detection — Phase 5 (2026-06-03)
       ============================================================

       Replaces the originally-planned Color Profile modal at upload time.
       Walks the uploaded image's pixels via offscreen canvas, quantizes
       colors into perceptual buckets (so anti-aliasing artifacts collapse
       to the parent color), counts unique buckets, returns a profile
       string matching PM_Quote_Engine's print_colors keys:
         '1' | '2' | '3' | '4' | '5' | '6' | 'full'

       Mostly accurate for typical clipart / logos / monochrome designs.
       Photographic images naturally land at 'full' (correct). The Edit
       Image view exposes an inline override dropdown for the rare cases
       where customer + auto-detect disagree (e.g. 2-color design saved
       as a JPEG with lossy artifacts inflates the count). */
    /**
     * Detect the color profile + dominant colors of a fabric.Image. Returns
     * an object: { profile, colors } where colors is an array of {r,g,b,count}
     * sorted by pixel count descending. Profile maps to PM_Quote_Engine's
     * print_colors key ('bw' / '1' / '2' / '3' / '4' / '5' / '6' / 'full').
     *
     * Pipeline:
     *   1. Sample image at 256px shorter side (4× detail vs 128 — needed for
     *      collage / multi-subject images at typical upload sizes).
     *   2. 4-bit quantization per channel → 4096 buckets, count occurrences.
     *      Coarser than 5-bit so a shaded color (highlights + shadows of the
     *      same hue) clusters into one bucket. Saves us from over-counting
     *      shaded 3D characters.
     *   3. Significance filter: keep only buckets with ≥ max(10, 0.2% × visible)
     *      pixels. Drops anti-aliasing fringe noise.
     *   4. **Blend-merge** (QA round 4 — 2026-06-03): for each surviving
     *      bucket, check if it lies on the line segment between two OTHER
     *      buckets AND its count is much smaller than both. That's the
     *      signature of an anti-aliasing edge band — purple+white circle's
     *      edge produces a "purple-white midpoint" bucket of significant
     *      size but smaller than either parent. Drop it.
     *   5. Count remaining → profile + colors list.
     */
    function autoDetectImageColors(fabricImg) {
        try {
            var src = fabricImg && (fabricImg._element || fabricImg);
            if (!src || !src.width || !src.height) {
                return { profile: 'full', colors: [] };
            }
            var maxDim = 256;
            var ratio  = Math.min(maxDim / src.width, maxDim / src.height, 1);
            var w      = Math.max(1, Math.floor(src.width  * ratio));
            var h      = Math.max(1, Math.floor(src.height * ratio));
            var off    = document.createElement('canvas');
            off.width  = w;
            off.height = h;
            var ctx    = off.getContext('2d');
            ctx.drawImage(src, 0, 0, w, h);
            var pixels = ctx.getImageData(0, 0, w, h).data;

            var buckets = {};
            var visibleCount = 0;
            for (var i = 0; i < pixels.length; i += 4) {
                var a = pixels[i + 3];
                if (a < 24) { continue; }
                var r4 = pixels[i]     >> 4;
                var g4 = pixels[i + 1] >> 4;
                var b4 = pixels[i + 2] >> 4;
                var key = (r4 << 8) | (g4 << 4) | b4;
                buckets[key] = (buckets[key] || 0) + 1;
                visibleCount++;
            }
            if (visibleCount === 0) {
                return { profile: '1', colors: [] };
            }

            var threshold = Math.max(10, Math.floor(visibleCount * 0.002));

            // Significance filter. Convert each surviving bucket's quantized
            // key back to mid-range RGB (e.g., bucket 5 in a 16-step axis →
            // value 5*16+8 = 88). Mid-range avoids the off-by-one error of
            // multiplying by 16 (which biases everything dark).
            var sigBuckets = [];
            for (var k in buckets) {
                if (buckets[k] < threshold) { continue; }
                var keyN = Number(k);
                var br = ((keyN >> 8) & 0x0F);
                var bg = ((keyN >> 4) & 0x0F);
                var bb = (keyN & 0x0F);
                sigBuckets.push({
                    r: br * 16 + 8,
                    g: bg * 16 + 8,
                    b: bb * 16 + 8,
                    count: buckets[k]
                });
            }
            // Sort desc by count — largest regions first. Helps blend-merge
            // identify parents (large) vs blends (small).
            sigBuckets.sort(function (a, b) { return b.count - a.count; });

            // Blend-merge — drop buckets that look like anti-aliasing edges
            // between two larger buckets. See isAntialiasingBlend() below.
            var distinct = [];
            for (var bi = 0; bi < sigBuckets.length; bi++) {
                var B = sigBuckets[bi];
                var blend = false;
                for (var pi = 0; pi < sigBuckets.length && !blend; pi++) {
                    if (pi === bi) { continue; }
                    for (var pj = pi + 1; pj < sigBuckets.length; pj++) {
                        if (pj === bi) { continue; }
                        if (isAntialiasingBlend(B, sigBuckets[pi], sigBuckets[pj])) {
                            blend = true;
                            break;
                        }
                    }
                }
                if (!blend) { distinct.push(B); }
            }

            // Classify each distinct bucket as grayscale or chromatic. A
            // grayscale bucket has R/G/B within ~16 of each other (one
            // quantum of 4-bit precision).
            var chromatic = [];
            var grays = [];
            distinct.forEach(function (b) {
                var range = Math.max(b.r, b.g, b.b) - Math.min(b.r, b.g, b.b);
                if (range <= 16) { grays.push(b); }
                else             { chromatic.push(b); }
            });

            var total = distinct.length;
            var profile;
            if (chromatic.length === 0 && grays.length > 0) {
                // Pure grayscale design: black/white art. Map to 'bw' OR
                // '1' depending on whether we have multiple gray shades.
                profile = grays.length > 1 ? 'bw' : '1';
            } else if (total === 1) {
                profile = '1';
            } else if (total <= 6) {
                profile = String(total);
            } else {
                profile = 'full';
            }

            return { profile: profile, colors: distinct };
        } catch (e) {
            // CORS-tainted external images can throw on getImageData. Fall
            // back to the safe upper bound — customer pays max if we can't
            // tell. Same default the system used pre-Phase-5.
            return { profile: 'full', colors: [] };
        }
    }

    /**
     * Compatibility shim — the rest of the system still calls the old name.
     * Profile-only callers don't need the colors list.
     */
    function autoDetectColorProfile(fabricImg) {
        return autoDetectImageColors(fabricImg).profile;
    }

    /**
     * Is bucket B an anti-aliasing edge between buckets A and C?
     *
     * Test: B lies near the line segment A→C in RGB space, at an interior
     * position (alpha between 0.15 and 0.85 — not too close to either
     * endpoint), AND B's pixel count is much smaller than the smaller of
     * A and C (so we don't wrongly merge a real magenta region between
     * a red region and a blue region — those would be roughly equal in
     * count, not a smaller edge band).
     */
    function isAntialiasingBlend(B, A, C) {
        var ABr = B.r - A.r, ABg = B.g - A.g, ABb = B.b - A.b;
        var ACr = C.r - A.r, ACg = C.g - A.g, ACb = C.b - A.b;

        var dotABAC = ABr * ACr + ABg * ACg + ABb * ACb;
        var dotACAC = ACr * ACr + ACg * ACg + ACb * ACb;
        if (dotACAC === 0) { return false; }  // A === C, degenerate

        var alpha = dotABAC / dotACAC;
        if (alpha <= 0.15 || alpha >= 0.85) { return false; }

        // Distance from B to its projection on the A→C line.
        var Pr = A.r + alpha * ACr;
        var Pg = A.g + alpha * ACg;
        var Pb = A.b + alpha * ACb;
        var dr = B.r - Pr, dg = B.g - Pg, db = B.b - Pb;
        var distSq = dr * dr + dg * dg + db * db;
        // 24 RGB units in any direction is "on the line" — tight enough to
        // exclude unrelated colors, loose enough for typical anti-aliasing.
        if (distSq > 576) { return false; }

        // Parent-child size sanity. Real anti-aliasing edges are typically
        // 20-50% the size of their smaller parent. If B is similar size to
        // its parents (≥40% of min), it's probably a real color, not a blend.
        var smallerParent = Math.min(A.count, C.count);
        if (B.count > smallerParent * 0.4) { return false; }

        return true;
    }

    /* ============================================================
       Upload auto-downscale (§0 pre-launch task — shipped 2026-06-10)
       ============================================================ */

    /**
     * Caps for uploaded images BEFORE they enter fabric. fabric inlines the
     * dataURL verbatim into the design JSON, and both the save endpoint and
     * the BUY NOW endpoint cap that JSON at 2 MB (MAX_DESIGN_JSON_BYTES in
     * class-storage.php / class-cart.php). A raw phone photo is 3-8 MB and
     * base64 inflates it a further ~4/3× — so without this pass any design
     * containing an un-shrunk photo silently lost its save, its print files,
     * and (pre-2026-06-05) its cart preview. 2000 px covers the full print
     * canvas at 600×750 with retina headroom; the char budget (~1 MB binary)
     * leaves room for a second image inside the same 2 MB JSON cap.
     */
    var UPLOAD_MAX_DIM = 2000;
    var UPLOAD_MAX_DATAURL_CHARS = 1.4 * 1024 * 1024;

    /**
     * Mirror of MAX_DESIGN_JSON_BYTES on the server (class-storage.php +
     * class-cart.php, both 2 MB). Checked client-side before save / BUY NOW
     * so an over-budget design fails LOUDLY with a readable message instead
     * of the server silently dropping the JSON — the root cause of the
     * 2026-06-05 "cart shows plain shirt" bug class.
     */
    var MAX_DESIGN_JSON_CHARS = 2097152; // 2 MB

    /**
     * Downscale + re-encode an uploaded image dataURL when it exceeds the
     * dimension or byte budget. Transparency-aware: sources with any alpha
     * stay PNG (JPEG would bake a white box behind logos); opaque sources
     * re-encode as JPEG@0.85 (8-10× smaller for photos). Steps the longest
     * side down 2000 → 1600 → 1200 → 900 until the encoded payload fits the
     * char budget; resolves with the smallest attempt as a best effort if
     * even 900 px can't fit (e.g. a noisy transparent PNG). Resolves with
     * the ORIGINAL dataURL on any decode error so the upload path never
     * hard-fails because of this pass.
     */
    function downscaleUploadDataUrl(dataUrl) {
        return new Promise(function (resolve) {
            var img = new Image();
            img.onload = function () {
                var w = img.naturalWidth || img.width;
                var h = img.naturalHeight || img.height;
                if (!w || !h) { resolve(dataUrl); return; }
                if (Math.max(w, h) <= UPLOAD_MAX_DIM && dataUrl.length <= UPLOAD_MAX_DATAURL_CHARS) {
                    resolve(dataUrl);
                    return;
                }
                var keepAlpha = imageHasAlpha(img);
                var steps = [UPLOAD_MAX_DIM, 1600, 1200, 900];
                var best = '';
                for (var i = 0; i < steps.length; i++) {
                    var out = encodeScaled(img, w, h, steps[i], keepAlpha);
                    if (!out) { continue; }
                    best = out;
                    if (out.length <= UPLOAD_MAX_DATAURL_CHARS) { break; }
                }
                resolve(best || dataUrl);
            };
            img.onerror = function () { resolve(dataUrl); };
            img.src = dataUrl;
        });
    }

    /**
     * Sample the image's alpha channel on a 64 px thumbnail. Cheap enough to
     * run once per upload; a single pixel under 250 alpha counts as
     * transparent (logos with soft anti-aliased edges must stay PNG).
     */
    function imageHasAlpha(img) {
        try {
            var size = 64;
            var c = document.createElement('canvas');
            c.width = size;
            c.height = size;
            var ctx = c.getContext('2d');
            ctx.drawImage(img, 0, 0, size, size);
            var data = ctx.getImageData(0, 0, size, size).data;
            for (var i = 3; i < data.length; i += 4) {
                if (data[i] < 250) { return true; }
            }
            return false;
        } catch (e) {
            // getImageData can't taint on FileReader dataURLs, but stay
            // defensive: assume alpha so we never destroy transparency.
            return true;
        }
    }

    /**
     * Draw the image scaled to `maxDim` on its longest side and return the
     * re-encoded dataURL ('' on failure). Never upscales.
     */
    function encodeScaled(img, w, h, maxDim, keepAlpha) {
        try {
            var scale = Math.min(1, maxDim / Math.max(w, h));
            var c = document.createElement('canvas');
            c.width = Math.max(1, Math.round(w * scale));
            c.height = Math.max(1, Math.round(h * scale));
            var ctx = c.getContext('2d');
            ctx.drawImage(img, 0, 0, c.width, c.height);
            return keepAlpha ? c.toDataURL('image/png') : c.toDataURL('image/jpeg', 0.85);
        } catch (e) {
            return '';
        }
    }

    /**
     * Add an image to the canvas from a File object. Shared by the native
     * file-input change handler AND the drag-and-drop handler — keeps both
     * paths identical (placement + scaling + future color-profile detection).
     */
    function loadImageFromFile(file) {
        if (!file || !state.fabricCanvas) { return; }
        if (!/^image\//.test(file.type || '')) { return; }
        var reader = new FileReader();
        reader.onload = function (e) {
            // Auto-downscale BEFORE fabric sees the image — fabric stores the
            // dataURL verbatim in the design JSON (see UPLOAD_MAX_DIM above).
            downscaleUploadDataUrl(String(e.target.result)).then(function (finalUrl) {
                window.fabric.Image.fromURL(finalUrl, function (img) {
                    if (!img) { return; }
                    // Phase 5 2026-06-03: auto-detect color profile + dominant
                    // colors from the image's pixels. Profile informs the
                    // per-side print-cost calc at BUY NOW; the dominant colors
                    // feed the COLORS IN USE block. Cached on __pmAutoColors so
                    // the scan only runs once per image.
                    img.__pmAutoColors = autoDetectImageColors(img);
                    img.__pmColorProfile = img.__pmAutoColors.profile;
                    // Phase 4 polish: place inside print area, centered,
                    // bounded to 80%.
                    placeNewObjectInPrintArea(img);
                    state.fabricCanvas.add(img).setActiveObject(img);
                    state.fabricCanvas.requestRenderAll();
                });
            });
        };
        reader.readAsDataURL(file);
    }

    function addText() {
        if (!state.fabricCanvas) { return; }
        var text = new window.fabric.IText('Your text', {
            fontFamily: 'Inter, system-ui, sans-serif',
            fontSize: 48,
            fill: '#0a0a0a',
            editable: true
        });
        // Phase 5 — text starts as a single-color object. User can change
        // color via the Edit Text view but the print process still treats
        // the layer as a single color regardless of which fill they pick.
        text.__pmColorProfile = '1';
        // Phase 4 polish 2026-06-03: place inside the active side's print area,
        // centered + at most 80% of its size. Falls back to canvas-center for
        // sides without a configured print area.
        placeNewObjectInPrintArea(text);
        state.fabricCanvas.add(text).setActiveObject(text);
        // Phase 8 (2026-06-03) — mobile auto-opens the Edit Text sheet so the
        // customer can type into the textarea instead of fighting fabric's
        // unreliable iOS IText keyboard. Desktop keeps the inline-edit flow.
        if (isMobile()) {
            openMobileInspector();
            // Defer focus to give the sheet's transform animation a frame.
            window.requestAnimationFrame(function () {
                if (editTextContentEl) { editTextContentEl.focus(); editTextContentEl.select(); }
            });
        } else {
            text.enterEditing();
            text.selectAll();
        }
        state.fabricCanvas.requestRenderAll();
    }

    /* ============================================================
       Responsive canvas sizing
       ============================================================ */

    function fitCanvasToStage() {
        if (!state.fabricCanvas || !stageEl) { return; }
        var rect = stageEl.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) { return; }
        // Phase 8 (2026-06-03) — subtract horizontal padding from the
        // available width so the canvas leaves room for the floating tool
        // rails on mobile. getBoundingClientRect() returns the FULL outer
        // box (including padding); without this subtraction the canvas
        // would scale to the full width and visually overlap the rails.
        // Cheap on desktop (no padding → no-op).
        var cs   = typeof window.getComputedStyle === 'function' ? window.getComputedStyle(stageEl) : null;
        var padX = cs ? (parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.paddingRight)  || 0) : 0;
        var padY = cs ? (parseFloat(cs.paddingTop)  || 0) + (parseFloat(cs.paddingBottom) || 0) : 0;
        var availW = Math.max(0, rect.width  - padX);
        var availH = Math.max(0, rect.height - padY);
        // Largest inscribed 4:5 box that fits the stage. Sizing the frame
        // (not just the canvas) is what keeps shirt <img>, print-area mask,
        // and fabric canvas at the same aspect ratio — `aspect-ratio: 4/5`
        // alone breaks when `max-height: 100%` clamps height without
        // shrinking width proportionally on short viewports.
        // Cap at 1.0 so the frame never exceeds the canvas's internal 600x750
        // (matches the existing CSS `max-width: 600px`; without this cap a
        // wide+tall viewport could overflow that cap and re-stretch the frame).
        var scale = Math.min(availW / canvasW, availH / canvasH, 1);
        if (!(scale > 0) || !isFinite(scale)) { return; }
        var w = Math.floor(canvasW * scale);
        var h = Math.floor(canvasH * scale);
        if (stageFrameEl) {
            stageFrameEl.style.width = w + 'px';
            stageFrameEl.style.height = h + 'px';
        }
        // CSS-only resize — keeps internal coords stable for serialization.
        state.fabricCanvas.setDimensions(
            { width: w, height: h },
            { cssOnly: true }
        );
        // Fabric 5.3's setDimensions(cssOnly:true) calls _initRetinaScaling
        // unconditionally, which on any retina display (Mac, modern iPhone)
        // sets `canvas.width = this.width * dpr` and `canvas.height = ...`.
        // Touching the canvas `width`/`height` attribute clears the pixel
        // buffer — and fabric only auto-renders when cssOnly is false. So
        // without this explicit render, every refit blanks the objects on
        // retina screens. Surfaces hardest with ResizeObserver firing on
        // every toolbar show/hide.
        state.fabricCanvas.requestRenderAll();
    }

    var resizeRaf = null;
    function scheduleFit() {
        if (resizeRaf) { return; }
        resizeRaf = window.requestAnimationFrame(function () {
            resizeRaf = null;
            fitCanvasToStage();
        });
    }

    /* ============================================================
       View routing — design ↔ quantity
       ============================================================ */

    function showView(name) {
        if (name !== 'design' && name !== 'quantity' && name !== 'summary') {
            return;
        }
        state.view = name;
        if (dialog) {
            dialog.setAttribute('data-pm-view', name);
        }
        setCanvasInteractive(name === 'design');
        if (name === 'quantity' || name === 'summary') {
            // Auto-jump to a side that actually has the user's design — if
            // they designed on Front but were last looking at Back, the
            // preview would otherwise be blank.
            ensureActiveSideHasContent();
            // And make sure the indicator dots are up to date — the active
            // side might have just changed.
            refreshSideTabIndicators();
        }
        if (name === 'quantity') {
            // Always re-render — colors may have been added or removed since
            // the last visit, and the active color may have shifted.
            renderColorCards();
        } else if (name === 'summary') {
            loadSummary();
        }
        // Re-fit the canvas — workspace columns changed, so the stage box did too.
        // Re-apply zoom too: design view honors `state.zoomed`; quantity / summary
        // always render full-frame so the preview isn't cropped.
        window.requestAnimationFrame(function () {
            fitCanvasToStage();
            applyZoom();
            if (state.fabricCanvas) { state.fabricCanvas.requestRenderAll(); }
        });
    }

    /**
     * Switch the active side to one that actually has design content, so
     * Quantity / Summary previews never show a blank shirt while design
     * objects exist on another side. Order of preference: front, back,
     * left sleeve, right sleeve.
     */
    function ensureActiveSideHasContent() {
        if (sideHasContent(state.activeSide)) { return; }
        for (var i = 0; i < SIDES.length; i++) {
            if (sideHasContent(SIDES[i])) {
                switchSide(SIDES[i]);
                return;
            }
        }
    }

    function setCanvasInteractive(on) {
        if (!state.fabricCanvas) { return; }
        state.fabricCanvas.selection = !!on;
        state.fabricCanvas.skipTargetFind = !on;
        state.fabricCanvas.forEachObject(function (o) {
            o.selectable = !!on;
            o.evented = !!on;
        });
        if (!on) {
            state.fabricCanvas.discardActiveObject();
        }
        state.fabricCanvas.requestRenderAll();
    }

    /* ============================================================
       Quantity panel — per-color cards, steppers, MOQ gating
       ============================================================ */

    function renderColorCards() {
        if (!colorsListEl) { return; }
        colorsListEl.innerHTML = '';
        state.selectedColors.forEach(function (slug) {
            colorsListEl.appendChild(buildColorCard(slug));
        });
        refreshItemsCount();
    }

    function buildColorCard(colorSlug) {
        var meta = getColorMeta(colorSlug) || { label: colorSlug, hex: '#cccccc', thumbnail: '' };
        var qtyByColor = state.sizeQtyByColor[colorSlug] || {};
        var colorTotal = 0;
        SIZES.forEach(function (s) { colorTotal += qtyByColor[s.slug] || 0; });

        var li = document.createElement('li');
        li.className = 'pm-designer-color-card';
        li.setAttribute('data-pm-color-card', colorSlug);

        // Head — thumb + name + items count + remove button.
        var head = document.createElement('div');
        head.className = 'pm-designer-color-card__head';

        var thumb;
        if (meta.thumbnail) {
            thumb = document.createElement('img');
            thumb.className = 'pm-designer-color-card__thumb';
            thumb.src = meta.thumbnail;
            thumb.alt = meta.label;
        } else {
            thumb = document.createElement('span');
            thumb.className = 'pm-designer-color-card__thumb';
            thumb.style.background = meta.hex;
        }

        var title = document.createElement('div');
        title.className = 'pm-designer-color-card__title';
        /* QA round 13 (2026-06-04) — product name now appears on each
           card on mobile (sew-nc layout). Hidden on desktop via CSS,
           which keeps its compact head: small thumb + color name + remove. */
        var product = document.createElement('span');
        product.className = 'pm-designer-color-card__product';
        product.textContent = ((dict && dict.product && dict.product.name) || '');
        var name = document.createElement('span');
        name.className = 'pm-designer-color-card__name';
        name.textContent = meta.label;
        var items = document.createElement('span');
        items.className = 'pm-designer-color-card__items';
        items.setAttribute('data-pm-color-items', colorSlug);
        items.innerHTML = '<strong>' + String(colorTotal) + '</strong> items';
        title.appendChild(product);
        title.appendChild(name);
        title.appendChild(items);

        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'pm-designer-color-card__remove';
        remove.setAttribute('data-pm-action', 'remove-color');
        remove.setAttribute('data-pm-color', colorSlug);
        remove.setAttribute('aria-label', 'Remove ' + meta.label + ' from this order');
        remove.textContent = '×';
        // Active color can be removed too, but only if there's something else
        // to fall back to (we keep at least one color in the order).
        if (state.selectedColors.length <= 1) {
            remove.disabled = true;
        }

        head.appendChild(thumb);
        head.appendChild(title);
        head.appendChild(remove);

        /* QA round 13 (2026-06-04) — big design composite preview for this
           color, shown between head and sizes on mobile (sew-nc layout).
           Hidden on desktop. Sources from getOrBuildComposite which renders
           the design over the shirt for the active side + color, cached. */
        var preview = document.createElement('img');
        preview.className = 'pm-designer-color-card__preview';
        preview.alt = '';
        preview.setAttribute('data-pm-color-preview', colorSlug);
        // Placeholder while composite resolves — the variant thumbnail (just
        // the colored shirt) is a sensible stand-in so the layout doesn't
        // jump when the composite lands.
        if (meta.thumbnail) { preview.src = meta.thumbnail; }
        // Resolve composite asynchronously and swap when ready. Fails quietly.
        try {
            getOrBuildComposite(colorSlug, state.activeSide).then(function (dataUrl) {
                if (dataUrl) { preview.src = dataUrl; }
            });
        } catch (e) { /* composite not ready; placeholder stays */ }

        // Size steppers grid.
        var sizes = document.createElement('ul');
        sizes.className = 'pm-designer-color-card__sizes';
        SIZES.forEach(function (size) {
            sizes.appendChild(buildSizeStepperRow(colorSlug, size));
        });

        li.appendChild(head);
        li.appendChild(preview);
        li.appendChild(sizes);
        return li;
    }

    function buildSizeStepperRow(colorSlug, size) {
        var qty = (state.sizeQtyByColor[colorSlug] && state.sizeQtyByColor[colorSlug][size.slug]) || 0;

        var li = document.createElement('li');
        li.className = 'pm-designer-size';
        li.setAttribute('data-pm-size-row', size.slug);

        var label = document.createElement('span');
        label.className = 'pm-designer-size__label';
        label.textContent = size.label;

        var stepper = document.createElement('div');
        stepper.className = 'pm-designer-stepper';

        var minus = document.createElement('button');
        minus.type = 'button';
        minus.className = 'pm-designer-stepper__btn';
        minus.setAttribute('data-pm-step', 'minus');
        minus.setAttribute('data-pm-color', colorSlug);
        minus.setAttribute('data-pm-size', size.slug);
        minus.setAttribute('aria-label', 'Decrease ' + size.label);
        minus.textContent = '−';
        minus.disabled = qty <= 0;

        var input = document.createElement('input');
        input.type = 'number';
        input.className = 'pm-designer-stepper__input';
        input.setAttribute('data-pm-size-input', size.slug);
        input.setAttribute('data-pm-color', colorSlug);
        input.min = '0';
        input.step = '1';
        input.inputMode = 'numeric';
        input.value = String(qty);
        input.setAttribute('aria-label', size.label + ' quantity');

        var plus = document.createElement('button');
        plus.type = 'button';
        plus.className = 'pm-designer-stepper__btn';
        plus.setAttribute('data-pm-step', 'plus');
        plus.setAttribute('data-pm-color', colorSlug);
        plus.setAttribute('data-pm-size', size.slug);
        plus.setAttribute('aria-label', 'Increase ' + size.label);
        plus.textContent = '+';

        stepper.appendChild(minus);
        stepper.appendChild(input);
        stepper.appendChild(plus);

        li.appendChild(label);
        li.appendChild(stepper);
        return li;
    }

    function setSizeQty(colorSlug, sizeSlug, value) {
        var n = parseInt(value, 10);
        if (!isFinite(n) || n < 0) { n = 0; }
        if (!state.sizeQtyByColor[colorSlug]) {
            state.sizeQtyByColor[colorSlug] = {};
        }
        state.sizeQtyByColor[colorSlug][sizeSlug] = n;
        if (colorsListEl) {
            var input = colorsListEl.querySelector(
                '[data-pm-size-input="' + sizeSlug + '"][data-pm-color="' + colorSlug + '"]'
            );
            if (input && String(input.value) !== String(n)) {
                input.value = String(n);
            }
            var minus = colorsListEl.querySelector(
                '[data-pm-step="minus"][data-pm-color="' + colorSlug + '"][data-pm-size="' + sizeSlug + '"]'
            );
            if (minus) {
                minus.disabled = n <= 0;
            }
            var itemsEl = colorsListEl.querySelector('[data-pm-color-items="' + colorSlug + '"]');
            if (itemsEl) {
                var colorTotal = 0;
                SIZES.forEach(function (s) {
                    colorTotal += (state.sizeQtyByColor[colorSlug] || {})[s.slug] || 0;
                });
                itemsEl.innerHTML = '<strong>' + String(colorTotal) + '</strong> items';
            }
        }
        refreshItemsCount();
    }

    function totalItems() {
        var sum = 0;
        state.selectedColors.forEach(function (slug) {
            var qty = state.sizeQtyByColor[slug] || {};
            SIZES.forEach(function (s) { sum += qty[s.slug] || 0; });
        });
        return sum;
    }

    function refreshItemsCount() {
        var total = totalItems();
        if (itemsCountEl) { itemsCountEl.textContent = String(total); }
        if (moqRowEl && moqValueEl) {
            moqValueEl.textContent = String(MIN_ORDER_QTY);
            // Info banner stays visible until the user hits the MOQ.
            moqRowEl.hidden = total >= MIN_ORDER_QTY;
        }
        if (getPriceBtn) {
            getPriceBtn.disabled = total < MIN_ORDER_QTY;
        }
    }

    function removeColor(colorSlug) {
        if (state.selectedColors.length <= 1) { return; }
        var idx = state.selectedColors.indexOf(colorSlug);
        if (idx === -1) { return; }
        state.selectedColors.splice(idx, 1);
        delete state.sizeQtyByColor[colorSlug];
        // Active color falls back to the first remaining color if removed —
        // reskins the canvas via setActiveColor so the user isn't left
        // looking at a color that's no longer in the order.
        if (state.activeColor === colorSlug) {
            setActiveColor(state.selectedColors[0]);
        } else {
            refreshColorsBadges();
            renderColorStrip();
        }
        if (state.view === 'quantity') {
            renderColorCards();
        }
        if (state.colorsPopoverOpen) {
            renderColorsPopover();
        }
        // Remove may drop total below MOQ — recheck GET PRICE state.
        refreshItemsCount();
    }

    function refreshColorsBadges() {
        var n = state.selectedColors.length;
        colorsCountBadges.forEach(function (badge) {
            badge.textContent = String(n);
            badge.hidden = n <= 1;
        });
    }

    function refreshNextStep() {
        var hasDesign = !!(state.fabricCanvas && state.fabricCanvas.getObjects().length);
        // Phase 7 polish (2026-06-03) — tooltips adapt to state so the "add
        // an element first" hint only shows while the button is disabled.
        // Hover-confidence message when enabled.
        var emptyHint = (dict && dict.i18n && dict.i18n.footerEmptyHint) || 'Add at least one design element first';
        if (nextStepBtn) {
            nextStepBtn.disabled = !hasDesign;
            nextStepBtn.title = hasDesign
                ? ((dict && dict.i18n && dict.i18n.nextStepReady)  || 'Continue to size selection')
                : emptyHint;
        }
        // Save button is locked until the customer adds something — saving an
        // empty canvas is a no-op that would just clutter pm_design with
        // empty drafts.
        if (saveBtn) {
            saveBtn.disabled = !hasDesign || state.saveInFlight;
            saveBtn.title = hasDesign
                ? ((dict && dict.i18n && dict.i18n.saveReady) || 'Save your current design')
                : emptyHint;
        }
    }

    /* ============================================================
       Save / Auto-save (Day 5 — §17 2026-05-29)
       ============================================================ */

    /**
     * Mark the design dirty + schedule a debounced auto-save. Called from the
     * same fabric mutation events that invalidate the composite cache, so any
     * change the customer makes ticks the 30s save timer forward.
     *
     * Respects `state.suspendHistory` — programmatic mutations from
     * `hydrateSide` (load saved design, undo / redo) fire `object:added`
     * events too, but those don't represent user intent and shouldn't trigger
     * an auto-save (the design was just loaded; saving it back is wasted work).
     */
    function markDirtyAndScheduleSave() {
        if (state.suspendHistory) { return; }
        state.dirtySinceLastSave = true;
        scheduleAutoSave();
        refreshNextStep();
    }

    function scheduleAutoSave() {
        var cfg = (window.PMDesigner && window.PMDesigner.save) || {};
        if (!cfg.autoSave) { return; }
        var delay = parseInt(cfg.autoSaveMs, 10) || 30000;
        if (!cfg.ajaxUrl || !cfg.action || !cfg.nonce) { return; }
        if (state.autoSaveTimer) { clearTimeout(state.autoSaveTimer); }
        state.autoSaveTimer = setTimeout(function () {
            state.autoSaveTimer = null;
            // Skip if nothing changed since the last save, or if a manual save
            // is already mid-flight (no double-fire), or if there's nothing on
            // the canvas worth saving.
            if (!state.dirtySinceLastSave) { return; }
            if (state.saveInFlight) { return; }
            if (!state.fabricCanvas || state.fabricCanvas.getObjects().length === 0) { return; }
            saveDesign({ trigger: 'auto' });
        }, delay);
    }

    /**
     * POST the current design state to the save endpoint. Reuses the active
     * color's composite from the cache as the preview PNG so we don't trigger
     * a fresh build for every save — the cache invalidates on design changes,
     * which is exactly when we'd want a new preview anyway.
     *
     * State is snapshotted synchronously at the top of the function so async
     * work (composite build, fetch) can't be derailed by intervening mutations
     * — e.g. {@link pickSavedDesign} swapping the canvas to a different design
     * mid-flight. Without the snapshot, the in-flight save would read the
     * updated `state.savedDesignId` after hydrate and write design A's
     * payload into design B's record. (Caught in audit 2026-05-29.)
     */
    function saveDesign(opts) {
        var trigger = (opts && opts.trigger) || 'manual';
        var cfg = (window.PMDesigner && window.PMDesigner.save) || {};
        if (!cfg.ajaxUrl || !cfg.action || !cfg.nonce) { return Promise.resolve(); }
        if (!state.fabricCanvas || state.fabricCanvas.getObjects().length === 0) { return Promise.resolve(); }
        if (state.saveInFlight) { return Promise.resolve(); }

        state.saveInFlight = true;
        if (saveBtn) { saveBtn.disabled = true; }
        renderSaveStatus({ kind: 'saving' });

        // Capture the current side before serializing so the design payload
        // reflects the on-screen state, not what was last switched-away-from.
        captureActiveSide();

        // SYNC SNAPSHOT — everything the eventual POST needs frozen at this
        // moment. Async work below operates on `snap`, not live `state`.
        var snap = {
            designId:    state.savedDesignId,
            activeColor: state.activeColor,
            payloadJson: JSON.stringify(buildDesignPayload()),
            productId:   (window.PMDesigner && window.PMDesigner.productId) || 0
        };

        // Over the server's 2 MB JSON cap → the endpoint would reject with
        // a silent 400/empty-design. Fail here with a readable message
        // instead. Near-unreachable now that uploads auto-downscale, but a
        // design stacking several large images can still get here.
        if (snap.payloadJson.length > MAX_DESIGN_JSON_CHARS) {
            state.saveInFlight = false;
            var i18nCap = (window.PMDesigner && window.PMDesigner.i18n) || {};
            renderSaveStatus({
                kind: 'error',
                message: i18nCap.designTooLarge || 'Design is too large to save — try removing an image.'
            });
            refreshNextStep();
            return Promise.resolve();
        }

        // Reuse cached composite for the active color as the preview PNG.
        // Falls back to a clean canvas-only PNG if the composite isn't ready
        // (e.g. shirt image still loading). Reads snap.activeColor not
        // state.activeColor so a mid-flight color switch doesn't change which
        // composite we attach.
        var previewPromise = getOrBuildComposite(snap.activeColor)
            .then(function (dataUrl) {
                if (dataUrl) { return dataUrl; }
                try {
                    return state.fabricCanvas.toDataURL({ format: 'png', multiplier: 1 });
                } catch (e) { return ''; }
            })
            .catch(function () { return ''; });

        return previewPromise.then(function (previewDataUrl) {
            var body = new FormData();
            body.append('action', cfg.action);
            body.append('_wpnonce', cfg.nonce);
            body.append('product_id', String(snap.productId));
            if (snap.designId) {
                body.append('design_id', String(snap.designId));
            }
            body.append('color', snap.activeColor || '');
            body.append('design_json', snap.payloadJson);
            if (previewDataUrl) {
                body.append('preview_dataurl', previewDataUrl);
            }

            return fetch(cfg.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: body
            });
        }).then(function (response) {
            return response.json().then(function (json) {
                return { ok: response.ok, json: json };
            });
        }).then(function (env) {
            state.saveInFlight = false;
            if (!env.ok || !env.json || env.json.success === false) {
                renderSaveStatus({ kind: 'error' });
                refreshNextStep();
                return;
            }
            var data = env.json.data || {};
            // Only adopt the returned design_id if the customer hasn't since
            // navigated to a different saved design. Without this guard, a
            // CREATE that resolves after the user picked a saved design would
            // overwrite `savedDesignId` with the just-created (now-orphaned)
            // id, breaking subsequent auto-saves.
            if (data.designId && state.savedDesignId === snap.designId) {
                state.savedDesignId = parseInt(data.designId, 10) || state.savedDesignId;
                state.lastSavedAt = (data.savedAt ? data.savedAt * 1000 : Date.now());
                state.dirtySinceLastSave = false;
                renderSaveStatus({ kind: 'saved' });
            }
            refreshNextStep();
        }).catch(function () {
            state.saveInFlight = false;
            renderSaveStatus({ kind: 'error' });
            refreshNextStep();
        });
    }

    /**
     * Update the small "Saved Xs ago" indicator next to the SAVE DESIGN
     * button. Re-rendered on save and on a 10s heartbeat while a saved
     * timestamp exists, so the relative-time copy stays roughly fresh
     * without a per-second tick.
     */
    function renderSaveStatus(opts) {
        // Phase 8 — mobile header subtitle mirrors save state. Fires every
        // time renderSaveStatus runs (initial save, error, 10s heartbeat).
        syncHeaderSubtitle();
        if (!saveStatusEl) { return; }
        var i18n = (window.PMDesigner && window.PMDesigner.i18n) || {};
        if (opts && opts.kind === 'saving') {
            saveStatusEl.textContent = i18n.saving || 'Saving…';
            saveStatusEl.hidden = false;
            saveStatusEl.classList.remove('pm-designer-modal__save-status--error');
            return;
        }
        if (opts && opts.kind === 'error') {
            // Optional specific message (e.g. design-too-large) beats the
            // generic "Save failed" when we know exactly what went wrong.
            saveStatusEl.textContent = (opts.message) || i18n.saveError || 'Save failed';
            saveStatusEl.hidden = false;
            saveStatusEl.classList.add('pm-designer-modal__save-status--error');
            return;
        }
        if (!state.lastSavedAt) {
            saveStatusEl.hidden = true;
            return;
        }
        var elapsed = Math.max(0, Math.floor((Date.now() - state.lastSavedAt) / 1000));
        if (elapsed < 5) {
            saveStatusEl.textContent = i18n.savedNow || 'Saved just now';
        } else {
            saveStatusEl.textContent = (i18n.savedAgo || 'Saved %ds ago').replace('%d', String(elapsed));
        }
        saveStatusEl.classList.remove('pm-designer-modal__save-status--error');
        saveStatusEl.hidden = false;
    }

    /* ============================================================
       Summary view — POST to pm_quote_calculate, render breakdown
       ============================================================ */

    /*
     * Any side with design content is priced as Full Color — the safe upper
     * bound. The customer-facing picker that was here for one iteration has
     * been removed: customers shouldn't be asked to count their own colors,
     * and getting it wrong creates print-shop disputes. Admin can drop the
     * unit price on the order after reviewing the actual design. Day 8's
     * print-area masks may let us auto-detect color count later.
     */
    function sideHasContent(sideId) {
        var slot = state.sides[sideId];
        var hasContent = !!(slot && slot.objects && slot.objects.objects && slot.objects.objects.length > 0);
        if (sideId === state.activeSide && state.fabricCanvas && state.fabricCanvas.getObjects().length > 0) {
            hasContent = true;
        }
        return hasContent;
    }

    function computeSidesFromState() {
        var sides = {};
        SIDES.forEach(function (sideId) {
            var profile = sideHasContent(sideId) ? aggregateSideProfile(sideId) : '0';
            // 'bw' is a UI-only label — pm_pricing_rules.print_colors doesn't
            // have a 'bw' key, so we normalize to '1' (same single-ink tier)
            // before sending. The fabric object keeps 'bw' for the customer's
            // UI choice; only the engine call sees the canonical '1'.
            if (profile === 'bw') { profile = '1'; }
            sides[sideId] = profile || '0';
        });
        return sides;
    }

    /**
     * Walk a side's objects and return the highest-rank color profile.
     * Used by the BUY NOW payload to send per-side color counts to
     * PM_Quote_Engine::unit_price() instead of always hardcoding 'full'.
     *
     * "Max of objects" matches industry print-shop convention — the press
     * is set up once per side, and the most-complex object on that side
     * determines press complexity. Sum-of-objects would over-bill;
     * min-of-objects would under-bill.
     *
     * Per §17 2026-06-02 Phase 5c spec.
     */
    function aggregateSideProfile(sideId) {
        // Both 'bw' and '1' map to the same pricing tier (single ink setup),
        // ranked equally. If a side has bw + 1, we prefer '1' as the canonical
        // value sent to the engine. Phase 5 2026-06-03 (round 2).
        var rank = { 'bw': 1, '1': 1, '2': 2, '3': 3, '4': 4, '5': 5, '6': 6, 'full': 99 };
        var maxRank = 0;
        var maxProfile = null;

        function consider(profile) {
            if (!profile) { profile = '1'; }
            var r = rank[profile] || 0;
            if (r > maxRank) { maxRank = r; maxProfile = profile; }
        }

        if (sideId === state.activeSide && state.fabricCanvas) {
            // Live canvas — effectiveColorProfile does auto-detect on demand.
            state.fabricCanvas.getObjects().forEach(function (obj) {
                consider(effectiveColorProfile(obj));
            });
        } else {
            // Serialized side state. Reads __pmColorProfile from the saved
            // object props (persisted via toJSON propertiesToInclude — see
            // Phase 5 persistence wiring). Falls back per type if missing.
            var slot = state.sides[sideId];
            if (slot && slot.objects && slot.objects.objects) {
                slot.objects.objects.forEach(function (obj) {
                    var profile = obj.__pmColorProfile;
                    if (!profile) {
                        profile = (obj.type === 'image') ? 'full' : '1';
                    }
                    consider(profile);
                });
            }
        }

        return maxProfile;
    }

    function summaryI18n() {
        return (window.PMQuote && window.PMQuote.i18n) || {};
    }

    function currencySymbol() {
        return (window.PMQuote && window.PMQuote.currency) || '$';
    }

    function setSummaryLoading(on) {
        if (summaryLoadingEl) { summaryLoadingEl.hidden = !on; }
        if (summaryBodyEl)    { summaryBodyEl.hidden = on; }
        if (summaryErrorEl)   { summaryErrorEl.hidden = true; }
        if (buyNowBtn)        { buyNowBtn.disabled = true; }
    }

    function setSummaryError(message) {
        if (!summaryErrorEl) { return; }
        if (!message) {
            summaryErrorEl.hidden = true;
            summaryErrorEl.textContent = '';
            return;
        }
        summaryErrorEl.hidden = false;
        summaryErrorEl.textContent = message;
        if (summaryBodyEl)    { summaryBodyEl.hidden = true; }
        if (summaryLoadingEl) { summaryLoadingEl.hidden = true; }
        if (buyNowBtn)        { buyNowBtn.disabled = true; }
    }

    function sideLabelFor(sideId) {
        var labels = {
            front:       'Front',
            back:        'Back',
            leftSleeve:  'Left Sleeve',
            rightSleeve: 'Right Sleeve'
        };
        return labels[sideId] || sideId;
    }

    function sideColorLabel(key) {
        if (key === 'full') { return 'Full Color'; }
        if (!key || key === '0') { return ''; }
        var n = parseInt(key, 10);
        if (isNaN(n)) { return key; }
        return n + (n === 1 ? ' color' : ' colors');
    }

    function sizeLabelFor(slug) {
        for (var i = 0; i < SIZES.length; i++) {
            if (SIZES[i].slug === slug) { return SIZES[i].label; }
        }
        return String(slug).toUpperCase();
    }

    function loadSummary() {
        if (!summaryEl) { return; }
        // Defensive guard: GET PRICE is disabled below MOQ, but if some other
        // path lands us here with too few items (e.g. removing a color via
        // the popover while in summary), bounce back rather than show the
        // server-side MOQ error.
        if (totalItems() < MIN_ORDER_QTY) {
            showView('quantity');
            return;
        }
        var quote = window.PMQuote || {};
        var i18n = summaryI18n();
        if (!quote.ajaxUrl) {
            setSummaryError(i18n.genericError || 'Pricing service is unavailable.');
            return;
        }

        setSummaryLoading(true);

        // Aggregate qty across all selected colors — the pricing engine is
        // color-agnostic and keys tier selection on grand total. We use
        // state.sizeQtyByColor to break the result back down per color at
        // render time.
        var aggregated = {};
        SIZES.forEach(function (s) { aggregated[s.slug] = 0; });
        state.selectedColors.forEach(function (slug) {
            var perColor = state.sizeQtyByColor[slug] || {};
            SIZES.forEach(function (s) {
                aggregated[s.slug] += perColor[s.slug] || 0;
            });
        });

        var body = new URLSearchParams();
        body.append('action', quote.action || 'pm_quote_calculate');
        body.append('_wpnonce', quote.nonce || '');
        SIZES.forEach(function (size) {
            body.append('pm_qty[' + size.slug + ']', String(aggregated[size.slug] || 0));
        });
        var sidesMap = computeSidesFromState();
        Object.keys(sidesMap).forEach(function (sideId) {
            body.append('pm_sides[' + sideId + ']', sidesMap[sideId]);
        });

        fetch(quote.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        })
            .then(function (response) {
                return response.json().then(function (json) {
                    return { ok: response.ok, json: json };
                });
            })
            .then(function (env) {
                if (!env.ok || !env.json || env.json.success === false) {
                    var errData = env.json && env.json.data ? env.json.data : {};
                    setSummaryError(errData.message || (i18n.genericError || 'Something went wrong.'));
                    return;
                }
                renderSummary(env.json.data || {});
            })
            .catch(function () {
                setSummaryError(i18n.genericError || 'Something went wrong.');
            })
            .finally(function () {
                if (summaryLoadingEl) { summaryLoadingEl.hidden = true; }
            });
    }

    function renderSummary(payload) {
        if (!summaryBodyEl) { return; }
        summaryBodyEl.hidden = false;
        if (summaryErrorEl) { summaryErrorEl.hidden = true; }

        var currency = currencySymbol();
        var unitPrice = Number(payload.unitPrice || 0);
        var totalQty  = parseInt(payload.totalQty, 10) || 0;
        var orderTotal = Number(payload.orderTotal || 0);
        var formatted = payload.formatted || {};
        var sides = payload.sides || {};

        // Hero — grand totals.
        if (summaryTotalQtyEl) { summaryTotalQtyEl.textContent = String(totalQty); }
        if (summaryUnitEl)     { summaryUnitEl.textContent = formatted.unitPrice || (currency + unitPrice.toFixed(2)); }
        if (summaryTotalEl)    { summaryTotalEl.textContent = formatted.orderTotal || (currency + orderTotal.toFixed(2)); }

        renderColorBreakdown(unitPrice, currency);
        renderSideCharges(sides, currency);
        renderUpsell(payload.nextTiers || [], totalQty, unitPrice, currency);

        if (buyNowBtn) {
            // Unlock now that we have a valid quote on screen; Day 3 wires the
            // actual cart write.
            buyNowBtn.disabled = totalQty <= 0;
        }
    }

    /**
     * Drop the composite cache. Called on any fabric object mutation so the
     * next composite request rebuilds with the current design state.
     */
    function invalidateCompositeCache() {
        state.compositeCache = {};
    }

    /**
     * Get the composite for a (color, side) — from cache if present,
     * otherwise build, cache, return. Used by both the summary breakdown
     * thumbnails and submitBuyNow's per-line cart-image build. Resolves to
     * '' on any failure (no shirt URL, fabric not ready, image load fail).
     *
     * @param {string} slug     Color slug.
     * @param {string} [sideId] Side; defaults to the active side.
     * @returns {Promise<string>} Data URL or ''.
     */
    function getOrBuildComposite(slug, sideId) {
        var side = sideId || state.activeSide;
        var key = slug + '_' + side;
        if (state.compositeCache[key]) {
            return Promise.resolve(state.compositeCache[key]);
        }
        if (!state.fabricCanvas) { return Promise.resolve(''); }

        var meta = getColorMeta(slug);
        var shirtUrl = (meta && meta.views && meta.views[side]) || '';
        if (!shirtUrl) { return Promise.resolve(''); }

        // Clean selection before capture so no marching-ant outlines leak.
        state.fabricCanvas.discardActiveObject();
        state.fabricCanvas.requestRenderAll();

        return compositeShirtAndDesign(shirtUrl, state.fabricCanvas.lowerCanvasEl)
            .then(function (dataUrl) {
                state.compositeCache[key] = dataUrl;
                return dataUrl;
            })
            .catch(function () { return ''; });
    }

    function renderColorBreakdown(unitPrice, currency) {
        if (!summaryBreakdownEl) { return; }
        summaryBreakdownEl.innerHTML = '';
        state.selectedColors.forEach(function (slug) {
            var meta = getColorMeta(slug) || { label: slug };
            var perColor = state.sizeQtyByColor[slug] || {};
            var colorTotal = 0;
            SIZES.forEach(function (s) { colorTotal += perColor[s.slug] || 0; });
            if (colorTotal === 0) { return; }

            var block = document.createElement('div');
            block.className = 'pm-designer-summary__color';

            // Per-color preview thumbnail — shirt photo loads instantly as a
            // placeholder; gets upgraded to a shirt+design composite as soon
            // as `getOrBuildComposite` resolves (typically 100-300ms each).
            var thumbWrap = document.createElement('div');
            thumbWrap.className = 'pm-designer-summary__color-thumb';
            var thumbImg = document.createElement('img');
            thumbImg.alt = '';
            thumbImg.loading = 'lazy';
            if (meta.thumbnail) { thumbImg.src = meta.thumbnail; }
            thumbWrap.appendChild(thumbImg);
            getOrBuildComposite(slug).then(function (dataUrl) {
                if (dataUrl) { thumbImg.src = dataUrl; }
            });

            var info = document.createElement('div');
            info.className = 'pm-designer-summary__color-info';

            var head = document.createElement('div');
            head.className = 'pm-designer-summary__color-head';
            var name = document.createElement('span');
            name.textContent = meta.label + ' (' + colorTotal + ')';
            var subtotal = document.createElement('span');
            subtotal.className = 'pm-designer-summary__color-subtotal';
            subtotal.textContent = currency + (unitPrice * colorTotal).toFixed(2);
            head.appendChild(name);
            head.appendChild(subtotal);

            var lines = document.createElement('ul');
            lines.className = 'pm-designer-summary__color-lines';
            SIZES.forEach(function (size) {
                var q = perColor[size.slug] || 0;
                if (q <= 0) { return; }
                var line = document.createElement('li');
                line.className = 'pm-designer-summary__color-line';
                var lbl = document.createElement('span');
                lbl.textContent = size.label + ' × ' + q;
                var val = document.createElement('span');
                val.textContent = currency + (unitPrice * q).toFixed(2);
                line.appendChild(lbl);
                line.appendChild(val);
                lines.appendChild(line);
            });

            info.appendChild(head);
            info.appendChild(lines);
            block.appendChild(thumbWrap);
            block.appendChild(info);
            summaryBreakdownEl.appendChild(block);
        });
    }

    /**
     * Read-only per-side surcharge display. The picker was removed for MVP —
     * any side with design content is charged Full Color (safe upper bound)
     * and the admin reviews actual color count before printing.
     */
    function renderSideCharges(sidesFromPayload, currency) {
        var listEl = modal.querySelector('#pm-designer-summary-side-charges');
        if (!listEl) { return; }
        listEl.innerHTML = '';
        var rows = [];
        Object.keys(sidesFromPayload).forEach(function (sideId) {
            var data = sidesFromPayload[sideId];
            var charge = data ? Number(data.charge || 0) : 0;
            if (charge <= 0) { return; }
            rows.push({ side: sideId, key: data.key, charge: charge });
        });
        if (rows.length === 0) {
            listEl.hidden = true;
            return;
        }
        listEl.hidden = false;
        rows.forEach(function (row) {
            var li = document.createElement('li');
            li.className = 'pm-designer-summary__side-charge-row';
            var label = document.createElement('span');
            label.textContent = sideLabelFor(row.side) + ' — ' + sideColorLabel(row.key);
            var value = document.createElement('span');
            value.textContent = '+ ' + currency + row.charge.toFixed(2) + ' / ea';
            li.appendChild(label);
            li.appendChild(value);
            listEl.appendChild(li);
        });
    }

    function renderUpsell(nextTiers, totalQty, unitPrice, currency) {
        if (!summaryUpsellEl || !summaryUpsellListEl) { return; }
        var capped = Array.isArray(nextTiers) ? nextTiers.slice(0, 3) : [];
        if (capped.length === 0) {
            summaryUpsellEl.hidden = true;
            summaryUpsellListEl.innerHTML = '';
            return;
        }
        summaryUpsellEl.hidden = false;
        summaryUpsellListEl.innerHTML = '';
        capped.forEach(function (tier) {
            var nextQty = parseInt(tier.min_qty, 10) || 0;
            var nextUnit = Number(tier.unit_price || 0);
            var addMore = Math.max(0, nextQty - totalQty);
            var savings = Math.max(0, (unitPrice - nextUnit) * nextQty);
            var label = tier.unitPriceLabel || (currency + nextUnit.toFixed(2));
            var li = document.createElement('li');
            if (addMore > 0 && savings > 0) {
                li.textContent = 'Add ' + addMore + ' more (total ' + nextQty + ') to drop to ' +
                    label + ' each — save ' + currency + savings.toFixed(2) + '.';
            } else {
                li.textContent = 'Order ' + nextQty + ' pieces and pay ~ ' + label + ' each.';
            }
            summaryUpsellListEl.appendChild(li);
        });
    }

    /* ============================================================
       BUY NOW — POST design + per-color sizes to the cart writer
       ============================================================ */

    /**
     * Serialize the current canvas state as the design payload that will be
     * stored on each cart line. The active side's live canvas is captured
     * first so its in-flight edits aren't lost.
     */
    function buildDesignPayload() {
        if (state.canvasReady) {
            captureActiveSide();
        }
        var payload = {
            schemaVersion: 1,
            product: { id: (window.PMDesigner && window.PMDesigner.productId) || 0 },
            activeColor: state.activeColor,
            activeSide: state.activeSide,
            canvas: { width: canvasW, height: canvasH },
            sides: {}
        };
        SIDES.forEach(function (sideId) {
            var slot = state.sides[sideId];
            payload.sides[sideId] = (slot && slot.objects) ? slot.objects : null;
        });
        return payload;
    }

    function cartColorSlugs() {
        var out = [];
        state.selectedColors.forEach(function (slug) {
            var qty = state.sizeQtyByColor[slug] || {};
            var total = 0;
            Object.keys(qty).forEach(function (sizeSlug) {
                total += parseInt(qty[sizeSlug], 10) || 0;
            });
            if (total > 0) {
                out.push(slug);
            }
        });
        return out;
    }

    function submitBuyNow() {
        if (!buyNowBtn || buyNowBtn.disabled) { return; }
        var designerDict = window.PMDesigner || {};
        var cfg = designerDict.buyNow || {};
        var i18n = designerDict.i18n || {};
        if (!cfg.ajaxUrl || !cfg.action || !cfg.nonce) {
            setSummaryError(i18n.cartError || 'Cart service is unavailable.');
            return;
        }

        // FormData (multipart) avoids the 3× urlencoded bloat that base64
        // composites would otherwise produce. PHP $_POST handles multipart and
        // urlencoded identically, so the server side doesn't care.
        var body = new FormData();
        body.append('action', cfg.action);
        body.append('_wpnonce', cfg.nonce);
        body.append('product_id', String(designerDict.productId || 0));

        // Day 7: if this design has been saved (Day 5), pass the design_id so
        // the cart line can stamp `_pm_design_id` — needed for the cart
        // Edit-design deep-link to hydrate the right design back into the
        // canvas, and for the admin order screen to link to the source.
        if (state.savedDesignId) {
            body.append('design_id', String(state.savedDesignId));
        }

        var requiredPreviewColors = cartColorSlugs();
        state.selectedColors.forEach(function (slug) {
            var qty = state.sizeQtyByColor[slug] || {};
            Object.keys(qty).forEach(function (sizeSlug) {
                var n = parseInt(qty[sizeSlug], 10) || 0;
                if (n <= 0) { return; }
                body.append('size_qty_by_color[' + slug + '][' + sizeSlug + ']', String(n));
            });
        });

        var sidesMap = computeSidesFromState();
        Object.keys(sidesMap).forEach(function (sideId) {
            body.append('print_sides[' + sideId + ']', sidesMap[sideId]);
        });

        // Over the server's 2 MB JSON cap → sanitize_design_json would
        // silently drop the payload: the cart line would land WITHOUT its
        // design JSON, the auto-save inside handle_buy_now would fail, and
        // the order would have no print files — an unfulfillable order that
        // looks fine in the cart. Block the buy with a clear message
        // instead. Near-unreachable now that uploads auto-downscale.
        var designJsonStr = JSON.stringify(buildDesignPayload());
        if (designJsonStr.length > MAX_DESIGN_JSON_CHARS) {
            setSummaryError(i18n.designTooLarge || 'Your design is too large — try removing an image or using a smaller photo.');
            return;
        }
        body.append('design_json', designJsonStr);

        var originalLabel = buyNowBtn.textContent;
        buyNowBtn.disabled = true;
        buyNowBtn.classList.add('is-loading');
        buyNowBtn.textContent = i18n.buildingPreviews || 'Preparing previews…';
        if (summaryErrorEl) { summaryErrorEl.hidden = true; }

        // Build per-color composites (shirt + design baked together) AND
        // per-side high-res print files in parallel. Composites go on cart
        // lines for cart/checkout display; print files attach to the
        // pm_design post for the print shop to download at fulfillment.
        // Print files take longer (multiplier=4 → 2400×3000 PNG per side),
        // so we kick both off concurrently and wait for both before POSTing.
        Promise.all([ buildPerColorComposites(requiredPreviewColors), buildPrintFiles() ])
            .then(function (results) {
                var composites = results[0];
                var printFiles = results[1];

                Object.keys(composites).forEach(function (slug) {
                    if ('__primary__' === slug) { return; }
                    body.append('composites[' + slug + ']', composites[slug]);
                });
                if (composites.__primary__) {
                    body.append('design_preview_dataurl', composites.__primary__);
                    body.append('design_preview_side', state.activeSide);
                }
                Object.keys(printFiles).forEach(function (sideId) {
                    body.append('print_files[' + sideId + ']', printFiles[sideId]);
                });

                buyNowBtn.textContent = i18n.addingToCart || 'Adding to cart…';
                return fetch(cfg.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: body
                });
            })
            .then(function (response) {
                return response.json().then(function (json) {
                    return { ok: response.ok, json: json };
                });
            })
            .then(function (env) {
                if (!env.ok || !env.json || env.json.success === false) {
                    var errData = (env.json && env.json.data) ? env.json.data : {};
                    setSummaryError(errData.message || (i18n.cartError || 'Could not add to cart.'));
                    buyNowBtn.disabled = false;
                    buyNowBtn.classList.remove('is-loading');
                    buyNowBtn.textContent = originalLabel;
                    return;
                }
                var data = env.json.data || {};
                // Success path: navigate to the cart. Don't reset the button —
                // the page is about to unload.
                if (data.cartUrl) {
                    state.allowIntentionalNavigation = true;
                    state.dirtySinceLastSave = false;
                    window.location.href = data.cartUrl;
                } else {
                    buyNowBtn.disabled = false;
                    buyNowBtn.classList.remove('is-loading');
                    buyNowBtn.textContent = originalLabel;
                }
            })
            .catch(function (err) {
                setSummaryError((err && err.pmUserMessage) || i18n.cartError || 'Network error. Please try again.');
                buyNowBtn.disabled = false;
                buyNowBtn.classList.remove('is-loading');
                buyNowBtn.textContent = originalLabel;
            });
    }

    /**
     * Composite the shirt photo and customer design into a single PNG per
     * selected color (per §17 2026-05-26 Step 2). Each cart line then has its
     * own baked image, which both the shortcode cart and (once Step 3 lands)
     * the block cart can render with no overlay tricks.
     *
     * Returns a map `{ colorSlug: dataUrl, __primary__: dataUrl }` where
     * `__primary__` is the active-color composite — used as the single
     * `design_preview_dataurl` fallback for color lines whose composite
     * couldn't be built (e.g. shirt image not yet pulled into the Media
     * Library by the Step 1 sync, so cross-origin and canvas-tainting).
     *
     * @returns {Promise<Object>}
     */
    function buildPerColorComposites(requiredSlugs) {
        var composites = {};
        if (!state.fabricCanvas) { return Promise.resolve(composites); }

        var picks = (requiredSlugs && requiredSlugs.length ? requiredSlugs : state.selectedColors).slice();
        var activeColor = state.activeColor;
        var primaryColor = picks.indexOf(activeColor) !== -1 ? activeColor : picks[0];

        // QA 2026-05-30 — was sequential `reduce` (slug-by-slug ~600 ms per
        // color = 3-4 s on a 5-color order). Switched to Promise.all parallel
        // build — fabric Image() loads run concurrently, composites take the
        // wall-time of the slowest single color (~600 ms total). Caches still
        // populated, so the summary-view → BUY NOW path stays free.
        return Promise.all( picks.map( function (slug) {
            return getOrBuildComposite(slug).then(function (dataUrl) {
                if (dataUrl) {
                    composites[slug] = dataUrl;
                    if (slug === primaryColor) {
                        composites.__primary__ = dataUrl;
                    }
                }
            });
        } ) ).then(function () {
            var missing = picks.filter(function (slug) {
                return !composites[slug];
            });
            if (missing.length) {
                var names = missing.map(function (slug) {
                    var meta = getColorMeta(slug);
                    return (meta && meta.label) || slug;
                });
                var err = new Error('missing color previews');
                var i18n = (window.PMDesigner && window.PMDesigner.i18n) || {};
                err.pmUserMessage = (i18n.previewBuildError || 'Could not prepare previews for: %s. Please wait for the shirt images to finish loading and try again.')
                    .replace('%s', names.join(', '));
                throw err;
            }
            // Always send at least a primary preview so the server has a
            // fallback for color lines whose composite failed (or never tried).
            if (!composites.__primary__) {
                try {
                    composites.__primary__ = state.fabricCanvas.toDataURL({
                        format: 'png',
                        multiplier: 1
                    });
                } catch (e) { /* tainted canvas, give up silently */ }
            }
            return composites;
        });
    }

    /**
     * Day 9 — render every side that has design content into a high-res PNG
     * for the print shop. Multiplier=4 from the 600×750 fabric coords →
     * 2400×3000 PNG (~240 DPI for a 10×12.5″ print area; sufficient for
     * tee screen printing and DTG).
     *
     * Print files contain ONLY the customer's design layer (transparent
     * background) because the print shop owns the blank shirt. Per-side,
     * not per-color — same files used for every color in the order.
     *
     * Rendered on an offscreen `fabric.StaticCanvas` so we don't disturb
     * the live designer canvas (the modal's still visible during BUY NOW).
     * Empty sides are skipped — no point uploading a blank PNG. Active
     * side is captured to `state.sides` first so the in-flight unsaved
     * design state is reflected, not the last-switched state.
     *
     * @returns {Promise<Object<string,string>>} map { sideId: pngDataUrl }
     */
    /**
     * Per-side budget for a print-file dataURL (~2.6 MB binary). Two photo
     * sides + the design JSON + composites must all fit inside one POST
     * under PHP's default 8 MB `post_max_size`. See the byte-guard comment
     * inside renderSideToPrintFile.
     */
    var PRINT_FILE_MAX_DATAURL_CHARS = 3.5 * 1024 * 1024;

    function buildPrintFiles() {
        var files = {};
        if (!state.fabricCanvas || !window.fabric) { return Promise.resolve(files); }

        // Capture in-flight active-side state so the print file reflects
        // what's currently on screen, not the last side switched away from.
        captureActiveSide();

        var canvasW = state.fabricCanvas.getWidth();
        var canvasH = state.fabricCanvas.getHeight();

        // Sequential, not parallel — fabric.StaticCanvas + loadFromJSON
        // pulls assets (images) so doing N at once can spike memory. Most
        // designs touch 1-2 sides anyway, so the sequence is short.
        return SIDES.reduce(function (chain, sideId) {
            return chain.then(function () {
                var slot = state.sides[sideId];
                if (!slot || !slot.objects) { return; }
                // Skip empty sides — fabric serialization can include the
                // sides wrapper even when no objects are present.
                var objs = (slot.objects && slot.objects.objects) || [];
                if (objs.length === 0) { return; }
                return renderSideToPrintFile(slot.objects, canvasW, canvasH).then(function (dataUrl) {
                    if (dataUrl) { files[sideId] = dataUrl; }
                });
            });
        }, Promise.resolve()).then(function () { return files; });
    }

    /**
     * Render one side's fabric JSON onto an offscreen StaticCanvas + export
     * as PNG at the print-shop multiplier. Resolves to '' on any failure so
     * the caller can keep going without aborting the whole BUY NOW.
     *
     * @param {Object} sideJson  Fabric JSON for the side.
     * @param {number} canvasW   Logical canvas width (600).
     * @param {number} canvasH   Logical canvas height (750).
     * @returns {Promise<string>}
     */
    function renderSideToPrintFile(sideJson, canvasW, canvasH) {
        return new Promise(function (resolve) {
            var tempEl = document.createElement('canvas');
            tempEl.width = canvasW;
            tempEl.height = canvasH;
            var tempFabric;
            try {
                tempFabric = new window.fabric.StaticCanvas(tempEl, {
                    width: canvasW,
                    height: canvasH,
                    backgroundColor: null,
                    enableRetinaScaling: false
                });
            } catch (e) {
                resolve('');
                return;
            }
            tempFabric.loadFromJSON(sideJson, function () {
                tempFabric.renderAll();
                // Multiplier=4 → 2400×3000 from 600×750 source (~240 DPI on
                // a 10×12.5″ print area). On iPhone Safari with <256 MB RAM
                // the canvas-area limit is 5 MP, so 7.2 MP can silently
                // return "data:," instead of a real PNG. Retry at
                // multiplier=3 → 1800×2250 = 4 MP (under every iOS limit) if
                // the first try comes back empty. Print shop accepts ~180
                // DPI for tee print just fine; loss of one quality notch on
                // older iPhones is worth always-shipping a usable file.
                //
                // Byte guard (2026-06-10): a print PNG that embeds a photo
                // can hit 8-15 MB at multiplier=4. All print files + design
                // JSON + composites travel in ONE multipart POST, and PHP
                // silently discards the entire body past `post_max_size`
                // (default 8 MB) — the BUY NOW then dies on the nonce check
                // with a misleading "Security check failed". Prefer the
                // highest multiplier whose payload stays under the per-side
                // budget; ship the smallest attempt rather than nothing if
                // even multiplier=2 exceeds it. Text/clipart sides never
                // come close to the budget, so this only bites photo sides.
                var url = '';
                var multipliers = [4, 3, 2];
                for (var mi = 0; mi < multipliers.length; mi++) {
                    var attempt = tryExport(multipliers[mi]);
                    if (!attempt) { continue; }
                    url = attempt;
                    if (attempt.length <= PRINT_FILE_MAX_DATAURL_CHARS) { break; }
                }
                try { tempFabric.dispose(); } catch (e) { /* ignore */ }
                resolve(url);
            });

            function tryExport(multiplier) {
                try {
                    var out = tempFabric.toDataURL({
                        format: 'png',
                        multiplier: multiplier
                    });
                    // Fabric / browsers return "data:," on canvas overflow
                    // instead of throwing — sniff that explicitly.
                    if (!out || out === 'data:,' || out.length < 100) { return ''; }
                    return out;
                } catch (e) { return ''; }
            }
        });
    }

    /**
     * Output dimensions for the per-color composite. The fabric internal coord
     * space is 600×750 but we don't need that much for the cart thumbnail
     * (160×200 display, ~2× for retina = 320×400). 480×600 leaves headroom
     * for a clearer modal preview while keeping payload + server-side
     * `wp_generate_attachment_metadata` work small — the BUY NOW round-trip
     * went from ~20s to ~5s after this drop combined with JPEG output.
     */
    var COMPOSITE_OUT_W = 480;
    var COMPOSITE_OUT_H = 600;

    /**
     * Draw a shirt photo and the fabric design layer onto a fresh offscreen
     * canvas, return JPEG data URL. Composite is opaque (soft surface backdrop
     * fills behind the shirt) so JPEG@0.85 is visually indistinguishable from
     * PNG and roughly 8-10× smaller — meaningful win on a multi-color order
     * where every saved color is a separate upload + media-library write.
     *
     * Shirt is fit `contain`-style on the output dims; design overlays
     * unchanged on top, scaled from its fabric coords (600×750) down to the
     * output dims via explicit dest sizing.
     *
     * @param {string} shirtUrl  Same-origin URL of the shirt photo.
     * @param {HTMLCanvasElement} fabricEl  The fabric canvas's lower DOM element.
     * @param {number} [w]   Override output width.
     * @param {number} [h]   Override output height.
     * @returns {Promise<string>}
     */
    function compositeShirtAndDesign(shirtUrl, fabricEl, w, h) {
        var width  = w || COMPOSITE_OUT_W;
        var height = h || COMPOSITE_OUT_H;
        return preloadImage(shirtUrl).then(function (img) {
                var c = document.createElement('canvas');
                c.width = width;
                c.height = height;
                var ctx = c.getContext('2d');

                // Soft surface backdrop — matches the design view so any
                // letterboxing from contain-fit reads as intentional.
                ctx.fillStyle = '#f7f7f8';
                ctx.fillRect(0, 0, width, height);

                var iw = img.naturalWidth || img.width;
                var ih = img.naturalHeight || img.height;
                if (iw > 0 && ih > 0) {
                    var scale = Math.min(width / iw, height / ih);
                    var sw = iw * scale;
                    var sh = ih * scale;
                    var sx = (width - sw) / 2;
                    var sy = (height - sh) / 2;
                    ctx.drawImage(img, sx, sy, sw, sh);
                }

                // Design layer on top. EXPLICIT destination width/height is
                // required because fabric's lowerCanvasEl buffer may be
                // devicePixelRatio-scaled (e.g. 1200×1500 on retina), so a
                // 4-arg drawImage(fabricEl, 0, 0) would paint the design at
                // 2× size and clip everything outside the top-left quadrant.
                // Forcing dest = (width, height) also scales fabric's 600×750
                // canonical coords down to our output dimensions.
                ctx.drawImage(fabricEl, 0, 0, width, height);

                try {
                    // JPEG quality 0.85 — visually identical to PNG for an
                    // opaque composite at this resolution, ~8-10× smaller file.
                    return c.toDataURL('image/jpeg', 0.85);
                } catch (e) {
                    throw e;
                }
        });
    }

    /* ============================================================
       Add Art popover — bundled clip-art library (Day 6)
       ============================================================ */

    var artPopoverEl = modal.querySelector('#pm-designer-art-popover');
    var artGridEl    = modal.querySelector('#pm-designer-art-grid');

    function renderArtGrid() {
        if (!artGridEl) { return; }
        if (artGridEl.dataset.rendered === '1') { return; } // catalog is static — render once
        var catalog = (window.PMDesigner && window.PMDesigner.artCatalog) || [];
        artGridEl.innerHTML = '';
        catalog.forEach(function (item) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pm-designer-art-popover__item';
            btn.setAttribute('data-pm-action', 'pick-art');
            btn.setAttribute('data-pm-art-id', item.id);
            btn.setAttribute('aria-label', item.name);
            btn.title = item.name;
            var img = document.createElement('img');
            img.src = item.thumb;
            img.alt = '';
            btn.appendChild(img);
            artGridEl.appendChild(btn);
        });
        artGridEl.dataset.rendered = '1';
    }

    function openArtPopover() {
        if (!artPopoverEl) { return; }
        renderArtGrid();
        artPopoverEl.hidden = false;
        state.artPopoverOpen = true;
        showMobileScrim(); // no-op on desktop
        window.requestAnimationFrame(function () {
            var first = artPopoverEl.querySelector('.pm-designer-art-popover__item');
            if (first) { first.focus(); }
        });
    }

    function closeArtPopover() {
        if (!artPopoverEl) { return; }
        artPopoverEl.hidden = true;
        state.artPopoverOpen = false;
        maybeHideMobileScrim();
    }

    /**
     * Add a clip-art item to the canvas. Looks the SVG string up in the
     * catalog by id, asks fabric to parse it, groups the resulting objects
     * (otherwise removing the item later only removes one path), centers on
     * the canvas, and adds. Fabric's group selection keeps it editable as
     * one unit while preserving the original path styling.
     */
    function addArtById(id) {
        if (!id || !state.fabricCanvas || !window.fabric) { return; }
        var catalog = (window.PMDesigner && window.PMDesigner.artCatalog) || [];
        var match = null;
        for (var i = 0; i < catalog.length; i++) {
            if (catalog[i].id === id) { match = catalog[i]; break; }
        }
        if (!match) { return; }

        window.fabric.loadSVGFromString(match.svg, function (objects, options) {
            if (!objects || !objects.length) { return; }
            var group = window.fabric.util.groupSVGElements(objects, options);
            group.set({ selectable: true });
            // Phase 6 — tag so resolveInspectorState routes to edit-art and
            // swapArtColor refuses to recolor random selection-groups.
            group.__pmIsArt = true;
            // Phase 6 multi-color (2026-06-03) — pre-compute the distinct
            // colors so Edit Art can render one swap row per color, and
            // derive __pmColorProfile from the actual count instead of
            // hardcoding '1' (cart now bills accurate color counts).
            var distinct = collectDistinctArtColors(group);
            group.__pmDistinctColors = distinct;
            group.__pmColorMap       = {};
            group.__pmColorProfile   = colorCountToProfile(distinct.length);
            // Phase 4 polish 2026-06-03: place inside print area, centered,
            // bounded to 80% of the area. Replaces the old canvas-center +
            // 30%-of-shorter-side logic — print-area-relative is what
            // customers expect for placement.
            placeNewObjectInPrintArea(group);
            state.fabricCanvas.add(group);
            state.fabricCanvas.setActiveObject(group);
            state.fabricCanvas.requestRenderAll();
        });

        closeArtPopover();
    }

    /* ============================================================
       My Saved Art popover (Day 6) — list + load the caller's saved designs
       ============================================================ */

    var savedPopoverEl = modal.querySelector('#pm-designer-saved-popover');
    var savedBodyEl    = modal.querySelector('#pm-designer-saved-body');
    // In-memory cache of the most recent list response — keyed by product id
    // so re-opening the popover without changing products doesn't refetch.
    var savedCache = { productId: null, items: null };

    /* QA4 (2026-06-04) — wire swipe-down-to-close on each mobile sheet.
       Listeners are no-op on desktop (isMobile() gate inside the helper).
       Each sheet's drag target is the visible grab affordance (the inspector
       panel has a real .__grabber span; popovers use their header area).
       For the colors popover, the panel — not the wrapper — is the actual
       sheet element, so we target the panel. */
    attachSwipeDownToClose(
        inspectorEl,
        inspectorEl && inspectorEl.querySelector('.pm-designer-panel__grabber'),
        closeMobileSheet
    );
    attachSwipeDownToClose(
        artPopoverEl,
        artPopoverEl && artPopoverEl.querySelector('.pm-designer-art-popover__header'),
        closeArtPopover
    );
    attachSwipeDownToClose(
        savedPopoverEl,
        savedPopoverEl && savedPopoverEl.querySelector('.pm-designer-art-popover__header'),
        closeSavedPopover
    );
    var colorsPopoverPanelEl = popoverEl && popoverEl.querySelector('.pm-designer-colors-popover__panel');
    attachSwipeDownToClose(
        colorsPopoverPanelEl,
        popoverEl && popoverEl.querySelector('.pm-designer-colors-popover__header'),
        closeColorsPopover
    );

    function openSavedPopover() {
        if (!savedPopoverEl) { return; }
        savedPopoverEl.hidden = false;
        state.savedPopoverOpen = true;
        showMobileScrim();
        renderSavedList();
        fetchSavedList();
    }

    function closeSavedPopover() {
        if (!savedPopoverEl) { return; }
        savedPopoverEl.hidden = true;
        state.savedPopoverOpen = false;
        maybeHideMobileScrim();
    }

    function fetchSavedList() {
        var cfg = (window.PMDesigner && window.PMDesigner.save) || {};
        if (!cfg.ajaxUrl || !cfg.listAction || !cfg.listNonce) { return; }
        var productId = (window.PMDesigner && window.PMDesigner.productId) || 0;

        // Cache hit — reuse, but still poll once for fresh data in background.
        if (savedCache.productId === productId && savedCache.items) {
            renderSavedList();
        } else {
            renderSavedList({ loading: true });
        }

        var body = new FormData();
        body.append('action', cfg.listAction);
        body.append('_wpnonce', cfg.listNonce);
        body.append('product_id', String(productId));

        fetch(cfg.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: body
        }).then(function (response) {
            return response.json().then(function (json) {
                return { ok: response.ok, json: json };
            });
        }).then(function (env) {
            if (!env.ok || !env.json || env.json.success === false) {
                renderSavedList({ error: true });
                return;
            }
            var items = (env.json.data && env.json.data.items) || [];
            savedCache.productId = productId;
            savedCache.items = items;
            renderSavedList();
        }).catch(function () {
            renderSavedList({ error: true });
        });
    }

    function renderSavedList(opts) {
        if (!savedBodyEl) { return; }
        savedBodyEl.innerHTML = '';

        if (opts && opts.loading) {
            var loading = document.createElement('div');
            loading.className = 'pm-designer-saved-popover__empty';
            loading.textContent = 'Loading…';
            savedBodyEl.appendChild(loading);
            return;
        }
        if (opts && opts.error) {
            var err = document.createElement('div');
            err.className = 'pm-designer-saved-popover__empty pm-designer-saved-popover__empty--error';
            err.textContent = 'Could not load saved designs.';
            savedBodyEl.appendChild(err);
            return;
        }
        var items = savedCache.items || [];
        if (items.length === 0) {
            var empty = document.createElement('div');
            empty.className = 'pm-designer-saved-popover__empty';
            empty.textContent = 'No saved designs yet. Save one and it will appear here.';
            savedBodyEl.appendChild(empty);
            return;
        }
        items.forEach(function (item) {
            var card = document.createElement('button');
            card.type = 'button';
            card.className = 'pm-designer-saved-popover__item';
            card.setAttribute('data-pm-action', 'pick-saved');
            card.setAttribute('data-pm-design-id', String(item.designId));
            // Mark currently-loaded design so user sees what they're already editing.
            if (state.savedDesignId && item.designId === state.savedDesignId) {
                card.classList.add('pm-designer-saved-popover__item--active');
            }

            var thumb = document.createElement('div');
            thumb.className = 'pm-designer-saved-popover__thumb';
            if (item.previewUrl) {
                var img = document.createElement('img');
                img.src = item.previewUrl;
                img.alt = '';
                thumb.appendChild(img);
            }

            var meta = document.createElement('div');
            meta.className = 'pm-designer-saved-popover__meta';
            var name = document.createElement('span');
            name.className = 'pm-designer-saved-popover__name';
            name.textContent = item.title || ('Design #' + item.designId);
            var when = document.createElement('span');
            when.className = 'pm-designer-saved-popover__when';
            when.textContent = formatSavedAt(item.savedAt);

            meta.appendChild(name);
            meta.appendChild(when);
            card.appendChild(thumb);
            card.appendChild(meta);
            savedBodyEl.appendChild(card);
        });
    }

    function pickSavedDesign(designId) {
        var id = parseInt(designId, 10);
        if (!id || !savedCache.items) { return; }
        var match = null;
        for (var i = 0; i < savedCache.items.length; i++) {
            if (savedCache.items[i].designId === id) { match = savedCache.items[i]; break; }
        }
        if (!match) { return; }

        // If the customer has unsaved edits, flush them first so we don't
        // lose work just because they switched to a different saved design.
        if (state.dirtySinceLastSave && state.fabricCanvas
            && state.fabricCanvas.getObjects().length > 0
            && !state.saveInFlight) {
            saveDesign({ trigger: 'pick-saved-switch' });
        }

        hydrateDesign(match);
        closeSavedPopover();
    }

    /**
     * Format a unix epoch (seconds) into a short relative-time label for
     * the saved-art cards. < 1m → "just now", < 1h → "Nm ago", < 24h → "Nh ago",
     * else short date. Doesn't bother with localization for MVP.
     */
    function formatSavedAt(epochSec) {
        if (!epochSec) { return ''; }
        var diff = Math.max(0, Math.floor(Date.now() / 1000) - epochSec);
        if (diff < 60) { return 'just now'; }
        if (diff < 3600) { return Math.floor(diff / 60) + 'm ago'; }
        if (diff < 86400) { return Math.floor(diff / 3600) + 'h ago'; }
        var d = new Date(epochSec * 1000);
        return d.toLocaleDateString();
    }

    /* ============================================================
       Colors popover — multi-select for this order
       ============================================================ */

    function openColorsPopover() {
        if (!popoverEl) { return; }
        renderColorsPopover();
        popoverEl.hidden = false;
        state.colorsPopoverOpen = true;
        // QA round 4 (2026-06-04) — transparent scrim so the customer sees
        // the live color-preview on the canvas as they tap swatches (the
        // popover already calls setActiveColor on each pick via toggleColor).
        showMobileScrim({ transparent: true });
        // Defer focus to give layout time to settle.
        window.requestAnimationFrame(function () {
            var firstSelected = popoverEl.querySelector('.pm-designer-colors-popover__swatch--selected');
            if (firstSelected) {
                firstSelected.focus();
            } else {
                var firstSwatch = popoverEl.querySelector('.pm-designer-colors-popover__swatch');
                if (firstSwatch) { firstSwatch.focus(); }
            }
        });
    }

    function closeColorsPopover() {
        if (!popoverEl) { return; }
        popoverEl.hidden = true;
        state.colorsPopoverOpen = false;
        maybeHideMobileScrim();
    }

    function renderColorsPopover() {
        if (!popoverGridEl) { return; }
        var variants = (window.PMVariants && Array.isArray(window.PMVariants.variants))
            ? window.PMVariants.variants
            : [];
        popoverGridEl.innerHTML = '';
        variants.forEach(function (v) {
            var slug = v.id || v.slug;
            if (!slug) { return; }
            var isSelected = state.selectedColors.indexOf(slug) !== -1;
            var isLight = isLightHex(v.hex || '#000');

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pm-designer-colors-popover__swatch'
                + (isSelected ? ' pm-designer-colors-popover__swatch--selected' : '')
                + (isLight ? ' pm-designer-colors-popover__swatch--light' : '');
            btn.setAttribute('data-pm-action', 'toggle-color');
            btn.setAttribute('data-pm-color', slug);
            btn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
            btn.setAttribute('aria-label', (v.label || slug) + (isSelected ? ' (selected)' : ''));
            btn.title = v.label || slug;

            var fill = document.createElement('span');
            fill.className = 'pm-designer-colors-popover__swatch-fill';
            fill.style.background = v.hex || '#cccccc';
            btn.appendChild(fill);

            var check = document.createElement('span');
            check.className = 'pm-designer-colors-popover__swatch-check';
            check.setAttribute('aria-hidden', 'true');
            check.innerHTML = '<svg width="14" height="14" viewBox="0 0 12 12" fill="none">'
                + '<path d="M2.5 6L5 8.5L9.5 3.5" stroke="currentColor" stroke-width="1.5" '
                + 'stroke-linecap="round" stroke-linejoin="round"/></svg>';
            btn.appendChild(check);

            popoverGridEl.appendChild(btn);
        });

        if (popoverCountEl) { popoverCountEl.textContent = String(state.selectedColors.length); }
        if (popoverTotalEl) { popoverTotalEl.textContent = String(variants.length); }
    }

    function isLightHex(hex) {
        var h = String(hex || '').replace('#', '');
        if (h.length === 3) {
            h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
        }
        if (h.length !== 6) { return false; }
        var r = parseInt(h.substring(0, 2), 16);
        var g = parseInt(h.substring(2, 4), 16);
        var b = parseInt(h.substring(4, 6), 16);
        if (isNaN(r) || isNaN(g) || isNaN(b)) { return false; }
        return (0.299 * r + 0.587 * g + 0.114 * b) / 255 > 0.85;
    }

    function toggleColor(slug) {
        if (!slug) { return; }
        var idx = state.selectedColors.indexOf(slug);
        if (idx === -1) {
            // Adding — also reskin the canvas so the user sees the design on
            // the new color immediately. They can keep adding more colors
            // without leaving the popover.
            ensureColorState(slug);
            setActiveColor(slug);
        } else {
            // Removing. Refuse if it's the last color (order needs ≥ 1).
            if (state.selectedColors.length <= 1) { return; }
            state.selectedColors.splice(idx, 1);
            delete state.sizeQtyByColor[slug];
            if (state.activeColor === slug) {
                setActiveColor(state.selectedColors[0]);
            }
        }
        refreshColorsBadges();
        renderColorStrip();
        renderColorsPopover();
        if (state.view === 'quantity') {
            renderColorCards();
        }
        // Toggle can change total qty (when removing a color) — recheck the
        // MOQ-gated GET PRICE state so it doesn't stale-enable.
        refreshItemsCount();
        // If user is mid-summary, the displayed numbers are now stale —
        // either re-fetch a fresh quote or bounce back to Quantity if total
        // dropped below MOQ (loadSummary handles that case itself).
        if (state.view === 'summary') {
            loadSummary();
        }
    }

    /* ============================================================
       Bindings
       ============================================================ */

    triggers.forEach(function (trigger) {
        trigger.addEventListener('click', function (event) {
            event.preventDefault();
            open(event.currentTarget);
        });
        // Lazy-fabric prefetch (§17 2026-05-29) — start the fabric.js fetch
        // on hover / keyboard focus so by the time the customer clicks the
        // button, fabric is already in the browser cache. `pointerenter`
        // covers mouse + pen + touch (touch fires on first tap before the
        // click handler, but we want to be safe with prefetch).
        trigger.addEventListener('pointerenter', prefetchFabric, { once: true });
        trigger.addEventListener('focus',        prefetchFabric, { once: true });
    });

    closers.forEach(function (closer) {
        closer.addEventListener('click', function (event) {
            event.preventDefault();
            close();
        });
    });

    sideTabs.forEach(function (tab) {
        tab.addEventListener('click', function (event) {
            event.preventDefault();
            switchSide(tab.getAttribute('data-pm-side'));
        });
    });

    toolButtons.forEach(function (btn) {
        btn.addEventListener('click', function (event) {
            event.preventDefault();
            switch (btn.getAttribute('data-pm-tool')) {
                case 'side':       cycleSide(); break;
                case 'select-all': selectAll(); break;
                case 'clear':      clearSide(); break;
                case 'undo':       undo(); break;
                case 'redo':       redo(); break;
                case 'zoom':       toggleZoom(); break;
            }
        });
    });

    // All data-pm-action clicks delegate from the modal root. This way buttons
    // created dynamically by renderColorCards / renderColorsPopover (which
    // aren't in the original NodeList) wire up automatically.
    modal.addEventListener('click', function (event) {
        var actionEl = event.target.closest('[data-pm-action]');
        if (!actionEl || !modal.contains(actionEl)) { return; }
        var action = actionEl.getAttribute('data-pm-action');
        // Ignore actions that bubble up from inside the color cards — those
        // are handled by the colorsListEl delegate above (which already ran
        // event.preventDefault on remove-color).
        if (action === 'remove-color') { return; }
        switch (action) {
            case 'upload-image':     event.preventDefault(); triggerImageUpload(); break;
            case 'add-text':         event.preventDefault(); addText(); break;
            case 'next-step':        event.preventDefault(); showView('quantity'); break;
            case 'edit-design':      event.preventDefault(); showView('design'); break;
            case 'get-price':        event.preventDefault(); showView('summary'); break;
            case 'back-to-quantity': event.preventDefault(); showView('quantity'); break;
            case 'buy-now':          event.preventDefault(); submitBuyNow(); break;
            case 'open-colors':      event.preventDefault(); openColorsPopover(); break;
            case 'close-colors':     event.preventDefault(); closeColorsPopover(); break;
            case 'toggle-color':     event.preventDefault(); toggleColor(actionEl.getAttribute('data-pm-color')); break;
            case 'preview-color':    event.preventDefault(); setActiveColor(actionEl.getAttribute('data-pm-color')); break;
            /* QA round 6 (2026-06-04) — color-strip arrows. Scrolls one
               viewport (clientWidth) in the requested direction. Mobile
               hides the arrows via CSS, so this only fires on desktop. */
            case 'color-strip-scroll':
                event.preventDefault();
                scrollColorStrip(actionEl.getAttribute('data-pm-dir') === 'prev' ? -1 : 1);
                break;
            case 'save-design':      event.preventDefault(); saveDesign({ trigger: 'manual' }); break;
            case 'open-art':         event.preventDefault(); openArtPopover(); break;
            case 'close-art':        event.preventDefault(); closeArtPopover(); break;
            case 'pick-art':         event.preventDefault(); addArtById(actionEl.getAttribute('data-pm-art-id')); break;
            case 'open-saved':       event.preventDefault(); openSavedPopover(); break;
            case 'close-saved':      event.preventDefault(); closeSavedPopover(); break;
            case 'pick-saved':       event.preventDefault(); pickSavedDesign(actionEl.getAttribute('data-pm-design-id')); break;
            /* QA 2026-05-30 — object contextual toolbar actions */
            case 'flip-h':           event.preventDefault(); flipActiveObject('h'); break;
            case 'flip-v':           event.preventDefault(); flipActiveObject('v'); break;
            case 'center-h':         event.preventDefault(); centerActiveObject('h'); break;
            case 'center-v':         event.preventDefault(); centerActiveObject('v'); break;
            case 'center-both':      event.preventDefault(); centerActiveObject('both'); break;
            case 'delete-object':    event.preventDefault(); deleteActiveObject(); break;
            case 'set-text-color':   event.preventDefault(); setActiveTextColor(actionEl.getAttribute('data-pm-color')); break;
            /* Phase 2 inspector pivot — layers view + sub-views (product-info now;
               edit-image / edit-text / edit-art / upload in Phases 3-6 all share
               `close-inspector-sub` so we never have to keep adding close handlers). */
            case 'open-product-info':   event.preventDefault(); renderProductInfo(); openInspectorView('product-info'); break;
            case 'close-inspector-sub': event.preventDefault(); closeInspectorSubView(); break;
            case 'copy-object':         event.preventDefault(); copyActiveObject(); break;
            case 'paste-object':        event.preventDefault(); pasteFromClipboard(); break;
            case 'edit-layer':          event.preventDefault(); selectLayerForEdit(getLayerIdFor(actionEl)); break;
            case 'delete-layer':        event.preventDefault(); deleteLayerById(getLayerIdFor(actionEl)); break;
            /* Phase 4 — edit-text view font + color strips. Colors already wired via
               `set-text-color` above (preserved from the deleted top toolbar). */
            case 'set-text-font':       event.preventDefault(); setActiveFont(actionEl.getAttribute('data-pm-font')); break;
            /* Phase 6 multi-color (2026-06-03) — per-color swap. Each Edit Art
               row has its own palette + custom chip; data-pm-orig anchors which
               distinct color this row owns, data-pm-new is the picked palette
               color. The custom chip's click triggers the hidden <input
               type=color>, whose change handler runs swapArtColor on its own. */
            case 'swap-art-color':
                event.preventDefault();
                swapArtColor(actionEl.getAttribute('data-pm-orig'), actionEl.getAttribute('data-pm-new'));
                break;
            case 'open-art-custom-picker':
                event.preventDefault();
                if (editArtCustomInputEl) {
                    var orig = actionEl.getAttribute('data-pm-orig') || '';
                    editArtCustomInputEl.dataset.pmOrig = orig;
                    // Pre-seed with the row's current color so the OS picker
                    // opens on what's already there.
                    var active = state.fabricCanvas && state.fabricCanvas.getActiveObject();
                    if (active && active.__pmColorMap) {
                        editArtCustomInputEl.value = normalizeColor(active.__pmColorMap[orig]) || orig || '#000000';
                    } else {
                        editArtCustomInputEl.value = orig || '#000000';
                    }
                    editArtCustomInputEl.click();
                }
                break;
            // Edit Text custom-color picker (2026-06-03 hotfix). Pre-seeds the
            // input with the active text object's current fill so the OS
            // picker opens on what's already there.
            case 'open-text-custom-picker':
                event.preventDefault();
                if (editTextCustomInputEl) {
                    var activeText = state.fabricCanvas && state.fabricCanvas.getActiveObject();
                    var currentFill = activeText && activeText.fill ? normalizeColor(activeText.fill) : '';
                    editTextCustomInputEl.value = currentFill || '#000000';
                    editTextCustomInputEl.click();
                }
                break;
            /* Phase 8 (2026-06-03) — mobile contextual area + bottom-sheet wiring. */
            case 'open-mobile-inspector':
                event.preventDefault();
                openMobileInspector();
                break;
            case 'close-mobile-sheet':
                event.preventDefault();
                closeMobileSheet();
                break;
            case 'set-mobile-color':
                event.preventDefault();
                applyMobileColor(actionEl.getAttribute('data-pm-color'));
                break;
            case 'open-mobile-custom-color':
                event.preventDefault();
                // Re-use the Edit Text or Edit Art hidden <input type=color>
                // depending on the active type so the change handler routes
                // through the right setter. For text: editTextCustomInputEl.
                // For art (single-color): seed the Edit Art picker with the
                // sole distinct color and trigger its native picker.
                var mKind = mobileToolbarEl ? mobileToolbarEl.getAttribute('data-pm-active-type') : '';
                var mActive = state.fabricCanvas && state.fabricCanvas.getActiveObject();
                if (mKind === 'text' && editTextCustomInputEl && mActive) {
                    editTextCustomInputEl.value = normalizeColor(mActive.fill) || '#000000';
                    editTextCustomInputEl.click();
                } else if (mKind === 'art' && editArtCustomInputEl && mActive) {
                    var d = Array.isArray(mActive.__pmDistinctColors) ? mActive.__pmDistinctColors : [];
                    if (d.length === 1) {
                        editArtCustomInputEl.dataset.pmOrig = d[0];
                        editArtCustomInputEl.value = normalizeColor(mActive.__pmColorMap && mActive.__pmColorMap[d[0]]) || d[0] || '#000000';
                        editArtCustomInputEl.click();
                    }
                }
                break;
            default: break;
        }
    });

    // (Per-side print-color picker removed for MVP — sides with content always
    // charge Full Color. Day 8 may revive a picker once print-area masks let
    // us auto-detect the count; admin manually adjusts on the order side for now.)

    // Delegated stepper clicks + direct input edits inside the color cards.
    if (colorsListEl) {
        colorsListEl.addEventListener('click', function (event) {
            var removeBtn = event.target.closest('[data-pm-action="remove-color"]');
            if (removeBtn) {
                event.preventDefault();
                if (removeBtn.disabled) { return; }
                removeColor(removeBtn.getAttribute('data-pm-color'));
                return;
            }
            var btn = event.target.closest('[data-pm-step]');
            if (!btn) { return; }
            event.preventDefault();
            var color = btn.getAttribute('data-pm-color');
            var size = btn.getAttribute('data-pm-size');
            var current = (state.sizeQtyByColor[color] || {})[size] || 0;
            setSizeQty(color, size, btn.getAttribute('data-pm-step') === 'plus' ? current + 1 : current - 1);
        });
        colorsListEl.addEventListener('input', function (event) {
            var input = event.target.closest('[data-pm-size-input]');
            if (!input) { return; }
            var color = input.getAttribute('data-pm-color');
            var size = input.getAttribute('data-pm-size-input');
            if (!state.sizeQtyByColor[color]) { state.sizeQtyByColor[color] = {}; }
            var n = parseInt(input.value, 10);
            state.sizeQtyByColor[color][size] = isFinite(n) && n > 0 ? n : 0;
            refreshItemsCount();
        });
        colorsListEl.addEventListener('change', function (event) {
            var input = event.target.closest('[data-pm-size-input]');
            if (!input) { return; }
            var color = input.getAttribute('data-pm-color');
            var size = input.getAttribute('data-pm-size-input');
            setSizeQty(color, size, input.value);
        });
    }

    if (imageInput) {
        imageInput.addEventListener('change', handleImageInput);
    }

    // (The native <select> font-change listener was removed in Phase 4
    // alongside the top contextual toolbar. The edit-text view's font
    // cards now wire `set-text-font` actions through the main delegate.)

    document.addEventListener('pm:color-changed', handleColorChanged);
    window.addEventListener('resize', scheduleFit);
    // QA round 6 (2026-06-04) — keep color-strip arrow disabled state in
    // sync with manual touch / wheel scrolling, plus resize (which can
    // change the viewport width breakpoint).
    if (colorStripEl) {
        colorStripEl.addEventListener('scroll', syncColorStripArrows, { passive: true });
    }
    window.addEventListener('resize', syncColorStripArrows);

    // Any layout change to the stage (object toolbar show/hide, font-row
    // toggle, view-driven grid swaps, mobile rotation) reshapes the available
    // box. Re-fit the frame so 4:5 is always enforced — without this the
    // toolbar appearing steals vertical height and `max-height: 100%` on the
    // frame squashes everything horizontally again.
    if (typeof window.ResizeObserver === 'function' && stageEl) {
        var stageResizeObserver = new window.ResizeObserver(scheduleFit);
        stageResizeObserver.observe(stageEl);
    }

    /* ============================================================
       Drag-and-drop file upload (Phase 5 — 2026-06-03)
       Replaces the original Phase 5a "Upload Art" sub-view plan. Drop
       anywhere on the canvas stage; we route the file through the same
       loadImageFromFile() the native file picker uses. The dragenter /
       dragleave counter pattern avoids the flicker that fires when the
       drag enters child elements within the stage.
       ============================================================ */
    if (stageEl) {
        var dragCounter = 0;

        stageEl.addEventListener('dragenter', function (event) {
            if (state.view !== 'design') { return; }
            if (!event.dataTransfer || !hasImageFile(event.dataTransfer)) { return; }
            event.preventDefault();
            dragCounter++;
            stageEl.classList.add('pm-designer-stage--drop-active');
        });

        stageEl.addEventListener('dragover', function (event) {
            if (state.view !== 'design') { return; }
            if (!event.dataTransfer || !hasImageFile(event.dataTransfer)) { return; }
            // Required for `drop` to fire — preventing the default tells the
            // browser this element accepts the drop.
            event.preventDefault();
            event.dataTransfer.dropEffect = 'copy';
        });

        stageEl.addEventListener('dragleave', function () {
            dragCounter = Math.max(0, dragCounter - 1);
            if (dragCounter === 0) {
                stageEl.classList.remove('pm-designer-stage--drop-active');
            }
        });

        stageEl.addEventListener('drop', function (event) {
            if (state.view !== 'design') { return; }
            event.preventDefault();
            dragCounter = 0;
            stageEl.classList.remove('pm-designer-stage--drop-active');
            var files = event.dataTransfer && event.dataTransfer.files;
            if (!files || !files.length) { return; }
            // Only the first image — multi-upload isn't part of the MVP.
            for (var i = 0; i < files.length; i++) {
                if (/^image\//.test(files[i].type || '')) {
                    loadImageFromFile(files[i]);
                    break;
                }
            }
        });
    }

    /**
     * Does the dragged payload include at least one image file? Lets us
     * skip the drop-active visual on drags of text / non-image content
     * (e.g. someone dragging a tab across the modal).
     */
    function hasImageFile(dataTransfer) {
        if (!dataTransfer || !dataTransfer.items) { return true; } // be permissive when items API missing
        for (var i = 0; i < dataTransfer.items.length; i++) {
            var it = dataTransfer.items[i];
            if (it.kind === 'file' && /^image\//.test(it.type || '')) {
                return true;
            }
        }
        return false;
    }

    document.addEventListener('keydown', function (event) {
        if (!state.isOpen) { return; }
        if (event.key === 'Escape' || event.key === 'Esc') {
            event.preventDefault();
            // Popovers take precedence — Esc backs out one layer at a time.
            if (state.artPopoverOpen) {
                closeArtPopover();
            } else if (state.savedPopoverOpen) {
                closeSavedPopover();
            } else if (state.colorsPopoverOpen) {
                closeColorsPopover();
            } else {
                close();
            }
            return;
        }
        // Keyboard shortcuts gate: designer open AND user isn't typing into a
        // form field or an inline-editing fabric IText (those should keep the
        // browser's native text-editing keys so customers don't lose their
        // last keystroke to a canvas-level shortcut).
        if (state.view === 'design') {
            var tag = (event.target && event.target.tagName) || '';
            var isFormField = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (event.target && event.target.isContentEditable);
            var activeObj = state.fabricCanvas && state.fabricCanvas.getActiveObject();
            var isEditingText = activeObj && activeObj.isEditing;
            if (!isFormField && !isEditingText) {
                var key = (event.key || '').toLowerCase();

                // Ctrl/Cmd + Z = undo, Ctrl/Cmd + Y / Shift+Z = redo.
                // Ctrl/Cmd + D = duplicate active object (Phase 7).
                if (event.ctrlKey || event.metaKey) {
                    if (key === 'z' && !event.shiftKey) {
                        event.preventDefault();
                        undo();
                        return;
                    }
                    if (key === 'y' || (key === 'z' && event.shiftKey)) {
                        event.preventDefault();
                        redo();
                        return;
                    }
                    if (key === 'd') {
                        event.preventDefault();
                        duplicateActiveObject();
                        return;
                    }
                }

                // Phase 7 polish (2026-06-03) — unmodified `[` / `]` shift the
                // active object's z-order (Photoshop convention). `Delete` /
                // `Backspace` remove it. All gated on having a selection so
                // bare key presses don't fire when no layer is active.
                if (activeObj) {
                    if (key === '[') {
                        event.preventDefault();
                        shiftActiveObjectZ('backward');
                        return;
                    }
                    if (key === ']') {
                        event.preventDefault();
                        shiftActiveObjectZ('forward');
                        return;
                    }
                    if (event.key === 'Delete' || event.key === 'Backspace') {
                        event.preventDefault();
                        deleteActiveObject();
                        return;
                    }
                }
            }
        }
        if (event.key === 'Tab' && dialog) {
            var nodes = focusable(dialog);
            if (nodes.length === 0) { return; }
            var first = nodes[0];
            var last = nodes[nodes.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    // Initial thumb sync (in case no color-changed has fired yet).
    renderColorStrip();

    // QA 2026-05-30 — beforeunload guard. Warn the customer before they
    // close the tab / hit back if they have unsaved design changes. The
    // browser's native prompt fires only if there's design content on the
    // canvas AND the dirty flag is set (so a clean reopen doesn't nag).
    // Browsers ignore custom message text; setting returnValue to a non-
    // empty string is enough to trigger the standard "Leave site?" prompt.
    window.addEventListener('beforeunload', function (e) {
        if (state.allowIntentionalNavigation) { return; }
        if (!state.dirtySinceLastSave) { return; }
        if (!state.fabricCanvas || state.fabricCanvas.getObjects().length === 0) { return; }
        e.preventDefault();
        e.returnValue = '';
    });

    // Heartbeat for the "Saved Xs ago" status text. 10s cadence is coarser
    // than the seconds-tick the label shows, but plenty fresh — there's no
    // user value in re-rendering "Saved 4s ago → 5s ago" every second.
    setInterval(function () {
        if (state.lastSavedAt && !state.saveInFlight) {
            renderSaveStatus({});
        }
    }, 10000);

    /* ============================================================
       Cart "Edit design" deep-link — auto-open the modal when the URL has
       ?pm-designer=open. Lets the cart-page Edit-design action land the
       user directly back in the workspace instead of just bouncing to
       the product page and making them click Design Now again.
       Strip the param from the visible URL so a refresh doesn't re-open.
       ============================================================ */
    (function autoOpenFromQuery() {
        try {
            var params = new URLSearchParams(window.location.search);
            if (params.get('pm-designer') !== 'open') { return; }
            params.delete('pm-designer');
            var clean = window.location.pathname + (params.toString() ? ('?' + params.toString()) : '') + window.location.hash;
            if (window.history && window.history.replaceState) {
                window.history.replaceState({}, '', clean);
            }
            // Defer to next frame so the rest of the page (swatches localising
            // PMVariants, etc.) finishes setting up before we open. Without
            // this, opening synchronously can race state.activeColor seeding.
            window.requestAnimationFrame(function () {
                open(triggers[0] || null);
            });
        } catch (e) { /* URLSearchParams not available — skip silently */ }
    }());
}());
