/* Colours and sizes as buttons. WooCommerce's own lists do the work behind them. */
(function ($) {
    'use strict';
    if (!$) return;
    var qa = function (s, r) { return Array.prototype.slice.call(r.querySelectorAll(s)); };
    function start(form) {
        if (form.smwpChoices) return;
        var groups = qa('.smwp-choice', form).map(function (box) {
            var select = box.querySelector('select');
            return select && { box: box, select: select, key: select.getAttribute('data-attribute_name') || select.name, all: qa('button[data-v]', box), label: select.id ? form.querySelector('label[for="' + select.id.replace(/["\\]/g, '\\$&') + '"]') : null };
        }).filter(Boolean);
        if (!groups.length) return;
        form.smwpChoices = true;
        var list = false;
        try { list = JSON.parse(form.getAttribute('data-product_variations')); } catch (e) { list = false; }
        if (!Array.isArray(list)) list = false; // A product with very many variants asks the server.
        var now = function () { var o = {}; groups.forEach(function (g) { o[g.key] = g.select.value; }); return o; };
        var fits = function (v, want) { return Object.keys(want).every(function (k) { return !want[k] || !(k in v.attributes) || v.attributes[k] === '' || v.attributes[k] === want[k]; }); };
        var mix = function (a, k, v) { var o = {}; Object.keys(a).forEach(function (x) { o[x] = a[x]; }); o[k] = v; return o; };
        function paint() {
            var have = now();
            groups.forEach(function (g) {
                var name = '';
                g.all.forEach(function (b) {
                    var v = b.getAttribute('data-v'), on = g.select.value === v;
                    b.setAttribute('aria-pressed', String(on));
                    if (on) name = b.getAttribute('data-name');
                    if (list) b.classList.toggle('is-off', !list.some(function (x) { return fits(x, mix(have, g.key, v)) && x.is_in_stock && x.is_purchasable !== false; }));
                });
                if (g.label) g.label.setAttribute('data-now', name);
            });
        }
        groups.forEach(function (g) {
            g.box.classList.add('is-on');
            g.box.querySelector('.smwp-choice__all').hidden = false;
            g.all.forEach(function (b) {
                b.addEventListener('click', function () {
                    var have = now(), v = b.getAttribute('data-v'), want = mix(have, g.key, v), only = {};
                    if (list && !list.some(function (x) { return fits(x, want) && x.is_in_stock; })) {
                        // Not made with the other choices: take the nearest that exists.
                        only[g.key] = v;
                        var same = function (x) { return Object.keys(have).filter(function (k) { return x.attributes[k] === have[k]; }).length; };
                        var near = list.filter(function (x) { return fits(x, only); }).sort(function (x, y) { return (y.is_in_stock - x.is_in_stock) || (same(y) - same(x)); })[0];
                        if (near) Object.keys(want).forEach(function (k) { if (near.attributes[k]) want[k] = near.attributes[k]; });
                    }
                    // WooCommerce takes away what does not fit; begin again with the full lists.
                    groups.forEach(function (x) { $(x.select).val(''); });
                    $(form).trigger('check_variations');
                    groups.forEach(function (x) { $(x.select).val(want[x.key] || '').trigger('change'); });
                    paint();
                });
            });
        });
        form.classList.add('smwp-choices');
        $(form).on('found_variation reset_data woocommerce_update_variation_values', paint);
        paint();
    }
    var go = function (root) { qa('form.variations_form', root).forEach(start); };
    $(function () { go(document); });
    // A quick view of the theme brings its form later.
    $(document).on('wc_variation_form', 'form.variations_form', function () { start(this); });
})(window.jQuery);
