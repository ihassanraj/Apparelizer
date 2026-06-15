/*
 * Plugin C frontend — quote calculator interactions.
 *
 * Wires:
 *   - subtitle color name to Plugin A's `pm:color-changed`
 *   - inline MOQ validation while the customer types
 *   - Calculate button → POST to admin-ajax → render unit price, subtotal
 *     and the "Buy More, Save More" list of higher tiers
 *
 * After a successful calculation the price chip stays visible — changing
 * inputs is treated as "in-progress edit"; the customer must re-click
 * Calculate to refresh the price. This matches the reference site.
 */
(function () {
    'use strict';

    var root = document.getElementById('pm-quote');
    if (!root) {
        return;
    }

    var config = window.PMQuote || {};
    var minOrderQty = parseInt(config.minOrderQty || 0, 10);
    var i18n = config.i18n || {};
    var ajaxUrl = config.ajaxUrl || '';
    var ajaxAction = config.action || 'pm_quote_calculate';
    var nonce = config.nonce || '';

    var els = {
        colorName: root.querySelector('.pm-quote__colorname'),
        qtyInputs: root.querySelectorAll('.pm-quote__qty'),
        sideSelects: root.querySelectorAll('.pm-quote__colors'),
        cta: root.querySelector('.pm-quote__cta'),
        ctaLabel: root.querySelector('.pm-quote__cta-label'),
        error: root.querySelector('.pm-quote__error'),
        headRight: root.querySelector('.pm-quote__head-right'),
        unit: root.querySelector('.pm-quote__unit'),
        subtotalValue: root.querySelector('.pm-quote__subtotal-value'),
        upsell: root.querySelector('.pm-quote__upsell'),
        upsellList: root.querySelector('.pm-quote__upsell-list'),
        designerCta: root.querySelector('.pm-quote__designer-cta')
    };

    /* ---------- helpers ---------- */

    function totalQty() {
        var total = 0;
        els.qtyInputs.forEach(function (input) {
            var v = parseInt(input.value, 10);
            if (!isNaN(v) && v > 0) {
                total += v;
            }
        });
        return total;
    }

    function setError(message) {
        if (!els.error) {
            return;
        }
        if (!message) {
            els.error.hidden = true;
            els.error.textContent = '';
            return;
        }
        els.error.hidden = false;
        els.error.textContent = message;
    }

    function syncCtaState() {
        var total = totalQty();
        if (total <= 0) {
            els.cta.disabled = true;
            setError('');
            return;
        }
        if (total < minOrderQty) {
            els.cta.disabled = true;
            var msg = (i18n.belowMinOrderQty || 'Total quantity must be at least %d.')
                .replace('%d', String(minOrderQty));
            setError(msg);
            return;
        }
        els.cta.disabled = false;
        setError('');
    }

    /**
     * Format a number as the current store currency. Falls back to $X.XX.
     * AJAX response already includes pre-formatted strings for unit/subtotal,
     * but we still need to format upsell prices client-side.
     */
    function formatMoney(amount) {
        var symbol = config.currency || '$';
        var n = Number(amount);
        if (!isFinite(n)) {
            n = 0;
        }
        return symbol + n.toFixed(2);
    }

    /* ---------- color sync ---------- */

    function bindColorSync() {
        if (!els.colorName) {
            return;
        }
        document.addEventListener('pm:color-changed', function (event) {
            var detail = event && event.detail ? event.detail : {};
            var label = '';
            if (detail.label) {
                label = detail.label;
            } else if (detail.slug && window.PMVariants && window.PMVariants.variants) {
                var match = window.PMVariants.variants.find(function (v) {
                    return v.id === detail.slug || v.slug === detail.slug;
                });
                if (match) {
                    label = match.label || '';
                }
            }
            els.colorName.textContent = label;
        });
    }

    /* ---------- form serialization ---------- */

    function readForm() {
        var qty = {};
        els.qtyInputs.forEach(function (input) {
            var slug = input.getAttribute('data-size');
            if (!slug) return;
            var v = parseInt(input.value, 10);
            qty[slug] = isNaN(v) || v < 0 ? 0 : v;
        });
        var sides = {};
        els.sideSelects.forEach(function (select) {
            var slug = select.getAttribute('data-side');
            if (!slug) return;
            sides[slug] = select.value || '0';
        });
        return { qty: qty, sides: sides };
    }

    /**
     * Build a URLSearchParams body from the form payload + nonce.
     * Server expects: action=...&_wpnonce=...&pm_qty[xs]=N&pm_sides[front]=2
     */
    function buildBody(form) {
        var body = new URLSearchParams();
        body.append('action', ajaxAction);
        body.append('_wpnonce', nonce);
        Object.keys(form.qty).forEach(function (slug) {
            body.append('pm_qty[' + slug + ']', String(form.qty[slug]));
        });
        Object.keys(form.sides).forEach(function (slug) {
            body.append('pm_sides[' + slug + ']', String(form.sides[slug]));
        });
        return body;
    }

    /* ---------- rendering ---------- */

    function setLoading(isLoading) {
        if (!els.cta) {
            return;
        }
        els.cta.classList.toggle('is-loading', isLoading);
        els.cta.disabled = isLoading;
        var spinner = els.cta.querySelector('.pm-quote__cta-spinner');
        if (spinner) {
            spinner.hidden = !isLoading;
        }
    }

    function renderPriceChip(payload) {
        var formatted = payload.formatted || {};
        if (els.unit) {
            els.unit.textContent = formatted.unitPrice || formatMoney(payload.unitPrice);
        }
        if (els.subtotalValue) {
            els.subtotalValue.textContent = formatted.orderTotal || formatMoney(payload.orderTotal);
        }
        if (els.headRight) {
            els.headRight.hidden = false;
        }
    }

    function renderUpsell(nextTiers) {
        if (!els.upsell || !els.upsellList) {
            return;
        }
        if (!Array.isArray(nextTiers) || nextTiers.length === 0) {
            els.upsell.hidden = true;
            els.upsellList.innerHTML = '';
            return;
        }
        var template = i18n.upsellTemplate || 'Order %1$s pieces and pay ~ %2$s each';
        var frag = document.createDocumentFragment();
        nextTiers.forEach(function (tier) {
            var pieces = String(tier.min_qty);
            var price = tier.unitPriceLabel || formatMoney(tier.unit_price);
            var line = template.replace('%1$s', pieces).replace('%2$s', price);
            var li = document.createElement('li');
            li.textContent = line;
            frag.appendChild(li);
        });
        els.upsellList.innerHTML = '';
        els.upsellList.appendChild(frag);
        els.upsell.hidden = false;
    }

    /* ---------- submit ---------- */

    function submitCalculate() {
        if (!ajaxUrl) {
            setError(i18n.genericError || 'Something went wrong.');
            return;
        }
        var form = readForm();
        var body = buildBody(form);

        setLoading(true);
        setError('');

        fetch(ajaxUrl, {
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
            .then(function (envelope) {
                if (!envelope.ok || !envelope.json || envelope.json.success === false) {
                    var errData = envelope.json && envelope.json.data ? envelope.json.data : {};
                    setError(errData.message || (i18n.genericError || 'Something went wrong.'));
                    return;
                }
                var payload = envelope.json.data || {};
                renderPriceChip(payload);
                renderUpsell(payload.nextTiers || []);
                if (els.designerCta) {
                    // Reveal the in-card Design Now button once we've shown
                    // a real price. Stays revealed for the rest of the page
                    // session — re-running Calculate with different inputs
                    // doesn't re-hide it.
                    els.designerCta.hidden = false;
                }
            })
            .catch(function () {
                setError(i18n.genericError || 'Something went wrong.');
            })
            .finally(function () {
                setLoading(false);
                // Re-evaluate input state — preserves CTA disabled when below MOQ.
                syncCtaState();
            });
    }

    /* ---------- binding ---------- */

    function bindQtyInputs() {
        els.qtyInputs.forEach(function (input) {
            input.addEventListener('input', syncCtaState);
            input.addEventListener('change', syncCtaState);
        });
    }

    function bindCta() {
        if (!els.cta) {
            return;
        }
        els.cta.addEventListener('click', function (event) {
            event.preventDefault();
            if (els.cta.disabled) {
                return;
            }
            submitCalculate();
        });
    }

    bindColorSync();
    bindQtyInputs();
    bindCta();
    syncCtaState();
}());
