/*
 * Small touches for the v1 visitor pages. Every one is an extra: without this script the pages work the same,
 * with plain number boxes, every gift shown and an "Update quantities" button in the cart.
 *
 * - "Copy" buttons next to a code to type into the phone (pay pages). Each [data-copy] button copies the
 *   [data-copy-source] inside the same .ck-code box, and stays hidden where the browser can't copy.
 * - − / + buttons around a quantity box ([data-qty]), kept within the box's min and max.
 * - Gift shop filters ([data-gift-filter]): all gifts, those that go with a greeting, or those delivered.
 * - Cart: changing a quantity saves it straight away, so there is no separate "Update" step to forget.
 */
(function () {
    'use strict';

    // Styles for the − / + buttons and the cart's update button only apply once this has run.
    document.documentElement.classList.add('ck-js-ready');

    /* ================================================================== copy buttons */

    if (navigator.clipboard && window.isSecureContext) {
        document.querySelectorAll('[data-copy]').forEach(function (button) {
            var box = button.closest('.ck-code');
            var source = box && box.querySelector('[data-copy-source]');
            if (!source) { return; }

            var label = button.innerHTML;
            button.hidden = false;
            button.addEventListener('click', function () {
                navigator.clipboard.writeText(source.textContent.trim()).then(function () {
                    button.textContent = 'Copied';
                    window.setTimeout(function () { button.innerHTML = label; }, 1800);
                });
            });
        });
    }

    /* ================================================================== quantity − / + */

    function bounds(input) {
        var min = parseInt(input.min, 10);
        var max = parseInt(input.max, 10);
        return { min: isNaN(min) ? 1 : min, max: isNaN(max) ? 100 : max };
    }

    function clamp(input) {
        var b = bounds(input);
        var value = parseInt(input.value, 10);
        if (isNaN(value)) { value = b.min; }
        return Math.min(b.max, Math.max(b.min, value));
    }

    function refreshButtons(box) {
        var input = box.querySelector('input');
        var b = bounds(input);
        var value = clamp(input);
        box.querySelectorAll('[data-qty-step]').forEach(function (button) {
            var step = parseInt(button.getAttribute('data-qty-step'), 10);
            button.disabled = step < 0 ? value <= b.min : value >= b.max;
        });
    }

    document.querySelectorAll('[data-qty]').forEach(function (box) {
        var input = box.querySelector('input');
        if (!input) { return; }

        box.querySelectorAll('[data-qty-step]').forEach(function (button) {
            button.addEventListener('click', function () {
                input.value = String(clamp(input) + parseInt(button.getAttribute('data-qty-step'), 10));
                input.value = String(clamp(input));
                refreshButtons(box);
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });

        input.addEventListener('change', function () { refreshButtons(box); });
        refreshButtons(box);
    });

    /* ================================================================== gift shop filters */

    var filters = document.querySelector('[data-gift-filter]');
    var grid = document.querySelector('[data-gift-grid]');

    if (filters && grid) {
        var cards = Array.prototype.slice.call(grid.querySelectorAll('[data-gift-kind]'));
        var count = document.querySelector('[data-gift-count]');
        filters.hidden = false;

        filters.querySelectorAll('button[data-kind]').forEach(function (button) {
            button.addEventListener('click', function () {
                var kind = button.getAttribute('data-kind');
                var shown = 0;

                filters.querySelectorAll('button[data-kind]').forEach(function (other) {
                    other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
                });
                cards.forEach(function (card) {
                    var match = kind === 'all' || card.getAttribute('data-gift-kind') === kind;
                    card.hidden = !match;
                    if (match) { shown++; }
                });
                if (count) { count.textContent = shown === 1 ? '1 gift' : shown + ' gifts'; }
            });
        });
    }

    /* ================================================================== cart: save quantity changes straight away */

    var cartForm = document.getElementById('cartForm');

    if (cartForm) {
        var pending = null;
        var update = cartForm.querySelector('.ct-update');

        cartForm.addEventListener('change', function (e) {
            if (!e.target.matches('input[type="number"]')) { return; }
            if (update) { update.classList.add('is-needed'); }
            // A short pause, so pressing + three times sends one update, not three.
            window.clearTimeout(pending);
            pending = window.setTimeout(function () {
                cartForm.setAttribute('aria-busy', 'true');
                cartForm.submit();
            }, 700);
        });
    }
})();
