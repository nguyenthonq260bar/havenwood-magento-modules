/**
 * Havenwood — Layered navigation price slider.
 * Khởi tạo bằng data-mage-init, không dùng <script> inline.
 */
define([], function () {
    'use strict';

    return function (config, root) {
        if (!root || !root.hasAttribute('data-hw-price-slider')) {
            return;
        }

        var minInput = root.querySelector('[data-hw-price-range="min"]');
        var maxInput = root.querySelector('[data-hw-price-range="max"]');
        var minOut = root.querySelector('[data-hw-price-min]');
        var maxOut = root.querySelector('[data-hw-price-max]');
        var apply = root.querySelector('[data-hw-price-apply]');
        if (!minInput || !maxInput || !minOut || !maxOut || !apply) {
            return;
        }

        var floor = parseInt(root.getAttribute('data-min'), 10) || 0;
        var ceil = parseInt(root.getAttribute('data-max'), 10) || 0;
        var step = parseInt(root.getAttribute('data-step'), 10) || 1;
        var currencySymbol = root.getAttribute('data-currency-symbol') || '';

        function format(value) {
            return currencySymbol + Number(value).toLocaleString('en-US');
        }

        function sync(changed) {
            var lo = parseInt(minInput.value, 10);
            var hi = parseInt(maxInput.value, 10);
            if (hi - lo < step) {
                if (changed === 'min') {
                    lo = hi - step;
                } else {
                    hi = lo + step;
                }
                lo = Math.max(floor, lo);
                hi = Math.min(ceil, hi);
                minInput.value = lo;
                maxInput.value = hi;
            }
            minOut.textContent = format(lo);
            maxOut.textContent = format(hi);
        }

        minInput.addEventListener('input', function () { sync('min'); });
        maxInput.addEventListener('input', function () { sync('max'); });
        sync(null);
        apply.addEventListener('click', function () {
            var url = new URL(window.location.href);
            url.searchParams.set('price', minInput.value + '-' + maxInput.value);
            url.searchParams.delete('p');
            window.location.href = url.toString();
        });
    };
});
