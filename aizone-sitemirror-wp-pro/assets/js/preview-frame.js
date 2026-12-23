/** v15.11.0: inside a preview. Links lead to other views of the design; nothing is bought, sent or saved. */
(function () {
    'use strict';
    const say = (what, v) => { if (parent !== window) parent.postMessage({ smwpPreview: what, view: v || '' }, location.origin); };
    const view = href => {
        const m = /#v-(\w+)$/.exec(href); if (m) return m[1];
        let u; try { u = new URL(href, location.href); } catch (e) { return 'x'; }
        if (u.origin !== location.origin) return 'x';
        const p = u.pathname.replace(/\/+$/, ''), has = r => r.test(p);
        return has(/\/(shop|product-category)(\/|$)/) || u.searchParams.has('smx_sale') ? 'list' : has(/\/product\//) ? 'product' : has(/checkout/) ? 'checkout' : has(/cart/) ? 'cart' : has(/contact/) ? 'contact' : has(/about/) ? 'about' : has(/services/) ? 'services' : p === new URL(document.baseURI).pathname.replace(/\/+$/, '') ? 'home' : 'x';
    };
    // Capture, so this is first and the shop's own scripts do not start an order.
    document.addEventListener('click', e => {
        const a = e.target.closest('a[href]'), cart = e.target.closest('.add_to_cart_button,.single_add_to_cart_button,.smx-buy,.smx-together button,[name=apply_coupon],#place_order,a.remove');
        if (cart) { e.preventDefault(); e.stopImmediatePropagation(); say('go', cart.matches('.smx-buy') ? 'checkout' : cart.matches('.add_to_cart_button,.single_add_to_cart_button') ? 'cart' : 'x'); return; }
        if (!a) return;
        const h = a.getAttribute('href');
        if (h[0] === '#' && !/^#v-/.test(h)) return; // a jump inside the page
        if (e.target.closest('.flex-control-thumbs')) return;
        e.preventDefault(); e.stopImmediatePropagation(); say('go', view(a.href));
    }, true);
    document.addEventListener('submit', e => { e.preventDefault(); e.stopImmediatePropagation(); say('go', 'x'); }, true);
    window.addEventListener('beforeunload', () => say('leave'));

    /* Choices of a product: the same answers WooCommerce's own script gives. */
    const $ = window.jQuery;
    if ($ && !$.fn.wc_variation_form) document.querySelectorAll('form.variations_form').forEach(f => {
        let all = []; try { all = JSON.parse(f.dataset.product_variations) || []; } catch (e) { return; }
        const find = () => { const now = {}; f.querySelectorAll('.variations select').forEach(s => { now[s.dataset.attribute_name || s.name] = s.value; }); return Object.values(now).every(Boolean) && all.find(v => Object.entries(v.attributes).every(([k, x]) => !x || x === now[k])); };
        const show = () => { const v = find(); if (!v) return; $(f).trigger('found_variation', [v]); const pic = document.querySelector('.smx-pp .woocommerce-product-gallery__image img'); if (pic && v.image && v.image.src && pic.src !== v.image.src) pic.src = v.image.src; };
        $(f).on('check_variations', show); f.addEventListener('change', show); show();
    });
    addEventListener('load', () => say('ready')); if (document.readyState === 'complete') say('ready');
})();
