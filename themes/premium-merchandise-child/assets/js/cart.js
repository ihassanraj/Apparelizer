/**
 * Cart page JS — auto-save "Special instructions" + confirm "Clear cart".
 *
 * Enqueued only on is_cart() via inc/enqueue.php. Vanilla — no jQuery,
 * no build step.
 */
(function () {
	'use strict';

	var config = window.PMCart || {};
	if (!config.ajaxUrl || !config.nonce) {
		return;
	}

	/* ============================================================
	   Special instructions — debounced auto-save on textarea changes.
	   ============================================================ */

	var DEBOUNCE_MS = 700;
	var statusTimers = new WeakMap();

	function debounce(fn, wait) {
		var timer;
		return function () {
			var args = arguments, ctx = this;
			clearTimeout(timer);
			timer = setTimeout(function () { fn.apply(ctx, args); }, wait);
		};
	}

	function setStatus(statusEl, text, kind) {
		if (!statusEl) { return; }
		statusEl.textContent = text || '';
		statusEl.dataset.pmStatus = kind || '';
		// Auto-clear "Saved" after a beat so the cart doesn't carry a stale
		// confirmation forever.
		if (statusTimers.get(statusEl)) {
			clearTimeout(statusTimers.get(statusEl));
		}
		if (kind === 'saved') {
			statusTimers.set(statusEl, setTimeout(function () {
				statusEl.textContent = '';
				statusEl.dataset.pmStatus = '';
			}, 2500));
		}
	}

	function saveInstructions(textarea) {
		var cartKey = textarea.getAttribute('data-cart-key');
		var statusEl = textarea.parentNode.querySelector('[data-pm-cart-instructions-status]');
		if (!cartKey) { return; }

		setStatus(statusEl, 'Saving…', 'saving');

		var body = new URLSearchParams();
		body.append('action', 'pm_save_special_instructions');
		body.append('nonce', config.nonce);
		body.append('cart_item_key', cartKey);
		body.append('instructions', textarea.value || '');

		fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (json && json.success) {
					setStatus(statusEl, 'Saved', 'saved');
				} else {
					setStatus(statusEl, 'Couldn\'t save — try again', 'error');
				}
			})
			.catch(function () {
				setStatus(statusEl, 'Couldn\'t save — try again', 'error');
			});
	}

	// One debounced handler per textarea, so each row tracks its own timer.
	var debouncedSavers = new WeakMap();
	function getSaver(textarea) {
		if (!debouncedSavers.has(textarea)) {
			debouncedSavers.set(textarea, debounce(function () { saveInstructions(textarea); }, DEBOUNCE_MS));
		}
		return debouncedSavers.get(textarea);
	}

	document.querySelectorAll('[data-pm-cart-instructions]').forEach(function (textarea) {
		textarea.addEventListener('input', function () { getSaver(textarea)(); });
		// Save immediately on blur in case the customer leaves the page
		// faster than the debounce window.
		textarea.addEventListener('blur', function () { saveInstructions(textarea); });
	});

	/* ============================================================
	   Clear cart — confirm before navigating to the empty-cart URL.
	   ============================================================ */

	var clearLinks = document.querySelectorAll('[data-pm-cart-clear]');
	clearLinks.forEach(function (link) {
		link.addEventListener('click', function (e) {
			var ok = window.confirm('Empty the entire cart? This can\'t be undone.');
			if (!ok) { e.preventDefault(); }
		});
	});

	/* ============================================================
	   Sticky bottom CTA — show only when the in-totals checkout button
	   has scrolled out of view (so we never show two checkout buttons
	   at once). IntersectionObserver watches the totals checkout button;
	   when it leaves the viewport, we reveal the sticky bar.
	   ============================================================ */

	var stickyCta = document.querySelector('.pm-cart__sticky-cta');
	var totalsCheckoutBtn = document.querySelector('.pm-cart__collaterals .checkout-button');

	if (stickyCta && totalsCheckoutBtn && 'IntersectionObserver' in window) {
		var observer = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.isIntersecting) {
					stickyCta.removeAttribute('data-pm-visible');
					stickyCta.setAttribute('aria-hidden', 'true');
				} else {
					stickyCta.setAttribute('data-pm-visible', 'true');
					stickyCta.setAttribute('aria-hidden', 'false');
				}
			});
		}, {
			// Trigger slightly before the button fully leaves the viewport
			// so the swap feels responsive, not laggy.
			rootMargin: '0px 0px -40px 0px',
			threshold: 0
		});
		observer.observe(totalsCheckoutBtn);
	}
})();
