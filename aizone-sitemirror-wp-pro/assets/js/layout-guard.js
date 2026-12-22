/* Pulls elements that stick out past the screen back inside (v13.0.0).
   Only what actually overflows is touched; sliders, off-canvas menus and
   animated or positioned decorations are left alone. */
(function () {
    'use strict';
    var MARK = 'data-sm-fit';
    var SKIP = /^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT|SVG|svg|BR|OPTION)$/;
    var width = 0;
    var timer = 0;
    var budget = 0;

    function visit(el, max) {
        if (SKIP.test(el.tagName) || el.classList.contains('ai-editor-ui') || budget <= 0) return;
        budget--;
        var box = el.getBoundingClientRect();
        var over = box.right > max + 1;
        var spills = el.clientWidth > 0 && box.left + el.scrollWidth > max + 1;
        if (!over && !spills) return;

        var style = getComputedStyle(el);
        if (style.position === 'absolute' || style.position === 'fixed' || style.display === 'none') return;
        if (style.transform !== 'none' || style.animationName !== 'none') return;

        var fits = {};
        var clips = style.overflowX !== 'visible';
        if (over) fits.box = true;
        if (!clips && spills) {
            if (/flex$/.test(style.display) && style.flexDirection.indexOf('row') === 0 && style.flexWrap === 'nowrap') fits.wrap = true;
            if (/grid$/.test(style.display) && style.gridTemplateColumns.split(' ').length > 1) fits.grid = true;
            if (style.whiteSpace === 'nowrap' || (!el.firstElementChild && el.textContent.trim())) fits.text = true;
        }
        if (over && (parseFloat(style.marginLeft) < 0 || parseFloat(style.marginRight) < 0)) fits.margin = true;
        if (over && el.tagName === 'TABLE') fits.scroll = true;

        var list = Object.keys(fits);
        if (list.length) {
            el.setAttribute(MARK, list.join(' '));
            if (el.getBoundingClientRect().right > max + 1) el.setAttribute(MARK, list.concat('width').join(' '));
        }
        // What a scrolling or clipping box holds is its own business.
        if (clips) return;
        for (var child = el.firstElementChild; child; child = child.nextElementSibling) visit(child, max);
    }

    function run() {
        if (!document.body) return;
        width = document.documentElement.clientWidth;
        document.querySelectorAll('[' + MARK + ']').forEach(function (el) { el.removeAttribute(MARK); });
        budget = 6000;
        for (var el = document.body.firstElementChild; el; el = el.nextElementSibling) visit(el, width);
    }

    function later() {
        clearTimeout(timer);
        timer = setTimeout(run, 150);
    }

    /* Visitors must be able to scroll (v13.1.0). A loading screen still up
       after the page has loaded, or a scroll lock with nothing open to justify
       it, is a script that failed. */
    var LOADERS = '#preloader,#loader,.preloader,.page-preloader,.site-preloader,.page-loader,.site-loader,.loading-screen,.loader-wrapper,.splash-screen';

    function shown(el) {
        var s = getComputedStyle(el);
        var box = el.getBoundingClientRect();
        return s.display !== 'none' && s.visibility !== 'hidden' && s.opacity !== '0' && box.width > 0 && box.height > 0;
    }

    function unlock() {
        if (window.smwpEditing || !document.body) return;
        var html = document.documentElement;
        var body = document.body;
        document.querySelectorAll(LOADERS).forEach(function (el) {
            if (el === body || getComputedStyle(el).position !== 'fixed' || !shown(el)) return;
            var box = el.getBoundingClientRect();
            if (box.width >= window.innerWidth * 0.9 && box.height >= window.innerHeight * 0.9) el.style.setProperty('display', 'none', 'important');
        });

        var h = getComputedStyle(html);
        var b = getComputedStyle(body);
        var stops = /^(hidden|clip)$/;
        var locked = stops.test(h.overflowY) || (h.overflowY === 'visible' && h.overflowX === 'visible' && stops.test(b.overflowY));
        if (!locked || body.scrollHeight <= window.innerHeight * 1.2) return;
        // Deliberate: a menu or dialog is open, or a full-page slider drives the page.
        if (/(menu|nav|modal|drawer|popup|lightbox|overlay)[-_]?(is-)?(open|active|visible)|popup-lock|fp-enabled|fp-viewing/i.test(html.className + ' ' + body.className)) return;
        var open = document.querySelectorAll('dialog[open],[aria-modal="true"],[role="dialog"]');
        for (var i = 0; i < open.length; i++) if (shown(open[i])) return;
        // Deliberate: something else does the scrolling.
        var boxes = [body].concat([].slice.call(body.getElementsByTagName('*'), 0, 3000));
        for (var j = 0; j < boxes.length; j++) {
            var el = boxes[j];
            if (el.clientHeight < window.innerHeight * 0.6 || el.scrollHeight <= el.clientHeight + 20) continue;
            if (/^(auto|scroll)$/.test(getComputedStyle(el).overflowY)) return;
        }
        html.style.setProperty('overflow-y', 'auto', 'important');
        body.style.setProperty('overflow-y', 'visible', 'important');
    }

    window.addEventListener('load', function () { setTimeout(unlock, 2500); });
    setTimeout(unlock, 7000);

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
    else run();
    window.addEventListener('load', later);
    window.addEventListener('resize', function () {
        if (document.documentElement.clientWidth !== width) later();
    });
})();
